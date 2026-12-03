<?php

namespace App\Controllers;

use App\Libraries\StorageService;
use App\Models\ModUpload;
use CodeIgniter\API\ResponseTrait;

/**
 * Session-authenticated browser file management API (search, rename, tags,
 * categories, descriptions, preview metadata, batch delete, and batch ZIP download).
 */
class FileManager extends BaseController
{
    use ResponseTrait;

    private function ownsFile(ModUpload $mod_upload, string $file_uuid): bool
    {
        $sess_id = $this->session->get('sess_id');
        if (empty($sess_id)) {
            return false;
        }
        $file = $mod_upload->file_get_uploaded_by_file_uuid($file_uuid);
        return !empty($file) && isset($file[0]) && $file[0]->up_file_session_id === $sess_id;
    }

    public function search() {
        $mod_upload = new ModUpload();

        $search_term = $this->request->getVar('search') ?? '';
        $category = $this->request->getVar('category') ?? '';
        $tags = $this->request->getVar('tags') ? explode(',', $this->request->getVar('tags')) : [];
        $file_type = $this->request->getVar('file_type') ?? '';

        $sess_id = $this->session->get('sess_id');
        $results = $mod_upload->search_files($sess_id, $search_term, $category, $tags, $file_type);

        return $this->respond([
            'status' => 1,
            'files' => $results
        ]);
    }

    public function rename() {
        $mod_upload = new ModUpload();

        $file_uuid = $this->request->getVar('file_uuid');
        $new_name = $this->request->getVar('new_name');

        if (empty($file_uuid) || empty($new_name)) {
            return $this->respond([
                'status' => 0,
                'message' => 'File UUID and new name are required'
            ]);
        }

        if (!$this->ownsFile($mod_upload, $file_uuid)) {
            return $this->respond(['status' => 0, 'message' => 'Forbidden'], 403);
        }

        $result = $mod_upload->rename_file($file_uuid, $new_name);

        if ($result && session()->get('sess_id')) {
            (new \App\Libraries\RedisService())->publishEvent((string)session()->get('sess_id'), 'reload');
        }

        return $this->respond([
            'status' => $result ? 1 : 0,
            'message' => $result ? 'File renamed successfully' : 'Failed to rename file'
        ]);
    }

    public function add_tag() {
        $mod_upload = new ModUpload();

        $file_uuid = $this->request->getVar('file_uuid');
        $tag_name = $this->request->getVar('tag_name');

        if (empty($file_uuid) || empty($tag_name)) {
            return $this->respond([
                'status' => 0,
                'message' => 'File UUID and tag name are required'
            ]);
        }

        if (!$this->ownsFile($mod_upload, $file_uuid)) {
            return $this->respond(['status' => 0, 'message' => 'Forbidden'], 403);
        }

        $result = $mod_upload->add_file_tag($file_uuid, $tag_name);

        return $this->respond([
            'status' => $result ? 1 : 0,
            'message' => $result ? 'Tag added successfully' : 'Failed to add tag'
        ]);
    }

    public function remove_tag() {
        $mod_upload = new ModUpload();

        $file_uuid = $this->request->getVar('file_uuid');
        $tag_name = $this->request->getVar('tag_name');

        if (empty($file_uuid) || empty($tag_name)) {
            return $this->respond([
                'status' => 0,
                'message' => 'File UUID and tag name are required'
            ]);
        }

        if (!$this->ownsFile($mod_upload, $file_uuid)) {
            return $this->respond(['status' => 0, 'message' => 'Forbidden'], 403);
        }

        $result = $mod_upload->remove_file_tag($file_uuid, $tag_name);

        return $this->respond([
            'status' => $result ? 1 : 0,
            'message' => $result ? 'Tag removed successfully' : 'Failed to remove tag'
        ]);
    }

    public function update_category() {
        $mod_upload = new ModUpload();

        $file_uuid = $this->request->getVar('file_uuid');
        $category = $this->request->getVar('category');

        if (empty($file_uuid)) {
            return $this->respond([
                'status' => 0,
                'message' => 'File UUID is required'
            ]);
        }

        if (!$this->ownsFile($mod_upload, $file_uuid)) {
            return $this->respond(['status' => 0, 'message' => 'Forbidden'], 403);
        }

        $result = $mod_upload->update_file_metadata($file_uuid, ['up_file_category' => $category]);

        return $this->respond([
            'status' => $result ? 1 : 0,
            'message' => $result ? 'Category updated successfully' : 'Failed to update category'
        ]);
    }

    public function batch_delete() {
        $mod_upload = new ModUpload();

        $file_uuids = $this->request->getVar('file_uuids');

        if (empty($file_uuids) || !is_array($file_uuids)) {
            return $this->respond([
                'status' => 0,
                'message' => 'File UUIDs array is required'
            ]);
        }

        $sess_id = $this->session->get('sess_id');
        $storage = StorageService::getInstance();
        $owned_uuids = [];
        foreach ($file_uuids as $uuid) {
            $file_data = $mod_upload->file_get_uploaded_by_file_uuid($uuid);
            if (!empty($file_data) && isset($file_data[0]) && $file_data[0]->up_file_session_id === $sess_id) {
                $owned_uuids[] = $uuid;
                $diskName = basename($file_data[0]->up_file_Sys_Name ?? $file_data[0]->up_file_Name ?? '');
                if ($diskName) {
                    $storage->move("active/{$diskName}", "trash/{$diskName}");
                }
            }
        }

        $result = !empty($owned_uuids) ? $mod_upload->batch_delete_files($owned_uuids) : false;

        if ($result && $sess_id) {
            (new \App\Libraries\RedisService())->publishEvent((string)$sess_id, 'reload');
        }

        return $this->respond([
            'status' => $result ? 1 : 0,
            'message' => $result ? 'Files deleted successfully' : 'Failed to delete some files',
            'deleted_count' => $result ? count($owned_uuids) : 0
        ]);
    }

