<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/iron_core.php';
requireAdmin();
activateIronCore();
$lfAccount=lfQuery($db,"SELECT role,is_admin,permissions FROM users WHERE id=? AND status='active'",[$_SESSION['user_id']])->fetch();
$lfPermissions=json_decode($lfAccount['permissions']??'[]',true);
$lfRequired=[
    'api_smm_order_check.php'=>'edit_orders',
    'refill_admin_action.php'=>'edit_orders',
    'providers.php'=>'manage_providers',
    'receipt.php'=>'add_balance',
    'payments.php'=>'add_balance',
    'digital_orders.php'=>'edit_orders'
][basename($_SERVER['SCRIPT_FILENAME']??'')]??null;
if (!$lfAccount || (!$lfAccount['is_admin'] && $lfAccount['role']!=='admin') ||
    ($lfAccount['role']!=='admin' && (!$lfRequired || !is_array($lfPermissions) || !in_array($lfRequired,$lfPermissions,true)))) {
    http_response_code(403);
    exit('Administrator access required.');
}

function lfOwnerConfirm(PDO $db): void {
    $ip=$_SERVER['REMOTE_ADDR']??'';
    if (lfQuery($db,"SELECT COUNT(*) FROM login_attempts WHERE ip_address=? AND attempt_time>NOW()-INTERVAL 15 MINUTE",[$ip])->fetchColumn()>=8)
        throw new DomainException('Too many attempts. Wait 15 minutes.');
    $hash=lfQuery($db,"SELECT password_hash FROM users WHERE id=? AND role='admin' AND status='active'",[$_SESSION['user_id']])->fetchColumn();
    if (!$hash || !is_string($_POST['owner_password']??null) || !is_string($_POST['access_code']??null)
        || !password_verify($_POST['owner_password'],$hash) || !password_verify($_POST['access_code'],require __DIR__.'/../includes/access.php')) {
        lfQuery($db,'INSERT INTO login_attempts(ip_address) VALUES (?)',[$ip]);
        logActivity('confirmation','Owner confirmation failed');
        throw new DomainException('Check your admin password and access code.');
    }
}
function lfOwnerFields(): void {
    echo '<label>Admin password<input type="password" name="owner_password" autocomplete="current-password" required></label>';
    echo '<label>Admin access code<input type="password" name="access_code" autocomplete="off" required></label>';
}
