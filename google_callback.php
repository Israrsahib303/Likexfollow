<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/google_config.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
try {
    if (!GOOGLE_ENABLED || isLoggedIn()) throw new DomainException('Sign-in unavailable.');
    $profile=lfGoogleProfile($_GET,GOOGLE_CLIENT_ID,lfReveal($GLOBALS['settings']['google_client_secret'],'google:'.GOOGLE_CLIENT_ID),GOOGLE_REDIRECT_URL);
    $user=lfGoogleCustomer($db,$profile);
    unset($_SESSION['lf_code'],$_SESSION['lf_google_link']);
    if (!$user['google_id']) {
        $_SESSION['lf_google_link']=['id'=>(int)$user['id'],'email'=>$profile['email'],'sub'=>$profile['sub'],'expires'=>time()+600];
        redirect('login.php?error=google_link');
    }
    if ($user['two_step_auth']) {
        session_regenerate_id(true);
        try {lfSendCode($db,(int)$user['id'],'login');}
        catch (DomainException $e) {redirect('login.php?error=otp_mail');}
        redirect('verify_login.php');
    }
    lfEnterCustomer($db,$user);
    redirect('user/index.php');
} catch (Throwable $e) {
    redirect('login.php?error=google_failed');
}
