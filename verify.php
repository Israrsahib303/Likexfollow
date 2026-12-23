<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/customer_auth.php';
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
$token=(string)($_POST['token']??$_GET['token']??'');
$valid=preg_match('/^[a-f0-9]{64}$/D',$token);
$submitted=$_SERVER['REQUEST_METHOD']==='POST';
$confirmed=$submitted && verifyCsrfToken((string)($_POST['csrf_token']??'')) && lfVerifyEmail($db,$token);
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Verify your email · <?=lfE(lfBrand()['site_name'])?></title>
<link rel="stylesheet" href="<?=lfE(lfAsset('assets/css/lf.css'))?>"><?php lfDesignHead('auth');?></head>
<body class="lf-access"><main class="lf-card">
<a href="./" class="il-auth-brand"><?=lfLogo()?></a>
<?php if ($confirmed):?><h1>Email verified</h1><p>Your email address has been confirmed.</p>
<?php elseif ($submitted || !$valid):?><h1>Link unavailable</h1><p>This link is invalid, expired or already used. You can request a new link from your dashboard.</p>
<?php else:?><h1>Verify your email</h1><p>Confirm this address for your account.</p>
<form method="post" action="verify.php"><input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
<input type="hidden" name="token" value="<?=lfE($token)?>"><button type="submit">Verify email</button></form>
<?php endif;?>
<p><a href="<?=isLoggedIn()?'user/index.php':'login.php'?>"><?=isLoggedIn()?'Open dashboard':'Sign in'?></a></p>
</main></body></html>
