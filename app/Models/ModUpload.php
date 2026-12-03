<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Data access model for active and trashed file metadata (tbl_files, tbl_files_trash),
 * quota accounting, search, tagging, and transactional soft-delete/restore.
 */
class ModUpload extends Model
{
    protected $table = 'tbl_files';
    protected $primaryKey = 'id';

    public function file_make_uploaded_files($file_info)
    {
        $data = [
            'uuid'              => $file_info['up_file_uuid'] ?? $file_info['uuid'] ?? null,
            'session_id'        => $file_info['up_file_session_id'] ?? $file_info['session_id'] ?? null,
            'original_name'     => $file_info['up_file_Orig_Name'] ?? $file_info['original_name'] ?? null,
            'system_name'       => $file_info['up_file_Sys_Name'] ?? $file_info['system_name'] ?? $file_info['up_file_Name'] ?? null,
            'file_type'         => $file_info['up_file_Type'] ?? $file_info['file_type'] ?? 'application/octet-stream',
            'file_size'         => $file_info['up_file_Size'] ?? $file_info['file_size'] ?? 0,
            'created_at'        => $file_info['up_file_Created_at'] ?? $file_info['created_at'] ?? date('Y-m-d H:i:s'),
            'thumbnail_path'    => $file_info['up_file_thumbnail'] ?? $file_info['thumbnail_path'] ?? null,
            'category'          => $file_info['up_file_category'] ?? $file_info['category'] ?? null,
            'preview_available' => (int)($file_info['up_file_preview_available'] ?? $file_info['preview_available'] ?? 0),
            'width'             => $file_info['up_file_width'] ?? $file_info['width'] ?? null,
            'height'            => $file_info['up_file_height'] ?? $file_info['height'] ?? null,
            'expiration_policy' => (int)($file_info['up_file_expiration_policy'] ?? $file_info['expiration_policy'] ?? 0),
            'expires_at'        => $file_info['up_file_expires_at'] ?? $file_info['expires_at'] ?? null,
        ];
        return $this->db->table('tbl_files')->insert($data);
    }

    public function file_register_uploaded($file_info)
    {
        return $this->file_make_uploaded_files($file_info);
    }

    public function get_session_storage_used($sess_id)
    {
        $active_query = $this->db->table('tbl_files')
            ->selectSum('file_size', 'total_size')
            ->where('session_id', $sess_id)
            ->get()->getRow();
        $active_size = $active_query->total_size ?? 0;

        $deleted_size = 0;
        if ($this->db->tableExists('tbl_files_trash')) {
            $deleted_query = $this->db->table('tbl_files_trash')
                ->selectSum('file_size', 'total_size')
                ->where('session_id', $sess_id)
                ->get()->getRow();
            $deleted_size = $deleted_query->total_size ?? 0;
        }

        return $active_size + $deleted_size;
    }

    function bytes_to_human_filesize($bytes, $dec = 2): string
    {
        $size = array('B', 'kB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB');
        $factor = floor((strlen($bytes) - 1) / 3);
        if ($factor == 0)
            $dec = 0;
        return sprintf("%.{$dec}f %s", $bytes / (1024 ** $factor), $size[$factor]);
    }

    public function file_get_uploaded_files($sess_id, $limit = null)
    {
        $builder = $this->db->table('tbl_files');
        $builder->select('*, uuid as up_file_uuid, session_id as up_file_session_id, session_id as up_file_dev_id, original_name as up_file_Name, original_name as up_file_Orig_Name, system_name as up_file_Sys_Name, file_type as up_file_Type, SUBSTRING_INDEX(original_name, ".", -1) as up_file_Extension, file_size as up_file_Size, created_at as up_file_Created_at, thumbnail_path as up_file_thumbnail')
            ->orderBy('created_at', 'DESC')
            ->where('session_id', $sess_id);

        if ($limit !== null) {
            $builder->limit($limit);
        }

        return $builder->get()->getResult();
    }

