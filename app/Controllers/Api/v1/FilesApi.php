<?php

namespace App\Controllers\Api\v1;

use App\Libraries\StorageService;
use App\Models\ModUpload;
use App\Models\ModVisitors;

/**
 * REST API v1 file controller for Android clients: unified feed, listing,
 * quota-checked uploads, streamed downloads, and session-scoped deletions.
 */
class FilesApi extends ApiController
{
    public function list()
    {
        $mod_visitors = new ModVisitors();
        $mod_upload = new ModUpload();

        $auth_code_id = $this->request->getVar('var_auth_code_id') ?? $this->request->getGet('auth_code_id') ?? $this->request->getVar('varAuthCodeId');
        $session_id = $this->request->getGet('session_id') ?? $this->request->getVar('varSessId');

        if (empty($session_id) && !empty($auth_code_id)) {
            $sess = $mod_visitors->auth_codes_get_phone_by_auth_code_id($auth_code_id);
            if (!empty($sess)) {
                $session_id = $sess[0]->auth_codes_uuid;
            }
        }

        if (empty($session_id)) {
            return $this->respondError('Session ID or auth code ID is required', 400);
        }

        $files = $mod_upload->file_get_uploaded_files($session_id);

        return $this->respondSuccess([
            'files' => $files,
            'count' => count($files)
        ], 'Files retrieved successfully');
    }

    public function uploaded()
    {
        $mod_visitors = new ModVisitors();
        $mod_upload   = new ModUpload();
        $mod_text     = new \App\Models\ModText();

        $auth_code_id = $this->request->getVar('var_auth_code_id') ?? $this->request->getGet('auth_code_id') ?? $this->request->getVar('varAuthCodeId');
        $session_id   = $this->request->getGet('session_id') ?? $this->request->getVar('varSessId');

        if (empty($session_id) && !empty($auth_code_id)) {
            $sess = $mod_visitors->auth_codes_get_phone_by_auth_code_id($auth_code_id);
            if (!empty($sess)) {
                $session_id = $sess[0]->auth_codes_uuid;
            }
        }

        if (empty($session_id)) {
            return $this->respondError('Session ID or auth code ID is required', 400);
        }

        $rawFiles = $mod_upload->file_get_uploaded_files($session_id);
        $items = [];

        foreach ($rawFiles as $file) {
            $item = (array)$file;
            $item['is_text'] = 0;
            $items[] = $item;
        }

        $rawTexts = $mod_text->text_get_uploaded_texts($session_id);
        foreach ($rawTexts as $txt) {
            $src = $txt->text_source ?? 'Mobile Text';
            $ext = 'TEXT';
            $mime = 'text/plain';
            if (stripos($src, 'ocr') !== false || stripos($src, 'image') !== false) {
                $ext = 'OCR';
                $mime = 'text/ocr';
            } elseif (stripos($src, 'qr') !== false || stripos($src, 'scan') !== false) {
                $ext = 'QR';
                $mime = 'text/qr';
            }

            $cleanText = trim(preg_replace('/\s+/', ' ', $txt->text_content ?? ''));
            $dispName  = mb_strlen($cleanText) > 45 ? mb_substr($cleanText, 0, 45) . '...' : ($cleanText ?: 'Text Item');

            $items[] = [
                'status'             => 1,
                'is_text'            => 1,
                'up_file_uuid'       => $txt->text_uuid,
                'up_file_session_id' => $txt->text_session_id,
                'up_file_dev_id'     => $txt->text_dev_id,
                'up_file_Name'       => $dispName,
                'up_file_Orig_Name'  => $dispName,
                'up_file_Sys_Name'   => $txt->text_uuid,
                'up_file_Type'       => $mime,
                'up_file_Extension'  => $ext,
                'up_file_Size'       => (string)strlen($txt->text_content ?? ''),
                'up_file_Created_at' => $txt->text_created_at,
                'text_content'       => $txt->text_content,
                'text_source'        => $src
            ];
        }

        usort($items, function ($a, $b) {
            $dateA = $a['up_file_Created_at'] ?? '';
            $dateB = $b['up_file_Created_at'] ?? '';
            return strcmp($dateB, $dateA);
        });

        return $this->respondSuccess([
            'items' => $items,
            'count' => count($items)
        ], 'Uploaded items retrieved successfully');
    }

