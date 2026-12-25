<?php
function get_curl($url, $post=0, $referer=0, $cookie=0, $header=0, $ua=0, $nobaody=0) {
	return \RainbowDrive\Support\Http::getCurl($url, $post, $referer, $cookie, $header, $ua, $nobaody);
}
function real_ip($type=null) {
	return \RainbowDrive\Support\Http::realIp($type);
}
function get_ip_city($ip) {
	return \RainbowDrive\Support\Http::getIpCity($ip);
}
function daddslashes($string) {
	return \RainbowDrive\Support\Http::daddslashes($string);
}

function authcode($string, $operation = 'DECODE', $key = '', $expiry = 0) {
	return \RainbowDrive\Support\Security::authcode($string, $operation, $key, $expiry);
}

function random($length, $numeric = 0) {
	return \RainbowDrive\Support\Security::random($length, $numeric);
}
function showmsg($content = '未知的异常',$type = 4,$back = false) {
	return \RainbowDrive\Support\Http::showmsg($content, $type, $back);
}
function sysmsg($msg = '未知的异常',$title = '站点提示信息') {
	return \RainbowDrive\Support\Http::sysmsg($msg, $title);
}

function is_https() {
	return \RainbowDrive\Support\Http::isHttps();
}

function checkRefererHost() {
	return \RainbowDrive\Support\Http::checkRefererHost();
}

function csrf_token() {
	return \RainbowDrive\Support\Security::csrfToken();
}

function csrf_verify($token = null) {
	return \RainbowDrive\Support\Security::csrfVerify($token);
}

function asset_url($path, $prefix = null) {
	return \RainbowDrive\Support\Asset::assetUrl($path, $prefix);
}

function checkIfActive($string) {
	return \RainbowDrive\Support\Http::checkIfActive($string);
}

function getAllSetting() {
	return \RainbowDrive\Core\Settings::getAllSetting();
}
function saveSetting($k, $v) {
	return \RainbowDrive\Core\Settings::saveSetting($k, $v);
}

function human_verify_provider() {
	return \RainbowDrive\Support\Security::humanVerifyProvider();
}

function human_verify_enabled() {
	return \RainbowDrive\Support\Security::humanVerifyEnabled();
}

function human_verify_is_configured($provider) {
	return \RainbowDrive\Support\Security::humanVerifyIsConfigured($provider);
}

function human_verify_client_config() {
	return \RainbowDrive\Support\Security::humanVerifyClientConfig();
}

function human_verify_verify($payload, $action = '') {
	return \RainbowDrive\Support\Security::humanVerifyVerify($payload, $action);
}

function human_verify_read_payload(array $source) {
	return \RainbowDrive\Support\Security::humanVerifyReadPayload($source);
}

function turnstile_enabled() {
	return \RainbowDrive\Support\Security::turnstileEnabled();
}

function turnstile_sitekey() {
	return \RainbowDrive\Support\Security::turnstileSitekey();
}

function turnstile_verify_token($token, $action = '') {
	return \RainbowDrive\Support\Security::turnstileVerifyToken($token, $action);
}

function size_format($size) {
	return \RainbowDrive\File\FileFormatter::sizeFormat($size);
}

function minetype($type) {
	return \RainbowDrive\File\FileFormatter::minetype($type);
}

function file_type_tone($type) {
	return \RainbowDrive\File\FileFormatter::fileTypeTone($type);
}

function file_type_meta($type) {
	return \RainbowDrive\File\FileFormatter::fileTypeMeta($type);
}

function file_tone_icon_html($type, $class = 'ol-row-icon') {
	return \RainbowDrive\File\FileFormatter::fileToneIconHtml($type, $class);
}

function type_to_icon($type) {
	return \RainbowDrive\File\FileFormatter::typeToIcon($type);
}

function is_view($type) {
	return \RainbowDrive\File\FileFormatter::isView($type);
}

function get_view_type($type) {
	return \RainbowDrive\File\FileFormatter::getViewType($type);
}

function checkImage($hash, $ext) {
	return \RainbowDrive\File\FileDelivery::checkImage($hash, $ext);
}
function checkImage_aliyun($fileurl) {
	return \RainbowDrive\File\FileDelivery::checkImageAliyun($fileurl);
}
function checkImage_qcloud($fileurl) {
	return \RainbowDrive\File\FileDelivery::checkImageQcloud($fileurl);
}
function writeLog($text) {
	return \RainbowDrive\File\FileDelivery::writeLog($text);
}

function get_file_ext($name) {
	return \RainbowDrive\File\FileDelivery::getFileExt($name);
}

function file_part_merge($hash, $chunks) {
	return \RainbowDrive\File\FileDelivery::filePartMerge($hash, $chunks);
}

function get_file_range($size) {
	return \RainbowDrive\File\FileDelivery::getFileRange($size);
}

function file_output($hash, $type, $size, $name, $is_view = false, $is_admin = false) {
	return \RainbowDrive\File\FileDelivery::fileOutput($hash, $type, $size, $name, $is_view, $is_admin);
}

function get_guest_file_ids() {
	return \RainbowDrive\File\GuestSession::getGuestFileIds();
}

function set_guest_file_ids($ids) {
	return \RainbowDrive\File\GuestSession::setGuestFileIds($ids);
}

function add_guest_file_id($id) {
	return \RainbowDrive\File\GuestSession::addGuestFileId($id);
}