    public function file_get_uploaded_by_file_uuid($file_uuid)
    {
        $builder = $this->db->table('tbl_files');
        $get_all = $builder
            ->select('*, uuid as up_file_uuid, session_id as up_file_session_id, original_name as up_file_Orig_Name, system_name as up_file_Sys_Name, file_type as up_file_Type, file_size as up_file_Size, created_at as up_file_Created_at, thumbnail_path as up_file_thumbnail')
            ->where('uuid', $file_uuid)
            ->get();
        return $get_all->getResult();
    }

    public function file_delete_uploaded_files($where)
    {
        $uuid = $where['up_file_uuid'] ?? $where['uuid'] ?? null;
        if (!$uuid) return false;

        $builder = $this->db->table('tbl_files');
        $get_info = $builder->where('uuid', $uuid)->get()->getRowArray();
        if (!$get_info) return false;

        unset($get_info['id']);
        $get_info['deleted_at'] = date('Y-m-d H:i:s');

        $this->db->transBegin();
        $this->db->table('tbl_files_trash')->insert($get_info);
        $this->db->table('tbl_files')->where('uuid', $uuid)->delete();

        if ($this->db->transStatus() === false) {
            $this->db->transRollback();
            return false;
        }

        $this->db->transCommit();
        return true;
    }

    public function file_to_delete($phone_file_uuid, $phone_file_name = null)
    {
        return $this->file_delete_uploaded_files(['uuid' => $phone_file_uuid]);
    }

    public function batch_delete_files(array $file_uuids)
    {
        $count = 0;
        foreach ($file_uuids as $uuid) {
            $uuid = trim($uuid);
            if (!empty($uuid)) {
                if ($this->file_delete_uploaded_files(['uuid' => $uuid])) {
                    $count++;
                }
            }
        }
        return $count > 0;
    }

    public function get_deleted_files($sess_id)
    {
        return $this->db->table('tbl_files_trash')
            ->select('*, uuid as up_file_uuid, session_id as up_file_session_id, original_name as up_file_Orig_Name, system_name as up_file_Sys_Name, file_type as up_file_Type, file_size as up_file_Size, created_at as up_file_Created_at, thumbnail_path as up_file_thumbnail')
            ->where('session_id', $sess_id)
            ->orderBy('deleted_at', 'DESC')
            ->get()
            ->getResult();
    }

    public function get_deleted_file_by_uuid($file_uuid, $sess_id)
    {
        return $this->db->table('tbl_files_trash')
            ->select('*, uuid as up_file_uuid, session_id as up_file_session_id, original_name as up_file_Orig_Name, system_name as up_file_Sys_Name, file_type as up_file_Type, file_size as up_file_Size, created_at as up_file_Created_at, thumbnail_path as up_file_thumbnail')
            ->where('uuid', $file_uuid)
            ->where('session_id', $sess_id)
            ->get()
            ->getRow();
    }

    public function restore_file($file)
    {
        $fileObj = (object)$file;
        $uuid = $fileObj->uuid ?? $fileObj->up_file_uuid ?? null;
        if (!$uuid) {
            return false;
        }

        $allowedColumns = [
            'uuid', 'session_id', 'original_name', 'system_name',
            'file_type', 'file_size', 'created_at', 'thumbnail_path',
            'tags', 'category', 'description', 'preview_available',
            'width', 'height', 'expiration_policy', 'expires_at'
        ];

        $rawTrash = $this->db->table('tbl_files_trash')
            ->where('uuid', $uuid)
            ->get()
            ->getRowArray();

        if (!$rawTrash) {
            return false;
        }

        $insertData = [];
        foreach ($allowedColumns as $col) {
            if (array_key_exists($col, $rawTrash)) {
                $insertData[$col] = $rawTrash[$col];
            }
        }

        $this->db->transBegin();
        $this->db->table('tbl_files')->insert($insertData);
        $this->db->table('tbl_files_trash')->where('uuid', $uuid)->delete();

        if ($this->db->transStatus() === false) {
            $this->db->transRollback();
            return false;
        }

        $this->db->transCommit();
        return true;
    }

    public function permanent_delete_file($file_uuid, $sess_id)
    {
        return $this->db->table('tbl_files_trash')
            ->where('uuid', $file_uuid)
            ->where('session_id', $sess_id)
            ->delete();
    }

