<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Admin\Input\AdminAnnouncementInput;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\User\AnnouncementRecord;

final class AnnouncementAdminService
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function list(): array
    {
        $rows = $this->db->getAll('SELECT * FROM pre_user_announcement ORDER BY sort DESC, id DESC');
        $records = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $records[] = AnnouncementRecord::fromRow($row);
        }
        return $records;
    }

    public function find(int $id): ?AnnouncementRecord
    {
        $row = $this->db->getRow('SELECT * FROM pre_user_announcement WHERE id=:id', [':id' => $id]);
        return is_array($row) ? AnnouncementRecord::fromRow($row) : null;
    }

    public function save(string $do, AdminAnnouncementInput $input): array
    {
        $id = $input->id;
        $title = trim($input->title);
        $content = $input->content;
        $type = $input->type;
        $status = $input->status;
        $sort = $input->sort;
        $startTime = $input->startTime;
        $endTime = $input->endTime;
        if ($title === '') {
            return ['ok' => false, 'msg' => '公告标题不能为空！'];
        }
        $data = [
            ':title' => $title,
            ':content' => $content,
            ':type' => $type,
            ':status' => $status,
            ':sort' => $sort,
            ':start_time' => $startTime,
            ':end_time' => $endTime,
        ];
        if ($do === 'add') {
            $result = $this->db->exec(
                'INSERT INTO pre_user_announcement (title, content, type, status, sort, start_time, end_time, create_time, update_time) VALUES (:title, :content, :type, :status, :sort, :start_time, :end_time, NOW(), NOW())',
                $data
            );
            if ($result) {
                return ['ok' => true, 'msg' => '添加公告成功！'];
            }
            return ['ok' => false, 'msg' => '添加失败，请稍后重试！'];
        }
        $data[':id'] = $id;
        $result = $this->db->exec(
            'UPDATE pre_user_announcement SET title=:title, content=:content, type=:type, status=:status, sort=:sort, start_time=:start_time, end_time=:end_time, update_time=NOW() WHERE id=:id',
            $data
        );
        if ($result !== false) {
            return ['ok' => true, 'msg' => '修改公告成功！'];
        }
        return ['ok' => false, 'msg' => '修改失败，请稍后重试！'];
    }

    public function delete(int $id): bool
    {
        return (bool) $this->db->exec('DELETE FROM pre_user_announcement WHERE id=:id', [':id' => $id]);
    }

    public function toggle(int $id, int $status): bool
    {
        return $this->db->exec(
            'UPDATE pre_user_announcement SET status=:status, update_time=NOW() WHERE id=:id',
            [':status' => $status, ':id' => $id]
        ) !== false;
    }
}
