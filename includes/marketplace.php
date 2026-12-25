<?php



if (!defined('IN_CRONLITE')) exit();

function marketplace_install_schema() {
    global $DB;
    $queries = [
        "CREATE TABLE IF NOT EXISTS pre_shop_product (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(120) NOT NULL,
            description text NULL,
            product_type varchar(20) NOT NULL DEFAULT 'storage',
            storage_quota bigint(20) unsigned NOT NULL DEFAULT 0,
            traffic_quota bigint(20) unsigned NOT NULL DEFAULT 0,
            price decimal(10,2) NOT NULL DEFAULT 0.00,
            sort int(11) NOT NULL DEFAULT 0,
            status tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id), KEY status_sort (status, sort)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='配额商城商品'",
        "CREATE TABLE IF NOT EXISTS pre_shop_order (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_no varchar(40) NOT NULL,
            uid int(11) unsigned NOT NULL,
            product_id bigint(20) unsigned NOT NULL,
            product_title varchar(120) NOT NULL,
            product_type varchar(20) NOT NULL,
            storage_quota bigint(20) unsigned NOT NULL DEFAULT 0,
            traffic_quota bigint(20) unsigned NOT NULL DEFAULT 0,
            amount decimal(10,2) NOT NULL DEFAULT 0.00,
            payment_type varchar(20) NOT NULL,
            payment_method varchar(20) DEFAULT NULL,
            status varchar(30) NOT NULL DEFAULT 'pending_payment',
            epay_trade_no varchar(100) DEFAULT NULL,
            reject_reason varchar(500) DEFAULT NULL,
            reviewed_by varchar(100) DEFAULT NULL,
            reviewed_at datetime DEFAULT NULL,
            delay_email_sent_at datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            paid_at datetime DEFAULT NULL,
            PRIMARY KEY (id), UNIQUE KEY order_no (order_no), KEY uid_created (uid, created_at), KEY status_created (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='配额商城订单'",
        "CREATE TABLE IF NOT EXISTS pre_user_message (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            recipient_uid int(11) unsigned NOT NULL DEFAULT 0,
            recipient_role varchar(20) NOT NULL DEFAULT 'user',
            sender_uid int(11) unsigned NOT NULL DEFAULT 0,
            sender_role varchar(20) NOT NULL DEFAULT 'system',
            title varchar(180) NOT NULL,
            content text NOT NULL,
            reply_to bigint(20) unsigned DEFAULT NULL,
            is_read tinyint(1) NOT NULL DEFAULT 0,
            is_deleted tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY (id), KEY recipient_box (recipient_role, recipient_uid, is_deleted, created_at), KEY reply_to (reply_to)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户站内信'"
    ];
    foreach ($queries as $sql) { $DB->exec($sql); }
}