    public function empty_trash_files($sess_id)
    {
        return $this->db->table('tbl_files_trash')
            ->where('session_id', $sess_id)
            ->delete();
    }

    public function ensureColumnsExist()
    {
    }

    public function getFileIconClass($extension)
    {
        $ext = strtolower($extension);
        $map = [
            'pdf' => ['icon' => 'file-pdf-box', 'color' => 'text-danger'],
            'doc' => ['icon' => 'file-word-box', 'color' => 'text-primary'],
            'docx' => ['icon' => 'file-word-box', 'color' => 'text-primary'],
            'xls' => ['icon' => 'file-excel-box', 'color' => 'text-success'],
            'xlsx' => ['icon' => 'file-excel-box', 'color' => 'text-success'],
            'ppt' => ['icon' => 'file-powerpoint-box', 'color' => 'text-warning'],
            'pptx' => ['icon' => 'file-powerpoint-box', 'color' => 'text-warning'],
            'txt' => ['icon' => 'file-document-box', 'color' => 'text-secondary'],
            'jpg' => ['icon' => 'file-image', 'color' => 'text-info'],
            'jpeg' => ['icon' => 'file-image', 'color' => 'text-info'],
            'png' => ['icon' => 'file-image', 'color' => 'text-info'],
            'gif' => ['icon' => 'file-image', 'color' => 'text-info'],
            'webp' => ['icon' => 'file-image', 'color' => 'text-info'],
            'bmp' => ['icon' => 'file-image', 'color' => 'text-info'],
            'mp4' => ['icon' => 'file-video', 'color' => 'text-danger'],
            'avi' => ['icon' => 'file-video', 'color' => 'text-danger'],
            'mov' => ['icon' => 'file-video', 'color' => 'text-danger'],
            'wmv' => ['icon' => 'file-video', 'color' => 'text-danger'],
            'webm' => ['icon' => 'file-video', 'color' => 'text-danger'],
            'mp3' => ['icon' => 'file-music', 'color' => 'text-warning'],
            'wav' => ['icon' => 'file-music', 'color' => 'text-warning'],
            'flac' => ['icon' => 'file-music', 'color' => 'text-warning'],
            'aac' => ['icon' => 'file-music', 'color' => 'text-warning'],
            'ogg' => ['icon' => 'file-music', 'color' => 'text-warning'],
            'zip' => ['icon' => 'folder-zip-outline', 'color' => 'text-secondary'],
            'rar' => ['icon' => 'folder-zip-outline', 'color' => 'text-secondary'],
            '7z' => ['icon' => 'folder-zip-outline', 'color' => 'text-secondary'],
            'tar' => ['icon' => 'folder-zip-outline', 'color' => 'text-secondary'],
            'gz' => ['icon' => 'folder-zip-outline', 'color' => 'text-secondary'],
            'html' => ['icon' => 'language-html5', 'color' => 'text-danger'],
            'css' => ['icon' => 'language-css3', 'color' => 'text-primary'],
            'js' => ['icon' => 'language-javascript', 'color' => 'text-warning'],
            'php' => ['icon' => 'language-php', 'color' => 'text-info'],
            'py' => ['icon' => 'language-python', 'color' => 'text-success'],
            'json' => ['icon' => 'code-json', 'color' => 'text-secondary'],
            'xml' => ['icon' => 'file-xml-box', 'color' => 'text-secondary'],
            'sql' => ['icon' => 'database', 'color' => 'text-info'],
        ];
        return $map[$ext] ?? ['icon' => 'file-outline', 'color' => 'text-muted'];
    }

    public function search_files($sess_id, $search_term = '', $category = '', $tags = [], $file_type = '')
    {
        $builder = $this->db->table('tbl_files');
        $builder->select('*, uuid as up_file_uuid, session_id as up_file_session_id, original_name as up_file_Orig_Name, system_name as up_file_Sys_Name, file_type as up_file_Type, file_size as up_file_Size, created_at as up_file_Created_at, thumbnail_path as up_file_thumbnail, tags as up_file_tags, category as up_file_category, description as up_file_description');

        $builder->where('session_id', $sess_id);

        if (!empty($search_term)) {
            $builder->groupStart()
                ->like('original_name', $search_term)
                ->orLike('description', $search_term)
                ->orLike('tags', $search_term)
                ->groupEnd();
        }

        if (!empty($category)) {
            $builder->where('category', $category);
        }

        if (!empty($file_type)) {
            $builder->like('file_type', $file_type);
        }

        if (!empty($tags) && is_array($tags)) {
            foreach ($tags as $tag) {
                $tag = trim($tag);
                if (!empty($tag)) {
                    $builder->like('tags', $tag);
                }
            }
        }

        return $builder->orderBy('created_at', 'DESC')->get()->getResult();
    }

