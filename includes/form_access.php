<?php
require_once __DIR__.'/helpers.php';
require_once __DIR__.'/iron_core.php';
function lfFormKey(): string {
    return $_SESSION['lf_form_key']??=bin2hex(random_bytes(32));
}
function lfFormField(): string {
    return '<input type="hidden" name="lf_form_key" value="'.lfFormKey().'">';
}
function lfFormAccess(string $capability): void {
    if ($capability==='customer') {
        requireLogin();
        $active=lfQuery($GLOBALS['db'],"SELECT id FROM users WHERE id=? AND status='active' AND is_admin=0 AND role<>'admin'",[$_SESSION['user_id']])->fetchColumn();
        if (!$active) { http_response_code(403);exit('An active account is required.'); }
    } else {
        requireAdmin();
        activateIronCore();
        $owner=lfQuery($GLOBALS['db'],"SELECT role FROM users WHERE id=? AND status='active'",[$_SESSION['user_id']])->fetchColumn()==='admin';
        if (!$owner && ($capability==='owner' || !hasPermission($capability))) {
            http_response_code(403);exit('This page requires additional permissions.');
        }
    }
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $token=$_POST['lf_form_key']??null;
        if (!is_string($token) || !hash_equals(lfFormKey(),$token)) {
            http_response_code(419);exit('Your form expired. Reload this page and try again.');
        }
    } elseif (!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) {
        http_response_code(405);exit;
    }
}
