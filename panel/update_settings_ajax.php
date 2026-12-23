<?php
require_once __DIR__.'/_auth_check.php';
header('Content-Type: application/json');
$key=$_POST['key']??'';
$value=$_POST['value']??'';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'],$_POST['csrf_token']??'') ||
    !in_array($key,['security_session_lock','security_login_alert'],true) || !in_array($value,['1','0'],true)) {
    http_response_code(422);
    exit('{"ok":false}');
}
lfQuery($db,'INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=?',[$key,$value,$value]);
echo json_encode(['ok'=>true]);