    public function download($id = null)
    {
        $mod_upload = new ModUpload();
        $mod_visitors = new ModVisitors();
        $json = $this->request->getJSON(true) ?: $this->request->getPost();
        $file_uuid = $id ?: ($json['var_file_id'] ?? $json['file_uuid'] ?? $this->request->getVar('file_uuid'));

        if (empty($file_uuid)) {
            return $this->respondError('File ID required for download', 400);
        }

        $sess_id = $json['var_sess_id'] ?? $json['session_id'] ?? $this->request->getVar('var_sess_id') ?? $this->request->getVar('var_auth_code_id') ?? session()->get('sess_id') ?? $this->request->getHeaderLine('X-Session-ID');
        if (!empty($sess_id) && is_numeric($sess_id)) {
            $sess = $mod_visitors->auth_codes_get_phone_by_auth_code_id($sess_id);
            if (!empty($sess)) {
                $sess_id = $sess[0]->auth_codes_uuid;
            }
        }

        $found = $mod_upload->file_get_uploaded_by_file_uuid($file_uuid);
        if (empty($found)) {
            return $this->respondError('File not found', 404);
        }

        if (empty($sess_id) || $found[0]->up_file_session_id !== $sess_id) {
            return $this->respondError('Unauthorized: You do not have permission to download this file', 403);
        }

        $fileName = basename($found[0]->up_file_Sys_Name ?? $found[0]->up_file_Name);
        $origName = $found[0]->up_file_Orig_Name ?? $fileName;

        $storage = StorageService::getInstance();
        $fileData = $storage->downloadStream("active/{$fileName}") ?? $storage->downloadStream($fileName);

        if (!$fileData) {
            return $this->respondError('File asset missing in storage', 404);
        }

        $this->response->setHeader('Content-Type', $fileData['type'] ?: 'application/octet-stream');
        $this->response->setHeader('Content-Disposition', 'attachment; filename="' . basename($origName) . '"');
        if (!empty($fileData['size'])) {
            $this->response->setHeader('Content-Length', (string) $fileData['size']);
        }

        if (is_resource($fileData['stream'])) {
            $this->response->sendHeaders();
            fpassthru($fileData['stream']);
            fclose($fileData['stream']);
            exit;
        }

        return $this->response->download(basename($origName), (string) $fileData['stream']);
    }

    public function upload()
    {
        $mod_upload = new ModUpload();
        $mod_visitors = new ModVisitors();
        $mod_upload->ensureColumnsExist();

        $file = $this->request->getFile('uploaded_file')
            ?: $this->request->getFile('file')
            ?: $this->request->getFile('varFile');

        $session_id = $this->request->getVar('varSessId') ?: $this->request->getVar('var_auth_code_id') ?: $this->request->getVar('session_id');
        $dev_id = $this->request->getVar('varDevId') ?: $this->request->getVar('var_dev_uuid') ?: $this->request->getHeaderLine('X-Device-UUID');

        if (!empty($session_id) && is_numeric($session_id)) {
            $sess = $mod_visitors->auth_codes_get_phone_by_auth_code_id($session_id);
            if (!empty($sess)) {
                $session_id = $sess[0]->auth_codes_uuid;
            }
        }

        if (!$file || !$file->isValid()) {
            return $this->respondError('No valid file provided for upload', 400);
        }

        $file_size = $file->getSize();
        $max_file_size = 50 * 1024 * 1024; // 50MB
        if ($file_size <= 0 || $file_size > $max_file_size) {
            return $this->respondError('File size must be between 1 byte and 50MB', 400);
        }

        $resolved_session = $session_id ?: 'general';
        $max_quota = 500 * 1024 * 1024; // 500MB
        if (($mod_upload->get_session_storage_used($resolved_session) + $file_size) > $max_quota) {
            return $this->respondError('Storage quota exceeded (500MB max). Empty your trash.', 413);
        }

        $original_name = $file->getClientName();
        $extension = strtolower($file->getClientExtension());
        $uuid = random_string('alnum', 16);
        $diskName = $uuid . '.' . $extension;
        $file_type = $file->getClientMimeType();

        $storage = StorageService::getInstance();
        $uploaded = $storage->upload("active/{$diskName}", $file->getTempName(), $file_type);

        if ($uploaded) {
            $data = [
                'up_file_uuid'       => $uuid,
                'up_file_session_id' => $resolved_session,
                'up_file_dev_id'     => $dev_id,
                'up_file_Name'       => $diskName,
                'up_file_Orig_Name'  => $original_name,
                'up_file_Sys_Name'   => $diskName,
                'up_file_Extension'  => $extension,
                'up_file_Orig_Extension' => $extension,
                'up_file_Type'       => $file_type,
                'up_file_Size'       => $file_size,
                'up_file_Source'     => 'Android Upload',
                'up_file_Created_at' => date('Y-m-d H:i:s'),
            ];

            $registered = $mod_upload->file_register_uploaded($data);
            if (!$registered) {
                $storage->delete("active/{$diskName}");
                return $this->respondError('Database error while registering uploaded file', 500);
            }

            // Broadcast real-time reload event via Redis Pub/Sub
            (new \App\Libraries\RedisService())->publishEvent((string)$resolved_session, 'reload');

            return $this->respond([
                'success' => true,
                'code'    => 201,
                'status'  => 1,
                'message' => 'File uploaded successfully',
                'data'    => [
                    'status'    => 1,
                    'file_uuid' => $uuid,
                    'file_name' => $original_name,
                    'file_size' => $file_size
                ]
            ], 201);
        }

        return $this->respondError('Failed to store uploaded file in storage', 500);
    }

