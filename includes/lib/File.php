<?php
namespace lib;

class File {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

     
    public function rename($uid, $fileId, $newName) {
         
        if (preg_match('/[\\/:*?"<>|]/', $newName)) {
            return ['code' => -1, 'msg' => '名称包含非法字符'];
        }
        
         
        $file = $this->db->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=:uid", [':id' => $fileId, ':uid' => $uid]);
        if (!$file) {
            return ['code' => -1, 'msg' => '文件不存在'];
        }

         
        $ext = $file['type'];  
         
         
        
         
         
        $newExt = get_file_ext($newName);
        if (!$newExt && $file['type']) {
            $newName .= '.' . $file['type'];
        }

         
        $exists = $this->db->getRow("SELECT id FROM pre_file WHERE uid=:uid AND folder_id=:fid AND name=:name AND id!=:id", 
            [':uid' => $uid, ':fid' => $file['folder_id'], ':name' => $newName, ':id' => $fileId]);
        
        if ($exists) {
            return ['code' => -1, 'msg' => '同名文件已存在'];
        }

         
        if ($this->db->update('file', ['name' => $newName], ['id' => $fileId])) {
            $this->log($uid, 'rename_file', "Renamed file {$fileId} to '$newName'");
            return ['code' => 0, 'msg' => '重命名成功'];
        }
        return ['code' => -1, 'msg' => '重命名失败'];
    }

     
    public function setPassword($uid, $fileId, $password, $oldPassword = null) {
        $file = $this->db->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=:uid", [':id' => $fileId, ':uid' => $uid]);
        if (!$file) {
            return ['code' => -1, 'msg' => '文件不存在'];
        }

         
         
         
         
        if (!empty($file['pwd'])) {
            if (empty($oldPassword)) {
                 return ['code' => -1, 'msg' => '请输入原密码进行验证'];
            }
            if (!$this->verifyPassword($oldPassword, $file['pwd'])) {
                 return ['code' => -1, 'msg' => '原密码错误'];
            }
        }

         
        if (!empty($password) && strlen($password) < 4) {
            return ['code' => -1, 'msg' => '密码长度至少4位'];
        }

         
         
        $pwdToStore = empty($password) ? null : $password;

        if ($this->db->update('file', ['pwd' => $pwdToStore], ['id' => $fileId])) {
            $this->log($uid, 'set_password', "Set password for file {$fileId}");
            return ['code' => 0, 'msg' => '密码设置成功'];
        }
        return ['code' => -1, 'msg' => '设置失败'];
    }

     
    public function getPassword($uid, $fileId) {
        $file = $this->db->getRow("SELECT pwd FROM pre_file WHERE id=:id AND uid=:uid", [':id' => $fileId, ':uid' => $uid]);
        if (!$file) return null;
        
        $pwd = $file['pwd'];
        if (empty($pwd)) return '';
        
         
         
        $info = password_get_info($pwd);
        if ($info['algo'] != 0) {
            return '';  
        }
        
        return $pwd;
    }

     
    public function verifyPassword($input, $stored) {
        if (empty($stored)) return true;
         
        $info = password_get_info($stored);
        if ($info['algo'] != 0) {
            return password_verify($input, $stored);
        } else {
            return $input === $stored;
        }
    }

     
    public function batchRename($uid, $fileIds, $namePattern) {
         
        $count = 0;
        $files = $this->db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND id IN (".implode(',', array_map('intval', $fileIds)).")", [':uid'=>$uid]);
        
        foreach ($files as $index => $file) {
            $newName = str_replace('{i}', $index + 1, $namePattern);
            $newName = str_replace('{name}', pathinfo($file['name'], PATHINFO_FILENAME), $newName);
            
             
            $ext = get_file_ext($file['name']);
            if($ext) $newName .= '.'.$ext;

             
            $newName = $this->getUniqueName($uid, $file['folder_id'], $newName, $file['id']);
            
            if ($this->db->update('file', ['name' => $newName], ['id' => $file['id']])) {
                $count++;
            }
        }
        return ['code' => 0, 'msg' => "成功重命名 {$count} 个文件"];
    }

     
    public function batchSetPassword($uid, $fileIds, $password) {
        $pwdHash = empty($password) ? null : password_hash($password, PASSWORD_DEFAULT);
         
        $ids = implode(',', array_map('intval', $fileIds));
        $sql = "UPDATE pre_file SET pwd=:pwd WHERE uid=:uid AND id IN ($ids)";
        $res = $this->db->exec($sql, [':pwd'=>$pwdHash, ':uid'=>$uid]);
        
        $this->log($uid, 'batch_set_password', "Batch set password for " . count($fileIds) . " files");
        return ['code' => 0, 'msg' => "批量设置成功"];
    }

     
    public function copy($uid, $fileId, $targetFolderId) {
        $file = $this->db->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=:uid", [':id' => $fileId, ':uid' => $uid]);
        if (!$file) return ['code' => -1, 'msg' => '文件不存在'];
        
         
        $newName = $this->getUniqueName($uid, $targetFolderId, $file['name']);
        
        $data = $file;
        unset($data['id']);
        $data['folder_id'] = $targetFolderId;
        $data['name'] = $newName;
        $data['addtime'] = date('Y-m-d H:i:s');
        
         
         
         
         
         
         
        
        if ($this->db->insert('file', $data)) {
            $newId = $this->db->lastInsertId();
            if ($uid > 0) {
                $this->db->exec("UPDATE pre_user SET storage_used=storage_used+:size WHERE uid=:uid", [':size' => $file['size'], ':uid' => $uid]);
            }
            $this->log($uid, 'copy_file', "Copied file $fileId to folder $targetFolderId (New ID: $newId)");
            return ['code' => 0, 'msg' => '复制成功', 'new_id' => $newId];
        }
        return ['code' => -1, 'msg' => '复制失败'];
    }

     
    public function batchCopy($uid, $fileIds, $targetFolderId) {
        $count = 0;
        foreach ($fileIds as $fid) {
            $res = $this->copy($uid, $fid, $targetFolderId);
            if ($res['code'] == 0) $count++;
        }
        return ['code' => 0, 'msg' => "成功复制 {$count} 个文件"];
    }

     
    public function getUniqueName($uid, $folderId, $name, $excludeId = 0) {
        $baseName = pathinfo($name, PATHINFO_FILENAME);
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $extStr = $ext ? '.'.$ext : '';
        
        $newName = $name;
        $i = 1;
        
        while (true) {
            $sql = "SELECT id FROM pre_file WHERE uid=:uid AND folder_id=:fid AND name=:name";
            $params = [':uid' => $uid, ':fid' => $folderId, ':name' => $newName];
            
            if ($excludeId) {
                $sql .= " AND id!=:id";
                $params[':id'] = $excludeId;
            }
            
            if (!$this->db->getRow($sql, $params)) {
                break;
            }
            
            $newName = $baseName . "($i)" . $extStr;
            $i++;
            if ($i > 100) break;  
        }
        return $newName;
    }

     
    public function getUniqueFolderName($uid, $parentId, $name) {
        $newName = $name;
        $i = 1;
        
        while (true) {
            if (!$this->db->getRow("SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:pid AND name=:name", 
                [':uid' => $uid, ':pid' => $parentId, ':name' => $newName])) {
                break;
            }
            $newName = $name . "($i)";
            $i++;
            if ($i > 100) break;
        }
        return $newName;
    }

    private function log($uid, $action, $details) {
        $ip = function_exists('real_ip') ? real_ip() : $_SERVER['REMOTE_ADDR'];
        $this->db->insert('log', [
            'uid' => $uid,
            'action' => $action,
            'details' => $details,
            'ip' => $ip,
            'created_at' => date('Y-m-d H:i:s')
        ]);
    }
}
?>
