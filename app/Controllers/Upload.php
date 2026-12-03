<?php

namespace App\Controllers;

use App\Libraries\StorageService;
use App\Models\ModDevice;
use App\Models\ModUpload;
use App\Models\ModVisitors;
use CodeIgniter\API\ResponseTrait;

/**
 * Handles browser and mobile file uploads, quota/size validation,
 * MinIO/S3 persistence, metadata registration, and SSE reload broadcasts.
 */
class Upload extends BaseController
{
    use ResponseTrait;

    public function file_uploaded_by_browser()
    {
        $mod_upload = new ModUpload();
        $mod_upload->ensureColumnsExist();
        $dated = date('Y-m-d H:i:s');
        $uuid = random_string('alnum', 16);

        if ($this->request->getFile('file')) {
            $uploaded_File = $this->request->getFile('file');

            // Quota Check
            $max_quota = 500 * 1024 * 1024; // 500MB
            $used_quota = $mod_upload->get_session_storage_used($this->session->get('sess_id'));
            
            if (($used_quota + $uploaded_File->getSize()) > $max_quota) {
                return $this->respond([
                    'status' => 0,
                    'time' => $dated,
                    'message' => 'Storage quota exceeded! (500MB max). Please delete files permanently from Trash to free up space.',
                    'error_type' => 'quota_exceeded'
                ]);
            }

            // Validate file
            $validation_result = $this->validateFile($uploaded_File);
            if (!$validation_result['valid']) {
                return $this->respond([
                    'status' => 0,
                    'time' => $dated,
                    'message' => $validation_result['message'],
                    'error_type' => $validation_result['error_type']
                ]);
            }

            $originalName = $uploaded_File->getClientName();
            $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName);
            $safeName = str_replace(['..', '/', '\\'], '_', $safeName);
            $extension = strtolower($uploaded_File->getClientExtension());
            $diskName = $uuid . '.' . $extension;

            // Generate dimensions before moving/uploading
            $thumbnail_path = null;
            $image_dimensions = null;
            $preview_available = 0;
            $image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];

            if (in_array($extension, $image_extensions)) {
                $image_dimensions = $this->getImageDimensions($uploaded_File->getTempName());
                $preview_available = 1;
            }

            // Save file to MinIO / S3 storage
            $storage = StorageService::getInstance();
            if (!$storage->upload("active/{$diskName}", $uploaded_File->getTempName(), $uploaded_File->getClientMimeType())) {
                return $this->respond([
                    'status' => 0,
                    'time' => $dated,
                    'message' => "Failed to save file to storage",
                    'error_type' => 'server_error'
                ]);
            }

            // Auto-categorize file
            $category = $this->categorizeFile($extension);

