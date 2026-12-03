<?php

namespace App\Controllers\Api;

use App\Libraries\RedisService;
use CodeIgniter\Controller;

/**
 * Server-Sent Events (SSE) endpoint (/api/v1/events/stream) that pushes real-time
 * session reload events via Redis Pub/Sub with automatic DB polling fallback.
 */
class Events extends Controller
{
    public function stream()
    {
        $session = session();
        $sess_id = $session->get('sess_id');
        
        if (empty($sess_id)) {
            return $this->response->setStatusCode(401)->setBody("Unauthorized");
        }

        // CRITICAL: Close PHP session lock so concurrent HTTP requests from this browser don't block
        session_write_close();

        // Disable server-side buffering
        if (function_exists('apache_setenv')) {
            apache_setenv('no-gzip', '1');
        }
        ini_set('output_buffering', 'off');
        ini_set('zlib.output_compression', 'off');

        header("Content-Type: text/event-stream");
        header("Cache-Control: no-cache, no-transform");
        header("Connection: keep-alive");
        header("X-Accel-Buffering: no");
        header("Access-Control-Allow-Origin: *");

        // Initial ping to acknowledge connection
        echo ": open\n\n";
        @ob_flush();
        @flush();

        $redis = new RedisService();
        $channel = "p2p:events:{$sess_id}";

        if ($redis->isAvailable()) {
            // High-efficiency Redis Pub/Sub: blocks until an event is published or timeout occurs
            try {
                $subRedis = new \Redis();
                $host = getenv('redis.hostname') ?: (getenv('REDIS_HOST') ?: 'p2p-cache');
                $port = (int)(getenv('redis.port') ?: (getenv('REDIS_PORT') ?: 6379));
                $pass = getenv('redis.password') ?: (getenv('REDIS_PASSWORD') ?: null);
                
                // 25-second read timeout for keep-alive heartbeat cycle
                $subRedis->connect($host, $port, 2.0);
                if (!empty($pass)) {
                    $subRedis->auth($pass);
                }
                $subRedis->setOption(\Redis::OPT_READ_TIMEOUT, 25);

                $receivedEvent = false;
                $subRedis->subscribe([$channel], function (\Redis $r, string $chan, string $msg) use (&$receivedEvent) {
                    echo "data: " . trim($msg) . "\n\n";
                    @ob_flush();
                    @flush();
                    $receivedEvent = true;
                    $r->close(); // Exit subscription loop so client reloads / continues cleanly
                });

                if (!$receivedEvent) {
                    echo ": keep-alive\n\n";
                    @ob_flush();
                    @flush();
                }
                return;
            } catch (\Throwable $e) {
                // Subscription timed out (normal keep-alive heartbeat)
                echo ": keep-alive\n\n";
                @ob_flush();
                @flush();
                return;
            }
        }

        // Graceful Fallback: Periodic DB polling only if Redis is unavailable
        $db = \Config\Database::connect();
        $last_hash = '';
        $start_time = time();

        while (time() - $start_time < 25) {
            if (connection_aborted()) {
                break;
            }

            $active_count = $db->tableExists('tbl_files') 
                ? $db->table('tbl_files')->where('session_id', $sess_id)->countAllResults() 
                : 0;
            $deleted_count = $db->tableExists('tbl_files_trash') 
                ? $db->table('tbl_files_trash')->where('session_id', $sess_id)->countAllResults() 
                : 0;
            $text_count = $db->tableExists('tbl_texts') 
                ? $db->table('tbl_texts')->where('session_id', $sess_id)->countAllResults() 
                : 0;

            $current_hash = "{$active_count}_{$deleted_count}_{$text_count}";

            if ($last_hash !== '' && $current_hash !== $last_hash) {
                echo "data: reload\n\n";
                @ob_flush();
                @flush();
                break;
            }

            $last_hash = $current_hash;
            sleep(2);
        }

        echo ": keep-alive\n\n";
        @ob_flush();
        @flush();
    }
}
