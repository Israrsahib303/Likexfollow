<?php
require_once __DIR__.'/wallet.class.php';

function lfMailReady(): bool {
    $s=$GLOBALS['settings']??[];
    return !empty($s['smtp_host']) && !empty($s['smtp_user']) && !empty($s['smtp_pass']);
}
function lfSendVerification(PDO $db,int $uid): bool {
    if (!lfMailReady()) return false;
    $u=lfQuery($db,"SELECT name,email FROM users WHERE status='active' AND is_verified=0 AND id=?",[$uid])->fetch();
    if (!$u) return false;
    $code=bin2hex(random_bytes(32));
    $saved=lfQuery($db,"UPDATE users SET verification_token=?,verification_sent_at=NOW()
        WHERE id=? AND email=? AND is_verified=0 AND status='active'
        AND (verification_sent_at IS NULL OR verification_sent_at<NOW()-INTERVAL 60 SECOND)",
        [hash('sha256',$code),$uid,$u['email']]);
    if (!$saved->rowCount()) return false;
    $link=lfE(lfBase('verify.php?token='.$code));
    $body='<p>Confirm your email for '.lfE(lfBrand()['site_name']).'. This link expires in 24 hours.</p>'.
          '<p><a href="'.$link.'">Verify email</a></p><p>If you did not sign up, ignore this email.</p>';
    return !empty(sendEmail($u['email'],$u['name']??'','Confirm your email',$body)['success']);
}
function lfVerifyEmail(PDO $db,string $code): bool {
    if (!preg_match('/^[0-9a-f]{64}$/D',$code)) return false;
    return lfQuery($db,"UPDATE users SET is_verified=1,verification_token=NULL,verification_sent_at=NULL
        WHERE verification_token=? AND verification_sent_at>=NOW()-INTERVAL 24 HOUR
        AND is_verified=0 AND status='active'",[hash('sha256',$code)])->rowCount()===1;
}
function lfRememberCookie(string $value): void {
    setcookie('remember_me',$value,['expires'=>$value===''?time()-3600:time()+30*86400,
        'path'=>'/','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off',
        'httponly'=>true,'samesite'=>'Lax']);
}
function lfEnterCustomer(PDO $db,array $u,bool $remember=false): void {
    if ($u['status']!=='active' || $u['is_admin'] || $u['role']==='admin') throw new DomainException('Account unavailable.');
    $link=$_SESSION['lf_google_link']??[];
    if (!empty($link['confirmed']) && $link['expires']>=time() && $link['id']===(int)$u['id'] &&
        strcasecmp($link['email'],$u['email'])===0 && ($GLOBALS['settings']['google_login']??'0')==='1') {
        lfQuery($db,"UPDATE users SET google_id=?,is_verified=1,verification_token=NULL,verification_sent_at=NULL
            WHERE id=? AND email=? AND COALESCE(google_id,'')='' AND status='active' AND role<>'admin' AND is_admin=0",
            [$link['sub'],$u['id'],$u['email']]);
    }
    $keep=$remember && !$u['two_step_auth'];
    $token=$keep?bin2hex(random_bytes(32)):'';
    lfQuery($db,"UPDATE users SET remember_token=?,remember_expires_at=IF(?=1,NOW()+INTERVAL 30 DAY,NULL),
        last_login=NOW(),last_ip=? WHERE id=?",[$keep?hash('sha256',$token):null,(int)$keep,$_SERVER['REMOTE_ADDR']??'',$u['id']]);
    lfRememberCookie($token);
    $intent=$_SESSION['lf_intent']??null;
    session_regenerate_id(true);
    $_SESSION=['user_id'=>(int)$u['id'],'email'=>$u['email'],'name'=>$u['name']??'','is_admin'=>0,'role'=>$u['role']];
    if ($intent) $_SESSION['lf_intent']=$intent;
}
function lfResumeCustomer(PDO $db,string $cookie): bool {
    if (!preg_match('/^[0-9a-f]{64}$/D',$cookie)) return false;
    return lfAtomic($db,function() use ($db,$cookie) {
        $u=lfQuery($db,"SELECT * FROM users WHERE remember_token=? AND remember_expires_at>NOW()
            AND status='active' AND is_admin=0 AND role<>'admin' AND two_step_auth=0 FOR UPDATE",[hash('sha256',$cookie)])->fetch();
        if (!$u) return false;
        lfEnterCustomer($db,$u,true);
        return true;
    });
}
function lfSendCode(PDO $db,int $uid,string $purpose): void {
    if (!lfMailReady()) throw new DomainException('Email delivery is not configured. Contact support.');
    $titles=['login'=>'Sign in','enable'=>'Enable two-step sign-in','disable'=>'Disable two-step sign-in'];
    $user=lfQuery($db,"SELECT * FROM users WHERE id=? AND status='active' AND is_admin=0 AND role<>'admin'",[$uid])->fetch();
    if (!isset($titles[$purpose]) || !$user || (bool)$user['two_step_auth']!==($purpose!=='enable'))
        throw new DomainException('Sign-in settings changed. Refresh and try again.');
    $row=lfQuery($db,"UPDATE users SET mail_code_sent_at=NOW() WHERE id=?
        AND (mail_code_sent_at IS NULL OR mail_code_sent_at<=NOW()-INTERVAL 60 SECOND)",[$uid]);
    if (!$row->rowCount()) throw new DomainException('Wait a minute before requesting another code.');
    $code=(string)random_int(100000,999999);
    $title=$titles[$purpose];
    $body='<p>'.lfE(lfBrand()['site_name']).' · '.lfE($title).'</p><p>Your confirmation code is <b>'.$code.'</b>.</p>'.
        '<p>It expires in five minutes. Do not share this code.</p>';
    if (empty(sendEmail($user['email'],$user['name']??'',$title.' · Confirmation code',$body)['success']))
        throw new DomainException('Email could not be sent. Try again in a minute or contact support.');
    $_SESSION['lf_code']=['uid'=>$uid,'email'=>$user['email'],'purpose'=>$purpose,'tries'=>0,'until'=>time()+300,
        'credential'=>hash('sha256',$user['password_hash']),'proof'=>password_hash($code,PASSWORD_DEFAULT)];
}
function lfConfirmCode(PDO $db,string $code): string {
    $pending=$_SESSION['lf_code']??null;
    if (!$pending || $pending['until']<time() || $pending['tries']>=5) {
        unset($_SESSION['lf_code']);
        throw new DomainException('Code expired. Start again.');
    }
    ++$_SESSION['lf_code']['tries'];
    if (!preg_match('/^[0-9]{6}$/D',$code) || !password_verify($code,$pending['proof'])) {
        if ($pending['tries']>=4) unset($_SESSION['lf_code']);
        throw new DomainException('Incorrect code. Check the latest email.');
    }
    unset($_SESSION['lf_code']);
    $purpose=$pending['purpose'];
    return lfAtomic($db,function() use ($db,$pending,$purpose) {
        $u=lfQuery($db,"SELECT * FROM users WHERE id=? AND status='active' AND is_admin=0 AND role<>'admin' FOR UPDATE",[$pending['uid']])->fetch();
        if (!$u || $u['email']!==$pending['email'] || !hash_equals($pending['credential'],hash('sha256',$u['password_hash']))
            || (bool)$u['two_step_auth']!==($purpose!=='enable')) throw new DomainException('Account changed. Start again.');
        if ($purpose!=='login' && (int)($_SESSION['user_id']??0)!==$pending['uid']) throw new DomainException('Sign in again.');
        $enabled=(int)($purpose!=='disable');
        lfQuery($db,"UPDATE users SET two_step_auth=?,is_verified=1,verification_token=NULL,verification_sent_at=NULL,
            remember_token=NULL,remember_expires_at=NULL,mail_code_sent_at=NULL WHERE id=?",[$enabled,$u['id']]);
        if ($purpose==='login') lfEnterCustomer($db,$u);
        else lfRememberCookie('');
        return $purpose;
    });
}