            $expiration_policy = $this->request->getVar('expiration_policy') ?: 0;
            $expires_at = null;
            if ($expiration_policy == 1) {
                $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));
            }

            $uploaded_file_info = [
                'up_file_uuid' => $uuid,
                'up_file_session_id' => $this->session->get('sess_id'),
                'up_file_dev_id' => $this->session->get('phone_id'),
                'up_file_Name' => $diskName,
                'up_file_Sys_Name' => $diskName,
                'up_file_Orig_Name' => $originalName,
                'up_file_Type' => $uploaded_File->getClientMimeType(),
                'up_file_Extension' => $extension,
                'up_file_Orig_Extension' => $extension,
                'up_file_Size' => $uploaded_File->getSize(),
                'up_file_Source' => "Browser Upload",
                'up_file_Created_at' => $dated,
                'up_file_thumbnail' => $thumbnail_path,
                'up_file_category' => $category,
                'up_file_preview_available' => $preview_available,
                'up_file_width' => $image_dimensions ? $image_dimensions['width'] : null,
                'up_file_height' => $image_dimensions ? $image_dimensions['height'] : null,
                'up_file_expiration_policy' => $expiration_policy,
                'up_file_expires_at' => $expires_at,
            ];

            $pushed = $mod_upload->file_register_uploaded($uploaded_file_info);

            if ($pushed) {
                // Broadcast real-time reload event via Redis Pub/Sub
                (new \App\Libraries\RedisService())->publishEvent((string)$uploaded_file_info['up_file_session_id'], 'reload');

                return $this->respond([
                    'status' => 1,
                    'time' => $dated,
                    'message' => "File Uploaded Successfully",
                    'file_uuid' => $uuid,
                    'file_name' => $originalName,
                    'file_size' => $uploaded_File->getSize()
                ]);
            }
            else {
                // Clean up uploaded file from storage if database insert failed
                $storage->delete("active/{$diskName}");
                return $this->respond([
                    'status' => 0,
                    'time' => $dated,
                    'message' => "Database error occurred while saving file information",
                    'error_type' => 'database_error'
                ]);
            }
        }
        else {
            return $this->respond([
                'status' => 0,
                'time' => $dated,
                'message' => "No file received",
                'error_type' => 'no_file'
            ]);
        }
    }

    public function file_uploaded_by_phone()
    {
        $mod_upload = new ModUpload();

        $dated = date('Y-m-d H:i:s');
        $uuid = random_string('alnum', 16);
        $ret = array();

        if ($this->request->getPost()) {
            $file_dev_id = $this->request->getVar('varDevId');
            $file_sess_id = $this->request->getVar('varSessId');

            $uploaded_File = $this->request->getFile('uploaded_file');
            
            if (!$uploaded_File || !$uploaded_File->isValid()) {
                return $this->respond([
                    'status' => 0,
                    'time' => $dated,
                    'message' => "Invalid file or upload error."
                ]);
            }

            // Quota Check
            $max_quota = 500 * 1024 * 1024; // 500MB
            $used_quota = $mod_upload->get_session_storage_used($file_sess_id);
            if (($used_quota + $uploaded_File->getSize()) > $max_quota) {
                return $this->respond([
                    'status' => 0,
                    'time' => $dated,
                    'message' => 'Storage quota exceeded (500MB limit). Empty your trash.'
                ]);
            }

            $originalName = $uploaded_File->getClientName();
            $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName);
            $safeName = str_replace(['..', '/', '\\'], '_', $safeName);
            $extension = strtolower($uploaded_File->getClientExtension());
            $diskName = $uuid . '.' . $extension;

            // Upload file to MinIO / S3 storage
            $storage = StorageService::getInstance();
            if ($storage->upload("active/{$diskName}", $uploaded_File->getTempName(), $uploaded_File->getClientMimeType())) {
                $data = [
                    'up_file_uuid' => $uuid,
                    'up_file_session_id' => $file_sess_id,
                    'up_file_dev_id' => $file_dev_id,
                    'up_file_Name' => $diskName,
                    'up_file_Sys_Name' => $diskName,
                    'up_file_Orig_Name' => $originalName,
                    'up_file_Type' => $uploaded_File->getClientMimeType(),
                    'up_file_Extension' => $extension,
                    'up_file_Orig_Extension' => $extension,
                    'up_file_Size' => $uploaded_File->getSize(),
                    'up_file_Source' => "Android Upload",
                    'up_file_Created_at' => $dated,
                ];

                $pushed = $mod_upload->file_register_uploaded($data);

                if ($pushed) {
                    // Broadcast real-time reload event via Redis Pub/Sub
                    (new \App\Libraries\RedisService())->publishEvent((string)$file_sess_id, 'reload');

                    return $this->respond([
                        'status' => 1,
                        'time' => $dated,
                        'message' => "File Uploaded Successfully"
                    ]);
                } else {
                    $storage->delete("active/{$diskName}");
                    return $this->respond([
                        'status' => 0,
                        'time' => $dated,
                        'message' => "Successfully uploaded but failed to register in database."
                    ]);
                }
            } else {
                return $this->respond([
                    'status' => 0,
                    'time' => $dated,
                    'message' => "Failed to save file to storage."
                ]);
            }
        }
        else {
            return $this->respond([
                'status' => 2,
                'time' => $dated,
                'message' => "Unexpected request sent"
            ]);
        }
    }

    public function file_uploaded_by_phone_session()
    {
        $mod_upload = new ModUpload();
        $mod_visitors = new ModVisitors();

        $dated = date('Y-m-d H:i:s');

        $phone_dev_id = $this->request->getVar('var_dev_uuid') ?: $this->request->getHeaderLine('X-Device-UUID');
        $phone_sess_id = $this->request->getVar('var_auth_code_id') ?: $this->request->getVar('var_sess_id');

        if (!empty($phone_sess_id) && is_numeric($phone_sess_id)) {
            $sess = $mod_visitors->auth_codes_get_phone_by_auth_code_id($phone_sess_id);
            if (!empty($sess)) {
                $phone_sess_id = $sess[0]->auth_codes_uuid;
            }
        }

        $uploaded_files_by_session_and_devid = $mod_upload->file_get_uploaded_files($phone_sess_id);

        return $this->respond([
            'status' => 1,
            'time' => $dated,
            'file_info' => $uploaded_files_by_session_and_devid,
            'summarizer' => $uploaded_files_by_session_and_devid
        ]);
    }

    private function validateFile($file)
    {
        // Check if file is valid
        if (!$file->isValid()) {
            return [
                'valid' => false,
                'message' => "Invalid file uploaded",
                'error_type' => 'invalid_file'
            ];
        }

        // Check for upload errors
        if ($file->getError() !== UPLOAD_ERR_OK) {
            $error_messages = [
                UPLOAD_ERR_INI_SIZE => "File size exceeds server limit",
                UPLOAD_ERR_FORM_SIZE => "File size exceeds form limit",
                UPLOAD_ERR_PARTIAL => "File was only partially uploaded",
                UPLOAD_ERR_NO_FILE => "No file was uploaded",
                UPLOAD_ERR_NO_TMP_DIR => "Missing temporary folder",
                UPLOAD_ERR_CANT_WRITE => "Failed to write file to disk",
                UPLOAD_ERR_EXTENSION => "File upload stopped by extension"
            ];

            $error_msg = isset($error_messages[$file->getError()])
                ? $error_messages[$file->getError()]
                : "Unknown upload error";

            return [
                'valid' => false,
                'message' => $error_msg,
                'error_type' => 'upload_error'
            ];
        }

        $max_file_size = 50 * 1024 * 1024; // 50MB
        $client_name = $file->getClientName();
        $extension = strtolower($file->getClientExtension());
        $file_size = $file->getSize();

        // Check file extension removed (all file types now allowed)

        // Check file size
        if ($file_size > $max_file_size) {
            return [
                'valid' => false,
                'message' => "File size too large. Maximum allowed size is " . $this->formatBytes($max_file_size),
                'error_type' => 'file_too_large'
            ];
        }

        // Check for minimum file size (0 bytes)
        if ($file_size == 0) {
            return [
                'valid' => false,
                'message' => "Empty file uploaded",
                'error_type' => 'empty_file'
            ];
        }

        // Check filename length
        if (strlen($client_name) > 255) {
            return [
                'valid' => false,
                'message' => "Filename too long",
                'error_type' => 'filename_too_long'
            ];
        }

        // Check for suspicious filenames
        $suspicious_patterns = ['/../', '/..\\', '<script', 'javascript:', 'vbscript:'];
        foreach ($suspicious_patterns as $pattern) {
            if (stripos($client_name, $pattern) !== false) {
                return [
                    'valid' => false,
                    'message' => "Suspicious filename detected",
                    'error_type' => 'suspicious_file'
                ];
            }
        }

        return ['valid' => true];
    }


    private function getImageDimensions($file_path)
    {
        $image_info = getimagesize($file_path);
        if ($image_info) {
            return [
                'width' => $image_info[0],
                'height' => $image_info[1]
            ];
        }
        return null;
    }

    private function formatBytes($bytes, $precision = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }

    private function categorizeFile($extension)
    {
        $extension = strtolower($extension);

        $categories = [
            'Documents' => ['pdf', 'doc', 'docx', 'txt', 'rtf', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods'],
            'Images' => ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp', 'svg', 'ico'],
            'Videos' => ['mp4', 'avi', 'mov', 'wmv', 'flv', 'webm', 'mkv', 'mpg', 'mpeg'],
            'Audio' => ['mp3', 'wav', 'flac', 'aac', 'ogg', 'wma', 'm4a'],
            'Archives' => ['zip', 'rar', '7z', 'tar', 'gz', 'bz2', 'xz'],
            'Code' => ['html', 'css', 'js', 'php', 'py', 'java', 'cpp', 'c', 'h', 'xml', 'json', 'yaml', 'yml', 'sql']
        ];

        foreach ($categories as $category => $extensions) {
            if (in_array($extension, $extensions)) {
                return $category;
            }
        }

        return 'Other';
    }
}
