<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Database\ConnectionInterface;

final class ShopAdminService
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function products(): array
    {
        $rows = $this->db->getAll('SELECT * FROM pre_shop_product ORDER BY sort DESC,id DESC');
        return is_array($rows) ? $rows : [];
    }

    public function findProduct(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = $this->db->getRow('SELECT * FROM pre_shop_product WHERE id=:id LIMIT 1', [':id' => $id]);
        return is_array($row) ? $row : null;
    }

    public function handlePost(array $post): array
    {
        $action = (string) ($post['action'] ?? '');
        if ($action === 'save_product') {
            $id = intval($post['id'] ?? 0);
            $type = (string) ($post['product_type'] ?? 'storage');
            $storage = max(0, floatval($post['storage_mb'] ?? 0));
            $traffic = max(0, floatval($post['traffic_mb'] ?? 0));
            $price = floatval($post['price'] ?? 0);
            $title = trim((string) ($post['title'] ?? ''));
            if (!in_array($type, ['storage', 'traffic', 'both'], true)
                || $title === ''
                || $price < 0
                || ($type === 'storage' && $storage <= 0)
                || ($type === 'traffic' && $traffic <= 0)
                || ($type === 'both' && ($storage <= 0 || $traffic <= 0))) {
                return ['ok' => false, 'msg' => '请完整填写商品信息和对应配额'];
            }
            $data = [
                ':title' => $title,
                ':description' => trim((string) ($post['description'] ?? '')),
                ':type' => $type,
                ':storage' => intval($storage * 1048576),
                ':traffic' => intval($traffic * 1048576),
                ':price' => number_format($price, 2, '.', ''),
                ':sort' => intval($post['sort'] ?? 0),
                ':status' => isset($post['status']) ? 1 : 0,
            ];
            if ($id > 0) {
                $params = $data + [':id' => $id];
                $result = $this->db->exec(
                    'UPDATE pre_shop_product SET title=:title,description=:description,product_type=:type,storage_quota=:storage,traffic_quota=:traffic,price=:price,sort=:sort,status=:status,updated_at=NOW() WHERE id=:id',
                    $params
                );
            } else {
                $result = $this->db->exec(
                    'INSERT INTO pre_shop_product (title,description,product_type,storage_quota,traffic_quota,price,sort,status,created_at,updated_at) VALUES (:title,:description,:type,:storage,:traffic,:price,:sort,:status,NOW(),NOW())',
                    $data
                );
            }
            return $result !== false
                ? ['ok' => true, 'msg' => '套餐已保存。']
                : ['ok' => false, 'msg' => '保存失败，请稍后重试。'];
        }
        if ($action === 'delete_product') {
            $result = $this->db->exec('DELETE FROM pre_shop_product WHERE id=:id', [':id' => intval($post['id'] ?? 0)]);
            return $result !== false
                ? ['ok' => true, 'msg' => '套餐已删除。']
                : ['ok' => false, 'msg' => '删除失败，请稍后重试。'];
        }
        return ['ok' => true, 'msg' => ''];
    }
}
