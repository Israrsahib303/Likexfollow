<?php
declare(strict_types=1);
require_once __DIR__.'/customer_auth.php';

function lfGoogleStart(string $client,string $redirect): string {
    $attempts=$_SESSION['lf_google']??[];
    $attempts=array_filter($attempts,static fn($row)=>$row['expires']>=time());
    $state=bin2hex(random_bytes(24));
    $verifier=bin2hex(random_bytes(32));
    $attempts[$state]=['expires'=>time()+600,'verifier'=>$verifier,'client'=>$client];
    $_SESSION['lf_google']=array_slice($attempts,-6,null,true);
    return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
        'state'=>$state,'client_id'=>$client,'response_type'=>'code','redirect_uri'=>$redirect,
        'scope'=>'openid email profile','code_challenge_method'=>'S256',
        'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=')
    ],'','&',PHP_QUERY_RFC3986);
}

function lfGoogleRequest(string $url,?array $fields,?string $token): array {
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_CONNECTTIMEOUT=>5,
        CURLOPT_TIMEOUT=>14,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
    if ($fields!==null) curl_setopt($ch,CURLOPT_POSTFIELDS,http_build_query($fields));
    if ($token!==null) curl_setopt($ch,CURLOPT_HTTPHEADER,['Authorization: Bearer '.$token]);
    $raw=curl_exec($ch);
    if (!$raw || curl_getinfo($ch,CURLINFO_RESPONSE_CODE)!==200 || strlen($raw)>65536) throw new DomainException('Google is unavailable.');
    $row=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if (!is_array($row)) throw new DomainException('Google response unavailable.');
    return $row;
}

function lfGoogleProfile(array $request,string $client,string $secret,string $redirect,?Closure $transport=null): array {
    $state=$request['state']??'';
    $code=$request['code']??'';
    if (!is_string($state) || !preg_match('/^[a-f0-9]{48}$/D',$state)) throw new DomainException('Sign-in expired.');
    $ctx=$_SESSION['lf_google'][$state]??null;
    unset($_SESSION['lf_google'][$state]);
    if (!$ctx || $ctx['expires']<time() || $ctx['client']!==$client || !$secret || !is_string($code)
        || $code==='' || strlen($code)>4096 || isset($request['error'])) throw new DomainException('Sign-in expired.');
    $send=$transport??'lfGoogleRequest';
    $result=$send('https://oauth2.googleapis.com/token',['code'=>$code,'client_id'=>$client,'client_secret'=>$secret,
        'code_verifier'=>$ctx['verifier'],'grant_type'=>'authorization_code','redirect_uri'=>$redirect],null);
    $token=$result['access_token']??null;
    if (!is_string($token) || !preg_match('/^[!-~]{1,4096}$/D',$token)) throw new DomainException('Google sign-in failed.');
    $info=$send('https://openidconnect.googleapis.com/v1/userinfo',null,$token);
    if (($info['email_verified']??null)!==true || !filter_var($info['email']??'',FILTER_VALIDATE_EMAIL)
        || strlen($info['email'])>254 || !is_string($info['sub']??null) || !preg_match('/^[a-zA-Z0-9._-]{1,255}$/D',$info['sub'])) {
        throw new DomainException('Google could not verify this identity.');
    }
    return ['sub'=>$info['sub'],'email'=>$info['email'],'name'=>mb_substr(trim((string)($info['name']??'')),0,140)?:'Customer'];
}

function lfGoogleCustomer(PDO $db,array $profile): array {
    return lfAtomic($db,function()use($db,$profile) {
        $rows=lfQuery($db,'SELECT * FROM users WHERE google_id=? OR email=? FOR UPDATE',[$profile['sub'],$profile['email']])->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)>1) throw new DomainException('Account mismatch.');
        $user=$rows[0]??null;
        if (!$user) {
            lfQuery($db,"INSERT INTO users(name,email,password_hash,google_id,is_verified,is_admin,role) VALUES(?,?,?,?,1,0,'user')",
                [$profile['name'],$profile['email'],password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT),$profile['sub']]);
            $user=lfQuery($db,'SELECT * FROM users WHERE id=?',[$db->lastInsertId()])->fetch(PDO::FETCH_ASSOC);
        }
        if (!$user || $user['status']!=='active' || $user['is_admin'] || $user['role']==='admin'
            || strcasecmp($profile['email'],$user['email'])!==0 || ($user['google_id'] && $user['google_id']!==$profile['sub'])) {
            throw new DomainException('Account unavailable.');
        }
        return $user;
    });
}