    public function batch_add_tag() {
        $mod_upload = new ModUpload();

        $file_uuids = $this->request->getVar('file_uuids');
        $tag_name = $this->request->getVar('tag_name');

        if (empty($file_uuids) || !is_array($file_uuids) || empty($tag_name)) {
            return $this->respond([
                'status' => 0,
                'message' => 'File UUIDs array and tag name are required'
            ]);
        }

        $success_count = 0;
        foreach ($file_uuids as $uuid) {
            if ($this->ownsFile($mod_upload, $uuid) && $mod_upload->add_file_tag($uuid, $tag_name)) {
                $success_count++;
            }
        }

        return $this->respond([
            'status' => 1,
            'message' => "Tag added to {$success_count} of " . count($file_uuids) . " files",
            'success_count' => $success_count
        ]);
    }

    public function get_file_details($file_uuid = null) {
        $mod_upload = new ModUpload();

        if (empty($file_uuid)) {
            $file_uuid = $this->request->getVar('file_uuid');
        }

        if (empty($file_uuid)) {
            return $this->respond([
                'status' => 0,
                'message' => 'File UUID is required'
            ]);
        }

        $sess_id = $this->session->get('sess_id');
        $file = $mod_upload->file_get_uploaded_by_file_uuid($file_uuid);
        if (!empty($file) && $file[0]->up_file_session_id !== $sess_id) {
            return $this->respond(['status' => 0, 'message' => 'Forbidden'], 403);
        }

        if (empty($file)) {
            // Fallback: check the trash/deleted table
            if ($sess_id) {
                $deleted_file = $mod_upload->get_deleted_file_by_uuid($file_uuid, $sess_id);
                if ($deleted_file) {
                    $file = [$deleted_file]; // Return as array to maintain compatibility
                }
            }
        }

        if (empty($file)) {
            return $this->respond([
                'status' => 0,
                'message' => 'File not found'
            ]);
        }

        $file = $file[0];
        $categories = $mod_upload->get_file_categories();
        $tags = $mod_upload->get_file_tags();

        return $this->respond([
            'status' => 1,
            'file' => $file,
            'categories' => $categories,
            'available_tags' => $tags
        ]);
    }

    public function update_description() {
        $mod_upload = new ModUpload();

        $file_uuid = $this->request->getVar('file_uuid');
        $description = $this->request->getVar('description');

        if (empty($file_uuid)) {
            return $this->respond([
                'status' => 0,
                'message' => 'File UUID is required'
            ]);
        }

        if (!$this->ownsFile($mod_upload, $file_uuid)) {
            return $this->respond(['status' => 0, 'message' => 'Forbidden'], 403);
        }

        $result = $mod_upload->update_file_description($file_uuid, $description);

        return $this->respond([
            'status' => $result ? 1 : 0,
            'message' => $result ? 'Description updated successfully' : 'Failed to update description'
        ]);
    }

    public function get_categories_and_tags() {
        $mod_upload = new ModUpload();

        return $this->respond([
            'status' => 1,
            'categories' => $mod_upload->get_file_categories(),
            'tags' => $mod_upload->get_file_tags()
        ]);
    }

    public function batch_download() {
        $mod_upload = new ModUpload();
        $file_uuids = $this->request->getPost('file_uuids');

        if (empty($file_uuids) || !is_array($file_uuids)) {
            return redirect()->back()->with('error', 'No files selected for download.');
        }

        $zipDir = WRITEPATH . 'uploads/';
        if (!is_dir($zipDir)) {
            @mkdir($zipDir, 0777, true);
        }
        $zipFile = $zipDir . 'P2P_Batch_Download_' . time() . '.zip';
        $zip = new \ZipArchive();

        if ($zip->open($zipFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== TRUE) {
            return redirect()->back()->with('error', 'Could not create ZIP archive.');
        }

        $sess_id = $this->session->get('sess_id');
        $storage = StorageService::getInstance();
        $filesAdded = 0;
        $usedNames = [];
        foreach ($file_uuids as $uuid) {
            $file_data = $mod_upload->file_get_uploaded_by_file_uuid($uuid);
            if (!empty($file_data) && isset($file_data[0]) && $file_data[0]->up_file_session_id === $sess_id) {
                $file = $file_data[0];
                $diskName = basename($file->up_file_Sys_Name ?? $file->up_file_Name ?? '');
                $origName = basename($file->up_file_Orig_Name ?? $diskName);

                $entryName = $origName;
                if (isset($usedNames[$origName])) {
                    $usedNames[$origName]++;
                    $pathInfo = pathinfo($origName);
                    $filename = $pathInfo['filename'];
                    $ext = !empty($pathInfo['extension']) ? ('.' . $pathInfo['extension']) : '';
                    $entryName = "{$filename} ({$usedNames[$origName]}){$ext}";
                } else {
                    $usedNames[$origName] = 0;
                }

                $fileData = $storage->downloadStream("active/{$diskName}") ?? $storage->downloadStream($diskName);
                if ($fileData && is_resource($fileData['stream'])) {
                    $content = stream_get_contents($fileData['stream']);
                    fclose($fileData['stream']);
                    $zip->addFromString($entryName, $content);
                    $filesAdded++;
                }
            }
        }

        $zip->close();

        if ($filesAdded === 0) {
            if (file_exists($zipFile)) {
                @unlink($zipFile);
            }
            return redirect()->back()->with('error', 'None of the selected files could be found in storage.');
        }

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="P2P_Batch_Download.zip"');
        header('Content-Length: ' . filesize($zipFile));
        readfile($zipFile);
        @unlink($zipFile);
        exit;
    }
}
