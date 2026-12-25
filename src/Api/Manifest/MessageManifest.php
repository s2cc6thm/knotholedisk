<?php

declare(strict_types=1);

namespace RainbowDrive\Api\Manifest;

final class MessageManifest
{
    public static function actions(): array
    {
        return [
            'message_list' => [
                'module' => 'messages', 'public' => false, 'method' => 'GET',
                'title' => '获取消息会话列表',
                'desc' => '获取当前用户与管理员、系统的消息会话列表。',
                'params' => [],
                'returns' => [
                    ['unread_total', 'int', '未读消息总数'],
                    ['list', 'array', '会话列表，每项含 id、title、preview、date、full_time、latest_id、unread、avatar_url、avatar_char'],
                ],
            ],
            'message_thread' => [
                'module' => 'messages', 'public' => false, 'method' => 'GET',
                'title' => '获取会话消息',
                'desc' => '读取指定会话的全部消息，并将当前用户收到的未读消息标记为已读。',
                'params' => [
                    ['conversation_id', 'int', '是', '会话 ID（根消息 ID 或会话内任意消息 ID）'],
                ],
                'returns' => [
                    ['conversation_id', 'int', '会话根 ID'],
                    ['title', 'string', '会话标题'],
                    ['messages', 'array<Message>', '消息列表'],
                ],
            ],
            'message_mark_read' => [
                'module' => 'messages', 'public' => false, 'method' => 'POST',
                'title' => '标记会话已读',
                'desc' => '将指定会话中发给当前用户的未读消息标记为已读。',
                'params' => [
                    ['conversation_id', 'int', '是', '会话 ID'],
                ],
                'returns' => [
                    ['conversation_id', 'int', '会话根 ID'],
                    ['marked', 'int', '本次标记已读的消息数'],
                ],
            ],
            'message_send' => [
                'module' => 'messages', 'public' => false, 'method' => 'POST',
                'title' => '发送新消息给管理员',
                'desc' => '创建新会话并向管理员发送消息，每分钟发送数量受后台频率限制；超出限制后需提供当前人机验证平台返回的验证载荷。',
                'params' => [
                    ['subject', 'string', '是', '主题，最长 100 字符'],
                    ['content', 'string', '是', '正文，最长 2000 字符'],
                    ['verify_payload', 'string', '否', '超出频率限制时需提供人机验证载荷 JSON'],
                    ['turnstile_token', 'string', '否', '兼容旧版 Turnstile 验证令牌'],
                ],
                'returns' => [
                    ['conversation_id', 'int', '会话根 ID'],
                    ['message_id', 'int', '消息 ID'],
                ],
            ],
            'message_reply' => [
                'module' => 'messages', 'public' => false, 'method' => 'POST',
                'title' => '回复管理员消息',
                'desc' => '在当前用户参与的会话中回复管理员，发送数量受后台频率限制；超出限制后需提供当前人机验证平台返回的验证载荷。',
                'params' => [
                    ['conversation_id', 'int', '是', '会话 ID'],
                    ['content', 'string', '是', '回复正文，最长 2000 字符'],
                    ['verify_payload', 'string', '否', '超出频率限制时需提供人机验证载荷 JSON'],
                    ['turnstile_token', 'string', '否', '兼容旧版 Turnstile 验证令牌'],
                ],
                'returns' => [
                    ['conversation_id', 'int', '会话根 ID'],
                    ['message_id', 'int', '新消息 ID'],
                ],
            ],
            'message_delete' => [
                'module' => 'messages', 'public' => false, 'method' => 'POST',
                'title' => '删除消息会话',
                'desc' => '删除当前用户参与的消息会话（用户侧隐藏）。',
                'params' => [
                    ['conversation_id', 'int', '是', '会话 ID'],
                ],
                'returns' => [
                    ['conversation_id', 'int', '会话根 ID'],
                    ['deleted', 'bool', '是否已删除'],
                ],
            ],
            'message_unread' => [
                'module' => 'messages', 'public' => false, 'method' => 'GET',
                'title' => '获取未读消息数',
                'desc' => '获取当前用户未读消息数量。',
                'params' => [],
                'returns' => [
                    ['unread', 'int', '未读消息数'],
                ],
            ],
            'announcement_list' => [
                'module' => 'messages', 'public' => false, 'method' => 'GET',
                'title' => '获取公告列表',
                'desc' => '获取当前生效的用户中心公告，按排序权重降序。',
                'params' => [],
                'returns' => [
                    ['list', 'array', '公告列表：id、title、content、type、type_label、sort、start_time、end_time、create_time、update_time'],
                ],
            ],
        ];
    }
}