    public function rename_file($file_uuid, $new_name)
    {
        if (empty($file_uuid) || empty($new_name)) {
            return false;
        }
        return $this->db->table('tbl_files')
            ->where('uuid', $file_uuid)
            ->update(['original_name' => $new_name]);
    }

    public function update_file_metadata($file_uuid, array $metadata)
    {
        if (empty($file_uuid) || empty($metadata)) {
            return false;
        }
        $data = [];
        if (isset($metadata['up_file_category']) || isset($metadata['category'])) {
            $data['category'] = $metadata['up_file_category'] ?? $metadata['category'];
        }
        if (isset($metadata['up_file_description']) || isset($metadata['description'])) {
            $data['description'] = $metadata['up_file_description'] ?? $metadata['description'];
        }
        if (isset($metadata['up_file_tags']) || isset($metadata['tags'])) {
            $tagsVal = $metadata['up_file_tags'] ?? $metadata['tags'];
            $data['tags'] = is_array($tagsVal) ? implode(',', $tagsVal) : $tagsVal;
        }
        if (empty($data)) {
            return false;
        }
        return $this->db->table('tbl_files')
            ->where('uuid', $file_uuid)
            ->update($data);
    }

    public function add_file_tag($file_uuid, $tag_name)
    {
        $tag_name = trim($tag_name);
        if (empty($file_uuid) || empty($tag_name)) {
            return false;
        }
        $row = $this->db->table('tbl_files')->select('tags')->where('uuid', $file_uuid)->get()->getRow();
        if (!$row) {
            return false;
        }
        $existing = !empty($row->tags) ? array_map('trim', explode(',', $row->tags)) : [];
        if (!in_array($tag_name, $existing)) {
            $existing[] = $tag_name;
        }
        return $this->db->table('tbl_files')
            ->where('uuid', $file_uuid)
            ->update(['tags' => implode(',', array_filter($existing))]);
    }

    public function remove_file_tag($file_uuid, $tag_name)
    {
        $tag_name = trim($tag_name);
        if (empty($file_uuid) || empty($tag_name)) {
            return false;
        }
        $row = $this->db->table('tbl_files')->select('tags')->where('uuid', $file_uuid)->get()->getRow();
        if (!$row) {
            return false;
        }
        $existing = !empty($row->tags) ? array_map('trim', explode(',', $row->tags)) : [];
        $updated = array_diff($existing, [$tag_name]);
        return $this->db->table('tbl_files')
            ->where('uuid', $file_uuid)
            ->update(['tags' => implode(',', array_values($updated))]);
    }

    public function update_file_description($file_uuid, $description)
    {
        if (empty($file_uuid)) {
            return false;
        }
        return $this->db->table('tbl_files')
            ->where('uuid', $file_uuid)
            ->update(['description' => $description]);
    }

    public function get_file_categories()
    {
        return [
            'Images',
            'Documents',
            'Audio',
            'Video',
            'Archives',
            'Code',
            'Other'
        ];
    }

    public function get_file_tags()
    {
        $rows = $this->db->table('tbl_files')
            ->select('tags')
            ->where('tags IS NOT NULL')
            ->where('tags !=', '')
            ->get()
            ->getResult();

        $allTags = [];
        foreach ($rows as $r) {
            if (!empty($r->tags)) {
                $parts = array_map('trim', explode(',', $r->tags));
                foreach ($parts as $p) {
                    if (!empty($p) && !in_array($p, $allTags)) {
                        $allTags[] = $p;
                    }
                }
            }
        }
        return $allTags;
    }
}