function marketplace_base_url() {
    $https = is_https() ? 'https' : 'http';
    $path = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
    if (preg_match('#/(user|admin|pay)$#', rtrim($path, '/'))) $path = str_replace('\\', '/', dirname($path));
    $path = rtrim($path, '/');
    if ($path === '.') $path = '';
    return $https . '://' . $_SERVER['HTTP_HOST'] . ($path ? $path : '') . '/';
}
function marketplace_setting($key, $default = '') {
    global $conf;
    $name = 'shop_' . $key;
    return isset($conf[$name]) ? $conf[$name] : $default;
}
function marketplace_save_setting($key, $value) {
    global $conf;
    $conf['shop_' . $key] = $value;
    return saveSetting('shop_' . $key, $value);
}
function marketplace_payment_labels() {
    return ['alipay' => '支付宝', 'wxpay' => '微信支付', 'qqpay' => 'QQ支付'];
}
function marketplace_order_status_label($status) {
    $labels = ['pending_payment'=>'等待支付','pending_review'=>'待人工审核','paid'=>'已完成','rejected'=>'审核不通过','cancelled'=>'已取消'];
    return isset($labels[$status]) ? $labels[$status] : $status;
}
function marketplace_quota_text($bytes) { return intval($bytes) > 0 ? size_format(intval($bytes)) : ''; }
function marketplace_add_message($recipientUid, $recipientRole, $title, $content, $senderRole = 'system', $senderUid = 0, $replyTo = null) {
    return \RainbowDrive\Message\MessageService::addMessage($recipientUid, $recipientRole, $title, $content, $senderRole, $senderUid, $replyTo);
}
function marketplace_add_message_id($recipientUid, $recipientRole, $title, $content, $senderRole = 'system', $senderUid = 0, $replyTo = null) {
    return \RainbowDrive\Message\MessageService::addMessageId($recipientUid, $recipientRole, $title, $content, $senderRole, $senderUid, $replyTo);
}
function marketplace_message_rate_limit() {
    return \RainbowDrive\Message\MessageService::messageRateLimit();
}
function marketplace_user_recent_message_count($uid) {
    return \RainbowDrive\Message\MessageService::userRecentMessageCount($uid);
}
function marketplace_check_user_message_rate($uid, $verifyPayload = '') {
    return \RainbowDrive\Message\MessageService::checkUserMessageRate($uid, $verifyPayload);
}
function marketplace_admin_avatar_info() {
    return \RainbowDrive\Message\MessageService::adminAvatarInfo();
}
function marketplace_admin_avatar_url() {
    return \RainbowDrive\Message\MessageService::adminAvatarUrl();
}
function marketplace_clean_message_title($title) {
    return \RainbowDrive\Message\MessageService::cleanMessageTitle($title);
}
function marketplace_message_belongs_to_user(array $message, int $uid): bool {
    return \RainbowDrive\Message\MessageService::messageBelongsToUser($message, $uid);
}
function marketplace_find_message_root($DB, $message) {
    return \RainbowDrive\Message\MessageService::findMessageRoot($DB, $message);
}
function marketplace_resolve_message_root($DB, int $messageId): ?array {
    return \RainbowDrive\Message\MessageService::resolveMessageRoot($DB, $messageId);
}
function marketplace_collect_message_thread($DB, $rootId, $uid, $includeDeleted = false) {
    return \RainbowDrive\Message\MessageService::collectMessageThread($DB, $rootId, $uid, $includeDeleted);
}
function marketplace_message_preview(string $content): string {
    return \RainbowDrive\Message\MessageService::messagePreview($content);
}
function marketplace_format_message_date(string $datetime): string {
    return \RainbowDrive\Message\MessageService::formatMessageDate($datetime);
}
function marketplace_format_message_time(string $datetime): string {
    return \RainbowDrive\Message\MessageService::formatMessageTime($datetime);
}
function marketplace_get_thread_for_user($DB, int $messageId, int $uid, bool $includeDeleted = false): array {
    return \RainbowDrive\Message\MessageService::getThreadForUser($DB, $messageId, $uid, $includeDeleted);
}
function marketplace_delete_thread_for_user($DB, int $messageId, int $uid): array {
    return \RainbowDrive\Message\MessageService::deleteThreadForUser($DB, $messageId, $uid);
}
function marketplace_user_conversations($DB, int $uid): array {
    return \RainbowDrive\Message\MessageService::userConversations($DB, $uid);
}
function marketplace_admin_display_name(array $row): string {
    return \RainbowDrive\Message\MessageService::adminDisplayName($row);
}
function marketplace_admin_conversations($DB): array {
    return \RainbowDrive\Message\MessageService::adminConversations($DB);
}
function marketplace_find_admin_conversation(array $conversations, int $lookupId): ?array {
    return \RainbowDrive\Message\MessageService::findAdminConversation($conversations, $lookupId);
}
function marketplace_admin_thread($DB, int $messageId): array {
    return \RainbowDrive\Message\MessageService::adminThread($DB, $messageId);
}
function marketplace_delete_admin_thread($DB, int $messageId): array {
    return \RainbowDrive\Message\MessageService::deleteAdminThread($DB, $messageId);
}
function marketplace_normalize_message_threads() {
    return \RainbowDrive\Message\MessageService::normalizeMessageThreads();
}
function marketplace_send_email($to, $subject, $html) {
    if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    try { $sender = new \lib\EmailSender(); return $sender->send($to, $subject, $html, strip_tags($html)); } catch (Exception $e) { return false; }
}
function marketplace_order_email($order, $kind, $reason = '') {
    return \RainbowDrive\Billing\OrderService::orderEmail($order, $kind, $reason);
}
function marketplace_create_order($uid, $product, $paymentType, $paymentMethod) {
    return \RainbowDrive\Billing\OrderService::createOrder($uid, $product, $paymentType, $paymentMethod);
}
function marketplace_wallet_pay_product($uid, $product) {
    return \RainbowDrive\Billing\OrderService::walletPayProduct($uid, $product);
}
function marketplace_apply_order($orderId, $reviewer = '管理员') {
    return \RainbowDrive\Billing\OrderService::applyOrder($orderId, $reviewer);
}
function marketplace_reject_order($orderId, $reason, $reviewer = '管理员') {
    return \RainbowDrive\Billing\OrderService::rejectOrder($orderId, $reason, $reviewer);
}
function marketplace_epay_sign($params, $key) {
    return \RainbowDrive\Billing\OrderService::epaySign($params, $key);
}
function marketplace_epay_url($order) {
    return \RainbowDrive\Billing\OrderService::epayUrl($order);
}
function marketplace_unread_messages($uid) {
    return \RainbowDrive\Message\MessageService::unreadMessages($uid);
}
?>