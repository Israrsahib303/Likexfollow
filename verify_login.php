<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/customer_auth.php';
header('Cache-Control: private, no-store');
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh this page before continuing.');
        if (isset($_POST['change'])) {
            requireLogin();
            $change=(string)$_POST['change'];
            if (!in_array($change,['enable','disable'],true)) throw new DomainException('Choose a setting in your profile.');
            lfSendCode($db,(int)$_SESSION['user_id'],$change);
            header('Location: verify_login.php',true,303);exit;
        }
        if (isset($_POST['resend']) && isset($_SESSION['lf_code'])) {
            $previous=$_SESSION['lf_code'];
            lfSendCode($db,$previous['uid'],$previous['purpose']);
            header('Location: verify_login.php',true,303);exit;
        }
        $purpose=lfConfirmCode($db,trim((string)($_POST['otp']??'')));
        if ($purpose==='login') redirect('user/index.php');
        $_SESSION['profile_notice']=$purpose==='enable'?'Two-step sign-in enabled.':'Two-step sign-in disabled.';
        redirect('user/profile.php');
    } catch (DomainException $e) { $error=$e->getMessage(); }
}
$pending=$_SESSION['lf_code']??null;
if (!$pending && !$error) redirect(isLoggedIn()?'user/profile.php':'login.php');
$back=isLoggedIn()?'user/profile.php':'login.php';
$labels=['login'=>'Finish signing in','enable'=>'Enable email codes','disable'=>'Disable email codes'];
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Confirm your email · <?=lfE(lfBrand()['site_name'])?></title>
<link rel="stylesheet" href="<?=lfE(lfAsset('assets/css/lf.css'))?>">
<?php lfDesignHead('auth');?></head>
<body class="lf-access"><main class="lf-card">
<a href="./" class="il-auth-brand"><?=lfLogo()?></a>
<h1><?=$labels[$pending['purpose']??'']??'Check your email'?></h1>
<?php if ($error):?><p class="il-note-box" role="alert"><?=lfE($error)?></p><?php endif;?>
<?php if ($pending):?>
<p>Enter the six-digit code sent to your email. It expires in five minutes.</p>
<form method="post">
<input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
<label>Email code<input type="text" autocomplete="one-time-code" name="otp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required autofocus style="letter-spacing:.33em;font-size:22px;text-align:center"></label>
<button type="submit">Confirm code</button>
<button type="submit" style="background:var(--il-glow);color:var(--il-tone)" class="il-light" name="resend" value="1" formnovalidate>Send another code</button>
</form>
<?php endif;?>
<p><a href="<?=$back?>"><?=isLoggedIn()?'Back to profile':'Back to sign in'?></a></p>
</main></body></html>
