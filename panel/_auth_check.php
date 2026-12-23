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
    'digital_orders.php'=>'edit_orders'
][basename($_SERVER['SCRIPT_FILENAME']??'')]??null;
if (!$lfAccount || (!$lfAccount['is_admin'] && $lfAccount['role']!=='admin') ||
    ($lfAccount['role']!=='admin' && (!$lfRequired || !is_array($lfPermissions) || !in_array($lfRequired,$lfPermissions,true)))) {
    http_response_code(403);
    exit('Administrator access required.');
}