    public function delete($id = null)
    {
        $mod_upload = new ModUpload();
        $mod_visitors = new \App\Models\ModVisitors();
        $json = $this->request->getJSON(true) ?: $this->request->getRawInput();
        $file_uuid = $id ?: ($json['file_uuid'] ?? $json['var_file_uuid'] ?? $this->request->getVar('file_uuid') ?? $this->request->getVar('var_file_uuid'));

        if (empty($file_uuid)) {
            return $this->respondError('File UUID is required for deletion', 400);
        }

        $sess_id = $json['var_sess_id'] ?? $json['session_id'] ?? $this->request->getVar('var_sess_id') ?? $this->request->getVar('var_auth_code_id') ?? session()->get('sess_id') ?? $this->request->getHeaderLine('X-Session-ID');
        if (!empty($sess_id) && is_numeric($sess_id)) {
            $sess = $mod_visitors->auth_codes_get_phone_by_auth_code_id($sess_id);
            if (!empty($sess)) {
                $sess_id = $sess[0]->auth_codes_uuid;
            }
        }

        $found = $mod_upload->file_get_uploaded_by_file_uuid($file_uuid);
        if (empty($found)) {
            return $this->respondError('File not found or already deleted', 404);
        }

        $fileRecord = $found[0];
        if (empty($sess_id) || $fileRecord->up_file_session_id !== $sess_id) {
            return $this->respondError('Unauthorized: You do not have permission to delete this file', 403);
        }

        $diskName = $fileRecord->up_file_Sys_Name ?? $fileRecord->up_file_Name ?? null;
        $deleted = $mod_upload->file_delete_uploaded_files(['up_file_uuid' => $file_uuid]);

        if ($deleted) {
            if ($diskName) {
                StorageService::getInstance()->move("active/{$diskName}", "trash/{$diskName}");
            }
            if (!empty($sess_id)) {
                (new \App\Libraries\RedisService())->publishEvent((string)$sess_id, 'reload');
            }

            return $this->respond([
                'success' => true,
                'status'  => '1',
                'code'    => 200,
                'message' => 'File deleted successfully',
                'uuid'    => $file_uuid,
                'name'    => $fileRecord->up_file_Orig_Name ?? $diskName,
                'time'    => date('Y-m-d H:i:s'),
                'data'    => ['file_uuid' => $file_uuid]
            ], 200);
        }

        return $this->respondError('Failed to delete file', 500);
    }

    public function batchDelete()
    {
        $mod_upload = new ModUpload();
        $mod_visitors = new \App\Models\ModVisitors();
        $json = $this->request->getJSON(true) ?: $this->request->getPost();

        $file_uuids = $json['var_file_ids'] ?? $json['file_uuids'] ?? [];

        if (is_string($file_uuids)) {
            $file_uuids = array_filter(explode(',', $file_uuids));
        }

        if (empty($file_uuids) || !is_array($file_uuids)) {
            return $this->respondError('Array of file UUIDs required for batch deletion', 400);
        }

        $sess_id = $json['var_sess_id'] ?? $json['session_id'] ?? $this->request->getVar('var_sess_id') ?? $this->request->getVar('var_auth_code_id') ?? session()->get('sess_id') ?? $this->request->getHeaderLine('X-Session-ID');
        if (!empty($sess_id) && is_numeric($sess_id)) {
            $sess = $mod_visitors->auth_codes_get_phone_by_auth_code_id($sess_id);
            if (!empty($sess)) {
                $sess_id = $sess[0]->auth_codes_uuid;
            }
        }

        if (empty($sess_id)) {
            return $this->respondError('Session ID is required for batch deletion', 403);
        }

        $storage = StorageService::getInstance();
        $deleted_count = 0;
        foreach ($file_uuids as $uuid) {
            $uuid = trim($uuid);
            if (!empty($uuid)) {
                $found = $mod_upload->file_get_uploaded_by_file_uuid($uuid);
                if (empty($found)) {
                    continue;
                }
                $fileRecord = $found[0];
                if ($fileRecord->up_file_session_id !== $sess_id) {
                    continue;
                }

                $diskName = $fileRecord->up_file_Sys_Name ?? $fileRecord->up_file_Name ?? null;
                $deleted = $mod_upload->file_delete_uploaded_files(['up_file_uuid' => $uuid]);
                if ($deleted) {
                    $deleted_count++;
                    if ($diskName) {
                        $storage->move("active/{$diskName}", "trash/{$diskName}");
                    }
                }
            }
        }

        if ($deleted_count > 0 && !empty($sess_id)) {
            (new \App\Libraries\RedisService())->publishEvent((string)$sess_id, 'reload');
        }

        return $this->respond([
            'status'          => 1,
            'success'         => true,
            'code'            => 200,
            'message'         => 'Batch deletion completed',
            'deleted_count'   => $deleted_count,
            'data'            => [
                'deleted_count'   => $deleted_count,
                'total_requested' => count($file_uuids)
            ]
        ], 200);
    }
}
