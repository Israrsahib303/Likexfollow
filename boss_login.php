<?php
require_once __DIR__.'/includes/helpers.php';
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$access=__DIR__.'/includes/access.php';
if (!is_file($access)) exit('Complete the panel upgrade before signing in.');
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $ip=$_SERVER['REMOTE_ADDR']??'';
    $email=trim($_POST['email']??'');
    $attempts=lfQuery($db,'SELECT COUNT(*) FROM login_attempts WHERE ip_address=? AND attempt_time>NOW()-INTERVAL 15 MINUTE',[$ip])->fetchColumn();
    if ($attempts>=8) $error='Too many attempts. Try again in 15 minutes.';
    elseif (!verifyCsrfToken($_POST['csrf_token']??'')) $error='Session expired. Please retry.';
    else {
        $u=lfQuery($db,"SELECT id,email,password_hash FROM users WHERE email=? AND ((role='staff' AND is_admin=1) OR role='admin') AND status='active'",[$email])->fetch();
        if ($u && password_verify($_POST['password']??'',$u['password_hash']) && password_verify($_POST['access_code']??'',require $access)) {
            session_regenerate_id(true);
            $_SESSION=['user_id'=>$u['id'],'is_admin'=>1,'email'=>$u['email'],'ghost_access'=>true,
                'admin_lock_ip'=>$ip,'admin_lock_ua'=>md5($_SERVER['HTTP_USER_AGENT']??'')];
            lfQuery($db,'DELETE FROM login_attempts WHERE ip_address=?',[$ip]);
            logActivity('login','Administrator signed in');
            if (($GLOBALS['settings']['security_login_alert']??0)==1) {
                try {sendEmail($u['email'],'Administrator','Panel sign-in','An administrator signed in at '.date('c').'.');}
                catch (Throwable $e) {error_log('Could not deliver admin alert.');}
            }
            redirect('panel/index.php');
        }
        lfQuery($db,'INSERT INTO login_attempts(ip_address) VALUES (?)',[$ip]);
        $error='Sign-in failed. Check your details.';
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Administrator sign-in</title><link rel="stylesheet" href="assets/css/lf.css"><?php  if(defined('SITE_URL')) lfDesignHead('auth'); ?></head>
<body class="lf-access"><main class="lf-card">
<small><a href="./" class="il-auth-brand"><?=lfLogo()?></a></small><h1>Administrator sign-in</h1>
<?php if ($error): ?><p role="alert"><?=sanitize($error)?></p><?php endif; ?>
<form method="post"><input name="csrf_token" type="hidden" value="<?= generateCsrfToken() ?>">
<label>Email address<input type="email" name="email" autocomplete="username" required></label>
<label>Password<input type="password" name="password" autocomplete="current-password" required></label>
<label>Admin access code<input type="password" name="access_code" autocomplete="off" required></label>
<button>Open admin panel</button></form><a href="login.php">Customer sign-in</a>
</main></body></html>
