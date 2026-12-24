<?php
// Included at the end of commerce.php, after that suite has checked the isolated database.
if (PHP_SAPI!=='cli' || !isset($checks,$db)) { http_response_code(404);exit; }
require_once __DIR__.'/../includes/payment_events.php';
require_once __DIR__.'/../includes/google_identity.php';

$key=bin2hex(random_bytes(24));
$address='https://vendor.example.test/v2';
$sealed=lfProtect($key,'provider:'.$address);
check(!str_contains($sealed,$key) && lfReveal($sealed,'provider:'.$address)===$key,'provider secret round trip');
expectRefusal(fn()=>lfReveal($sealed,'provider:other'),'provider credential endpoint binding');
expectRefusal(fn()=>lfProviderHost('http://vendor.example.test/v2'),'require HTTPS endpoint');
expectRefusal(fn()=>lfProviderHost('https://127.0.0.1/api'),'require public hostname');
$adapter=new SmmApi($address,$sealed,static function($url,$fields)use($address,$key) {
    check($url===$address && $fields['key']===$key,'provider credentials when calling transport');
    return match($fields['action']){
        'balance'=>'{"balance":"32.99","currency":"PKR"}',
        'services'=>'[{"service":100,"name":"Copywriting","category":"Posts","min":1,"max":50,"rate":"450"}]',
        'add'=>'{"order":76}',
        'status'=>'{"status":"Completed","remains":0}'
    };
});
check($adapter->balance()['balance']==='32.99','read provider balance');
check($adapter->getServices()['services'][0]['service']===100,'provider catalog');
check($adapter->placeOrder(100,'https://example.test/',1)['order']===76,'provider order reference');
check($adapter->getOrderStatus(76)['status_data']['status']==='Completed','provider status');
$fail=new SmmApi($address,$sealed,static fn()=>throw new RuntimeException('Unavailable'));
check(!$fail->placeOrder(100,'https://example.test/',1)['rejected'],'ambiguous submission remains unresolved');

$sender='payments@notices.example.test';
$mx='mx.example.test';
$headers="From: Payments <$sender>\r\nAuthentication-Results: $mx; dkim=pass header.d=notices.example.test;\r\n dmarc=pass header.from=notices.example.test\r\n";
$body='<div>You have received PKR 1,499.50</div><p>Transaction ID: TX-10051</p>';
$parse=static fn($head,$text)=>lfInboxReceipt($head,$text,$sender,$mx);
check($parse($headers,$body)===['TX-10051','1499.50'],'authenticated mailbox receipt');
check(!$parse(str_replace('dkim=pass','dkim=fail',$headers),$body),'unverified sender excluded');
check(!$parse(str_replace('dmarc=pass','dmarc=fail',$headers),$body),'DMARC is required');
check(!$parse(str_replace($mx,'elsewhere.test',$headers),$body),'trusted receiver required');
check(!$parse($headers,$body.$body),'ambiguous receipt excluded');
check(!$parse($headers,str_replace('1,499.50','1,499.501',$body)),'reject fractional paise');
lfQuery($db,"INSERT INTO email_payments(txn_id,amount) VALUES ('manual-verification',100)");
expectRefusal(fn()=>lfClaim($db,1,'manual-verification',100,''),'legacy rows need manual verification');

lfQuery($db,"INSERT INTO payment_methods(name,account_name,account_number,min_amount,max_amount) VALUES ('Adapter','Test','test',50,1000)");
$mid=(int)$db->lastInsertId();
lfQuery($db,'UPDATE payment_methods SET callback_secret=? WHERE id=?',[lfProtect($key,'receipt:'.$mid),$mid]);
lfQuery($db,"INSERT INTO payments(user_id,method,method_id,amount,txn_id,status) VALUES(1,'Adapter',?,110.25,'receipt-435','pending')",[$mid]);
$pid=(int)$db->lastInsertId();
$event=['event_id'=>'merchant:01','deposit_id'=>$pid,'txn_id'=>'receipt-435','status'=>'settled','amount_minor'=>11025,'currency'=>'PKR'];
$send=static function(array $changes=[],int $age=0,string $override='')use($db,$event,$mid,$key) {
    $body=json_encode($changes+$event);
    $stamp=(string)(time()-$age);
    return lfPaymentEvent($db,$mid,$body,$stamp,hash_hmac('sha256',"$mid.$stamp.$body",$override?:$key));
};
$before=(new Wallet($db))->getBalance(1);
expectRefusal(fn()=>$send([],0,'wrong'),'signed confirmation only');
expectRefusal(fn()=>$send([],360),'stale event');
expectRefusal(fn()=>$send(['amount_minor'=>11225]),'different amount');
expectRefusal(fn()=>$send(['currency'=>'USD']),'different currency');
expectRefusal(fn()=>$send(['status'=>'pending']),'await settlement');
expectRefusal(fn()=>$send(['txn_id'=>'other']),'different transaction');
check($send()==='credited' && $send()==='duplicate','idempotent event delivery');
expectRefusal(fn()=>$send(['txn_id'=>'other']),'reused event ID');
expectRefusal(fn()=>$send(['event_id'=>'merchant:02']),'duplicate credit');
expectRefusal(fn()=>lfDepositDecision($db,$pid,2,'approve'),'cannot approve a settled deposit twice');
check(abs((new Wallet($db))->getBalance(1)-$before-110.25)<0.0001,'one wallet credit');

$start=static function() {
    parse_str(parse_url(lfGoogleStart('client','https://shop.example.test/google_callback.php'),PHP_URL_QUERY),$q);
    return $q;
};
$one=$start();
$two=$start();
$oauth=static function(array $q,bool $verified=true) {
    return lfGoogleProfile(['state'=>$q['state'],'code'=>'test'],'client','fixture','https://shop.example.test/google_callback.php',
        static function($url,$fields,$token)use($q,$verified) {
            if ($fields!==null) {
                $challenge=rtrim(strtr(base64_encode(hash('sha256',$fields['code_verifier'],true)),'+/','-_'),'=');
                check($challenge===$q['code_challenge'] && $q['code_challenge_method']==='S256','Google PKCE round trip');
                return ['access_token'=>'fixture-token'];
            }
            check($token==='fixture-token','Google bearer token');
            return ['email_verified'=>$verified,'sub'=>'sub-42','email'=>'customer-oauth@example.test','name'=>'OAuth'];
        });
};
$profile=$oauth($one);
expectRefusal(fn()=>$oauth($one),'OAuth state used once');
expectRefusal(fn()=>$oauth($two,false),'unverified email');
$entry=lfGoogleCustomer($db,$profile);
check($entry['google_id']==='sub-42' && $entry['is_verified']==1,'Google account created');
check(lfGoogleCustomer($db,$profile)['id']===$entry['id'],'Google account reused');
expectRefusal(fn()=>lfGoogleCustomer($db,['sub'=>'other']+$profile),'mismatched Google subject');
lfQuery($db,"UPDATE users SET status='banned' WHERE id=?",[$entry['id']]);
expectRefusal(fn()=>lfGoogleCustomer($db,$profile),'disabled account');
lfQuery($db,"UPDATE users SET status='active',role='admin' WHERE id=?",[$entry['id']]);
expectRefusal(fn()=>lfGoogleCustomer($db,$profile),'admin account excluded from Google login');
