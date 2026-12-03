<?php

namespace App\Libraries;

/**
 * Class RedisService
 *
 * Lightweight, resilient wrapper around PHP's native Redis extension.
 * Handles auto-expiring pairing codes, real-time SSE Pub/Sub broadcasting,
 * and rate-limiting with graceful fallback when Redis is offline.
 */
class RedisService
{
    private static ?\Redis $instance = null;
    private bool $is_connected = false;
    private string $host;
    private int $port;
    private ?string $password;

    public function __construct()
    {
        $this->host     = getenv('redis.hostname') ?: (getenv('REDIS_HOST') ?: 'p2p-cache');
        $this->port     = (int)(getenv('redis.port') ?: (getenv('REDIS_PORT') ?: 6379));
        $this->password = getenv('redis.password') ?: (getenv('REDIS_PASSWORD') ?: null);

        $this->connect();
    }

    /**
     * Connect to the Redis instance with low timeout to prevent thread blocks.
     */
    private function connect(): bool
    {
        if (self::$instance !== null && $this->is_connected) {
            try {
                if (self::$instance->ping()) {
                    return true;
                }
            } catch (\Throwable $e) {
                self::$instance = null;
                $this->is_connected = false;
            }
        }

        if (!class_exists('Redis')) {
            $this->is_connected = false;
            return false;
        }

        try {
            $redis = new \Redis();
            // 1.5s connection timeout
            $connected = $redis->connect($this->host, $this->port, 1.5);
            if ($connected) {
                if (!empty($this->password)) {
                    $redis->auth($this->password);
                }
                $redis->setOption(\Redis::OPT_SERIALIZER, \Redis::SERIALIZER_NONE);
                self::$instance = $redis;
                $this->is_connected = true;
                return true;
            }
        } catch (\Throwable $e) {
            log_message('notice', 'RedisService connection notice: ' . $e->getMessage());
        }

        $this->is_connected = false;
        return false;
    }

    /**
     * Check if Redis is actively connected and responding.
     */
    public function isAvailable(): bool
    {
        if (!$this->is_connected || self::$instance === null) {
            return $this->connect();
        }
        try {
            return self::$instance->ping() !== false;
        } catch (\Throwable $e) {
            $this->is_connected = false;
            return false;
        }
    }

    /**
     * Store ephemeral 5-minute pairing code mapped to session UUID.
     *
     * @param string $code 6-digit numeric pairing PIN or QR token
     * @param string $sessionUuid Target session UUID
     * @param int $ttl Lifetime in seconds (default 300 = 5 minutes)
     */
    public function setPairingCode(string $code, string $sessionUuid, int $ttl = 300): bool
    {
        if (!$this->isAvailable()) {
            return false;
        }
        try {
            return (bool)self::$instance->setex("p2p:pairing:{$code}", $ttl, $sessionUuid);
        } catch (\Throwable $e) {
            log_message('warning', 'Redis setPairingCode failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Retrieve session UUID for a given pairing code.
     */
    public function getPairingCode(string $code): ?string
    {
        if (!$this->isAvailable()) {
            return null;
        }
        try {
            $val = self::$instance->get("p2p:pairing:{$code}");
            return ($val !== false && !empty($val)) ? (string)$val : null;
        } catch (\Throwable $e) {
            log_message('warning', 'Redis getPairingCode failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Invalidate/delete pairing code after successful pairing.
     */
    public function deletePairingCode(string $code): bool
    {
        if (!$this->isAvailable()) {
            return false;
        }
        try {
            return self::$instance->del("p2p:pairing:{$code}") > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Publish real-time event to connected SSE subscribers of a session.
     *
     * @param string $sessionUuid
     * @param string $event (e.g., 'reload', 'paired', 'file_uploaded')
     * @return int Number of clients that received the event
     */
    public function publishEvent(string $sessionUuid, string $event = 'reload'): int
    {
        if (!$this->isAvailable()) {
            return 0;
        }
        try {
            return (int)self::$instance->publish("p2p:events:{$sessionUuid}", $event);
        } catch (\Throwable $e) {
            log_message('warning', 'Redis publishEvent failed: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Atomic IP rate limiting.
     *
     * @param string $ip Client IP
     * @param int $limit Maximum attempts
     * @param int $window Window duration in seconds
     * @return bool True if allowed, False if exceeded
     */
    public function checkRateLimit(string $ip, int $limit = 15, int $window = 60): bool
    {
        if (!$this->isAvailable()) {
            return true; // fail open if Redis is down
        }
        try {
            $key = "p2p:ratelimit:ip:" . md5($ip);
            $current = self::$instance->incr($key);
            if ($current === 1) {
                self::$instance->expire($key, $window);
            }
            return $current <= $limit;
        } catch (\Throwable $e) {
            return true;
        }
    }
}
