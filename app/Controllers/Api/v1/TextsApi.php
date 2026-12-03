<?php

namespace App\Controllers\Api\v1;

use App\Models\ModText;
use App\Models\ModVisitors;

/**
 * REST API v1 text/OCR/QR controller for Android clients: listing, creation,
 * session-scoped soft deletion, and Redis SSE reload broadcasts.
 */
class TextsApi extends ApiController
{
    public function list()
    {
        $mod_visitors = new ModVisitors();
        $mod_text = new ModText();

        $auth_code_id = $this->request->getVar('var_auth_code_id') ?? $this->request->getGet('auth_code_id') ?? $this->request->getVar('varAuthCodeId');
        $session_id   = $this->request->getGet('session_id') ?? $this->request->getVar('var_text_sess_id');

        if (empty($session_id) && !empty($auth_code_id)) {
            $sess = $mod_visitors->auth_codes_get_phone_by_auth_code_id($auth_code_id);
            if (!empty($sess)) {
                $session_id = $sess[0]->auth_codes_uuid;
            }
        }

        if (empty($session_id)) {
            $session_id = 'general';
        }

        $texts = $mod_text->text_get_uploaded_texts($session_id);

        return $this->respondSuccess([
            'texts' => $texts,
            'count' => count($texts)
        ], 'Texts retrieved successfully');
    }

    public function create()
    {
        $mod_visitors = new ModVisitors();
        $mod_text = new ModText();
        $json = $this->request->getJSON(true) ?: $this->request->getPost();

        $session_id   = $json['session_id'] ?? $json['var_text_sess_id'] ?? $this->request->getVar('var_text_sess_id') ?? $this->request->getVar('var_auth_code_id') ?? $this->request->getVar('session_id');
        $text_content = $json['text_content'] ?? $json['var_text_content'] ?? $this->request->getVar('var_text_content') ?? null;
        $title        = $json['title'] ?? $json['var_text_title'] ?? $this->request->getVar('var_text_title') ?? 'Mobile Text';
        $source       = $json['source'] ?? $json['var_text_source'] ?? $this->request->getVar('var_text_source') ?? 'Mobile App';

        if (!empty($session_id) && is_numeric($session_id)) {
            $sess = $mod_visitors->auth_codes_get_phone_by_auth_code_id($session_id);
            if (!empty($sess)) {
                $session_id = $sess[0]->auth_codes_uuid;
            }
        }

        if (empty($text_content)) {
            return $this->respondError('Text content cannot be empty', 400);
        }

        $data = [
            'text_uuid'       => random_string('alnum', 16),
            'text_session_id' => $session_id ?: 'general',
            'text_dev_id'     => $this->request->getHeaderLine('X-Device-UUID') ?: $this->request->getVar('var_dev_uuid'),
            'text_title'      => $title,
            'text_content'    => $text_content,
            'text_source'     => $source,
            'text_created_at' => date('Y-m-d H:i:s'),
        ];

        $mod_text->text_save($data);

        // Broadcast real-time reload event via Redis Pub/Sub
        if (!empty($session_id)) {
            (new \App\Libraries\RedisService())->publishEvent((string)$session_id, 'reload');
        }

        return $this->respondSuccess($data, 'Text saved successfully', 201);
    }

    public function delete($id = null)
    {
        $mod_text = new ModText();
        $mod_visitors = new \App\Models\ModVisitors();
        $json = $this->request->getJSON(true) ?: $this->request->getRawInput();
        $text_uuid = $id ?: ($json['var_text_uuid'] ?? $json['text_uuid'] ?? $this->request->getVar('var_text_uuid') ?? $this->request->getVar('text_uuid'));

        if (empty($text_uuid)) {
            return $this->respondError('Text UUID required for deletion', 400);
        }

        $sess_id = $json['var_sess_id'] ?? $json['session_id'] ?? $this->request->getVar('var_sess_id') ?? $this->request->getVar('var_auth_code_id') ?? session()->get('sess_id') ?? $this->request->getHeaderLine('X-Session-ID');
        if (!empty($sess_id) && is_numeric($sess_id)) {
            $sess = $mod_visitors->auth_codes_get_phone_by_auth_code_id($sess_id);
            if (!empty($sess)) {
                $sess_id = $sess[0]->auth_codes_uuid;
            }
        }

        $found = $mod_text->text_get_uploaded_by_uuid($text_uuid);
        if (empty($found)) {
            return $this->respondError('Text not found or already deleted', 404);
        }

        $textRecord = $found[0];
        if (empty($sess_id) || $textRecord->text_session_id !== $sess_id) {
            return $this->respondError('Unauthorized: You do not have permission to delete this text', 403);
        }

        $deleted = $mod_text->text_to_delete($text_uuid);

        if ($deleted) {
            // Broadcast real-time reload event via Redis Pub/Sub
            if (!empty($sess_id)) {
                (new \App\Libraries\RedisService())->publishEvent((string)$sess_id, 'reload');
            }

            return $this->respond([
                'success' => true,
                'status'  => '1',
                'code'    => 200,
                'message' => 'Text deleted successfully',
                'uuid'    => $text_uuid,
                'data'    => ['text_uuid' => $text_uuid]
            ], 200);
        }

        return $this->respondError('Failed to delete text', 500);
    }
}