function get_guest_token() {
	return \RainbowDrive\File\GuestSession::getGuestToken();
}

function get_user_traffic_limit_bytes($user) {
	return \RainbowDrive\User\QuotaService::getUserTrafficLimitBytes($user);
}

function get_user_storage_limit_bytes($user) {
	return \RainbowDrive\User\QuotaService::getUserStorageLimitBytes($user);
}

function check_user_quota(&$user, $is_accessing_existing = false, $check_type = 'all', $required_bytes = 0) {
	return \RainbowDrive\User\QuotaService::checkUserQuota($user, $is_accessing_existing, $check_type, $required_bytes);
}

function log_traffic_usage($file_id, $file_hash, $file_name, $file_size, $file_type, $owner_uid, $visitor_uid, $visitor_ip, $access_type, $traffic_size, $range_start = null, $range_end = null) {
	return \RainbowDrive\User\QuotaService::logTrafficUsage($file_id, $file_hash, $file_name, $file_size, $file_type, $owner_uid, $visitor_uid, $visitor_ip, $access_type, $traffic_size, $range_start, $range_end);
}

function get_period_start($quota_type) {
	return \RainbowDrive\User\QuotaService::getPeriodStart($quota_type);
}

function get_guest_traffic_used($ip, $quota_type = 'daily') {
	return \RainbowDrive\User\QuotaService::getGuestTrafficUsed($ip, $quota_type);
}

function get_traffic_quota($uid, $ip = null) {
	return \RainbowDrive\User\QuotaService::getTrafficQuota($uid, $ip);
}

function send_user_alert_notification($uid, $alert_type, $period_key, $title, $message_text, $email_html, $detail = '') {
	return \RainbowDrive\User\QuotaService::sendUserAlertNotification($uid, $alert_type, $period_key, $title, $message_text, $email_html, $detail);
}

function check_and_send_quota_alert($uid, $resource_type = 'traffic') {
	return \RainbowDrive\User\QuotaService::checkAndSendQuotaAlert($uid, $resource_type);
}

function notify_traffic_anomaly_alert($uid, array $anomaly, $role = 'visitor', $file_name = '', $ban_end = null) {
	return \RainbowDrive\User\QuotaService::notifyTrafficAnomalyAlert($uid, $anomaly, $role, $file_name, $ban_end);
}

function consume_user_traffic($uid, $traffic_size) {
	return \RainbowDrive\User\QuotaService::consumeUserTraffic($uid, $traffic_size);
}

function refund_user_traffic($uid, $traffic_size) {
	return \RainbowDrive\User\QuotaService::refundUserTraffic($uid, $traffic_size);
}

function update_traffic_usage($uid, $ip, $traffic_size) {
	return \RainbowDrive\User\QuotaService::updateTrafficUsage($uid, $ip, $traffic_size);
}

function check_ip_banned($ip) {
	return \RainbowDrive\User\QuotaService::checkIpBanned($ip);
}

function ban_ip($ip, $ban_type = 'auto', $reason = '', $ban_duration = 0, $operator_uid = 0, $extra_data = []) {
	return \RainbowDrive\User\QuotaService::banIp($ip, $ban_type, $reason, $ban_duration, $operator_uid, $extra_data);
}

function check_guest_quota_with_ban($ip) {
	return \RainbowDrive\User\QuotaService::checkGuestQuotaWithBan($ip);
}

function detect_traffic_anomaly($uid = null, $ip = null, $custom_window = null, $custom_count = null, $custom_avg = null, $owner_uid = null) {
	return \RainbowDrive\User\QuotaService::detectTrafficAnomaly($uid, $ip, $custom_window, $custom_count, $custom_avg, $owner_uid);
}

function get_traffic_statistics($start_date = null, $end_date = null, $owner_uid = null, $visitor_uid = null) {
	return \RainbowDrive\User\QuotaService::getTrafficStatistics($start_date, $end_date, $owner_uid, $visitor_uid);
}

function generate_card_code() {
	return \RainbowDrive\Billing\CardService::generateCardCode();
}

function create_card($card_type, $storage_quota_mb, $traffic_quota_mb, $expire_days = null, $remark = null, $admin_uid = 0) {
	return \RainbowDrive\Billing\CardService::createCard($card_type, $storage_quota_mb, $traffic_quota_mb, $expire_days, $remark, $admin_uid);
}

function validate_card($card_code, $uid = 0) {
	return \RainbowDrive\Billing\CardService::validateCard($card_code, $uid);
}

function redeem_card($card_code, $uid) {
	return \RainbowDrive\Billing\CardService::redeemCard($card_code, $uid);
}

function get_user_resource_info($uid) {
	return \RainbowDrive\User\QuotaService::getUserResourceInfo($uid);
}
function disable_card($card_id, $admin_uid = 0) {
	return \RainbowDrive\Billing\CardService::disableCard($card_id, $admin_uid);
}

function delete_card($card_id) {
	return \RainbowDrive\Billing\CardService::deleteCard($card_id);
}

function reset_traffic_quota_if_needed($uid) {
	return \RainbowDrive\User\QuotaService::resetTrafficQuotaIfNeeded($uid);
}

function get_traffic_reset_status($uid) {
	return \RainbowDrive\User\QuotaService::getTrafficResetStatus($uid);
}
