<?php
// Run only against a new disposable MySQL database. No application config or live API calls.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/upgrade.php';
require_once __DIR__.'/../includes/installer.php';
require_once __DIR__.'/../includes/checkout.php';
require_once __DIR__.'/../includes/history.php';
require_once __DIR__.'/../includes/support.php';
require_once __DIR__.'/../includes/deposits.php';
require_once __DIR__.'/../includes/fulfilment.php';

$dsn = getenv('LF_TEST_DSN') ?: '';
if (!str_starts_with($dsn,'mysql:')) throw new RuntimeException('Provide LF_TEST_DSN');
$db = new PDO($dsn, getenv('LF_TEST_USER'), getenv('LF_TEST_PASS'), [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
]);
if (!preg_match('/^lf_test_[a-z0-9_]+$/D',$db->query('SELECT DATABASE()')->fetchColumn())
    || $db->query('SHOW TABLES')->fetch()) throw new RuntimeException('Requires an empty lf_test_* database');
$checks = 0;
function check(bool $ok, string $what): void {
    global $checks;
    if (!$ok) throw new RuntimeException($what);
    ++$checks;
}
function expectRefusal(callable $fn, string $what): void {
    try { $fn(); } catch (DomainException $e) { check(true,$what); return; }
    throw new RuntimeException($what);
}

// Fresh setup can only resume an interrupted schema with the same setup key.
$setupSecret=bin2hex(random_bytes(16));
check(lfSetupCode("<?php return '$setupSecret';\n")===$setupSecret,'paste setup line');
check(lfSetupCode("<?php return '$setupSecret'; exit;")==='','reject extra setup content');
$server=['HTTPS'=>'on','HTTP_HOST'=>'Shop.Example.test','SCRIPT_NAME'=>'/shop/install.php'];
check(lfSetupUrl($server)==='https://shop.example.test/shop','site path');
expectRefusal(fn()=>lfSetupUrl(['HTTPS'=>'off']+$server),'https required');
expectRefusal(fn()=>lfSetupUrl(['HTTP_HOST'=>'user@example.test']+$server),'invalid domain');
$details=['DB_PASS'=>bin2hex(random_bytes(12))];
$sealed=lfSetupSeal($details,$setupSecret,'project');
check(!str_contains(serialize($sealed),$details['DB_PASS']),'hide database password');
check(lfSetupOpen($sealed,$setupSecret,'project')===$details,'read temporary configuration');
expectRefusal(fn()=>lfSetupOpen($sealed,$setupSecret,'other'),'bind settings to setup');
lfSetupCheckEmpty($db,$setupSecret);
check(!$db->query('SHOW TABLES')->fetch(),'test connection leaves an empty database unchanged');
lfSetupCheckEmpty($db,$setupSecret,true);
expectRefusal(fn()=>lfSetupCheckEmpty($db,bin2hex(random_bytes(16))),'other setup cannot resume');
lfUpgrade($db,true);
lfSetupCheckEmpty($db,$setupSecret,true);
lfUpgrade($db);
check($db->query("SELECT setting_value FROM settings WHERE setting_key='lf_schema_revision'")->fetchColumn()===lfUpgradeRevision(),'migration version saved');
$db->exec("INSERT INTO users(email,password_hash) VALUES('one@example.test','disabled'),('two@example.test','disabled')");
expectRefusal(fn()=>lfSetupCheckEmpty($db,$setupSecret,true),'do not replace existing accounts');
$db->exec("INSERT INTO smm_providers(name,api_url,api_key) VALUES('Unused','https://example.invalid',''),('Test','https://example.invalid','')");
$db->exec("INSERT INTO smm_services(provider_id,service_id,name,category,base_price,service_rate,min,max,has_refill,has_cancel,dripfeed)
    VALUES (2,42,'Design','Brand',300,500,1,10000,1,1,1)");
$db->exec("INSERT INTO user_custom_rates(user_id,target_type,target_id,custom_rate) VALUES(1,'service','1',-25)");
$wallet = new Wallet($db);
$wallet->addCredit(1,2000,'opening',1);
$cart = new Checkout($db,1);
$order = ['service_id'=>1,'quantity'=>1000,'link'=>'https://example.test/post','expected_amount'=>450];
$request = $order + ['request_id'=>'first-order'];
$first = $cart->add($request);
$id = $first['id'];
check($first['charge']===450.0 && $wallet->getBalance(1)===1550.0,'custom rate');
check($first===$cart->add($request) && $wallet->getBalance(1)===1550.0,'duplicate order');
expectRefusal(fn()=>$cart->add(['link'=>'https://example.test/other']+$request),'request conflict');
expectRefusal(fn()=>$cart->add(['expected_amount'=>5]+$order),'price confirmation');
expectRefusal(fn()=>$cart->add(['quantity'=>10000,'expected_amount'=>4500]+$order),'insufficient funds');
check((int)$db->query('SELECT COUNT(*) FROM smm_orders')->fetchColumn()===1,'rollback failed order');

$history=new OrderHistory($db,1,['status'=>'active','search'=>'#'.$id]);
check($history->count()===1 && $history->orders(1)[0]['can_repeat'],'pending history and repeat availability');
check((new OrderHistory($db,2,[]))->count()===0,'independent customer history');
check((new OrderHistory($db,1,['search'=>'esign']))->count()===1,'search by service name');
check((new OrderHistory($db,1,['search'=>'%']))->count()===0,'literal history filters');
check(OrderHistory::progress($history->orders(1)[0])===[0,1000,0],'pending progress');
check(OrderHistory::progress(['status'=>'in_progress','quantity'=>50,'remains'=>0])===[null,null,null],'unreported provider counts');
check(OrderHistory::progress(['status'=>'partial','quantity'=>50,'runs'=>3,'remains'=>60])===[90,60,60],'drip totals');
$db->exec("UPDATE smm_services SET owner_disabled=1 WHERE id=1");
check(!$history->orders(1)[0]['can_repeat'],'inactive order retry hidden');
$db->exec("UPDATE smm_services SET owner_disabled=0 WHERE id=1");
$buyer=new SupportInbox($db,1);
$other=new SupportInbox($db,2);
$ticket=$buyer->submit('new',0,'Can you check my order?','Order issue',$id);
check((int)$buyer->thread($ticket)['smm_order_id']===$id,'linked order');
expectRefusal(fn()=>$other->order($id),'order ownership');
expectRefusal(fn()=>$other->thread($ticket),'conversation ownership');
expectRefusal(fn()=>$other->submit('reply',$ticket,'Reply'),'reply ownership');
expectRefusal(fn()=>$buyer->submit('close',$ticket,''),'support closure permission');
expectRefusal(fn()=>$buyer->submit('new',0,' ','Other'),'blank ticket');
expectRefusal(fn()=>new SupportInbox($db,1,true),'staff role');
$db->exec("INSERT INTO users(email,password_hash,role,is_admin,permissions) VALUES('help@example.test','disabled','staff',1,'[\"view_tickets\"]')");
$agent=(int)$db->lastInsertId();
$reader=new SupportInbox($db,$agent,true);
check(!$reader->canReply && !$reader->canSeeOrders && $reader->listing('pending','one@example.test',1)[3]===1,'limited inbox');
expectRefusal(fn()=>$reader->submit('reply',$ticket,'Message'),'read-only staff');
lfQuery($db,'UPDATE users SET permissions=? WHERE id=?',[json_encode(['reply_tickets']),$agent]);
$desk=new SupportInbox($db,$agent,true);
$desk->submit('reply',$ticket,'Looking into this.');
check($buyer->thread($ticket)['status']==='answered' && $buyer->messages($ticket)[0][1]['sender']==='admin','staff response');
$buyer->submit('reply',$ticket,'Thanks.');
check($desk->thread($ticket)['status']==='pending' && count($desk->messages($ticket)[0])===3,'customer reply');
$desk->submit('close',$ticket,'');
check($buyer->listing('closed','#'.$id,1)[3]===1,'closed ticket search');
expectRefusal(fn()=>$buyer->submit('reply',$ticket,'Later'),'closed conversation');
$db->exec("DELETE FROM users WHERE email='help@example.test'");

$provider = new class {
    public int $calls=0;
    public array $reply=['success'=>true,'provider_order_id'=>'ID-44'];
    public function placeOrder($service,$link,$qty,$drip,$comments): array {
        ++$this->calls;
        check((int)$service===42,'remote service');
        return $this->reply;
    }
    public function refillOrder($order): array {
        check($order==='ID-44','remote refill reference');
        return ['success'=>true,'refill_id'=>87];
    }
};
$factory = function($db,$route) use ($provider) {
    check((int)$route===2,'mapped provider');
    return $provider;
};
check(lfDispatch($db,$id,$factory)==='in_progress','accepted order');
check(lfDispatch($db,$id,$factory)==='skipped' && $provider->calls===1,'no second placement');
lfSettle($db,$id,['status'=>'Processing','start_count'=>65,'remains'=>850]);
lfSettle($db,$id,['status'=>'In progress']);
check((int)lfOrder($db,$id)['start_count']===65 && (int)lfOrder($db,$id)['remains']===850,'missing counts preserved');
check(lfSettle($db,$id,['status'=>'Partial'])==='needs_review','missing partial remains');
lfSettle($db,$id,['status'=>'Partial','remains'=>400]);
lfSettle($db,$id,['status'=>'Partial','remains'=>400]);
check($wallet->getBalance(1)===1730.0,'single partial refund');
lfAdminOrder($db,$id,'refund_order');
check($wallet->getBalance(1)===2000.0,'only outstanding refund');
expectRefusal(fn()=>lfAdminOrder($db,$id,'refund_order'),'second refund');
$provider->reply=[];
$id=$cart->add($order)['id'];
check(lfDispatch($db,$id,$factory)==='needs_review' && $wallet->getBalance(1)===1550.0,'ambiguous reply');
check(lfDispatch($db,$id,$factory)==='skipped','review does not resend');
lfAdminOrder($db,$id,'confirm_remote','confirmed-2');
lfSettle($db,$id,['status'=>'Canceled']);
check($wallet->getBalance(1)===2000.0,'confirmed cancellation');
$provider->reply=['rejected'=>true];
$id=$cart->add($order)['id'];
check(lfDispatch($db,$id,$factory)==='cancelled' && $wallet->getBalance(1)===2000.0,'explicit rejection');
$provider->reply=['success'=>true,'provider_order_id'=>'ID-44'];
$id=$cart->add($order)['id'];
lfDispatch($db,$id,$factory);
lfSettle($db,$id,['status'=>'Completed']);
expectRefusal(fn()=>lfAfterSale($db,1,$id,'refill',$factory),'refill waiting period');
lfQuery($db,'UPDATE smm_orders SET completed_at=NOW()-INTERVAL 25 HOUR WHERE id=?',[$id]);
$available=new OrderHistory($db,1,['status'=>'refill']);
check($available->count()===1,'eligible refill filter');
$ref=lfAfterSale($db,1,$id,'refill',$factory);
check($available->count()===0,'no duplicate refill action');
check(lfQuery($db,'SELECT status FROM refill_requests WHERE id=?',[$ref['refill']])->fetchColumn()==='Refilling','refill tracking');
expectRefusal(fn()=>lfAfterSale($db,1,$id,'refill',$factory),'repeat refill');
check(Checkout::quote(['service_type'=>'Package','base_price'=>90],120,1)[0]===120.0,'package price');
check(Checkout::quote(lfQuery($db,'SELECT * FROM smm_services')->fetch(),450,500,3)[0]===675.0,'drip price');

$wallet->transfer(1,2,150.55);
check($wallet->getBalance(2)===150.55 && $wallet->getBalance(1)===1399.45,'two-sided transfer');
expectRefusal(fn()=>$wallet->transfer(2,1,200),'insufficient transfer');
$db->exec("INSERT INTO promo_codes(code,deposit_bonus,max_uses,expires_at) VALUES('SAVE',10,1,NOW()+INTERVAL 1 DAY),('EXPIRED',10,0,NOW()-INTERVAL 1 DAY)");
$db->exec("INSERT INTO payments(user_id,method,amount,txn_id,promo_id) VALUES(1,'Bank',200,'payment-001',1),(1,'Bank',200,'payment-001',NULL),(1,'Bank',200,'payment-002',NULL)");
check(lfDepositDecision($db,1,2,'approve')===20.0 && $wallet->getBalance(1)===1619.45,'promo credit');
expectRefusal(fn()=>lfPromo($db,'SAVE',200),'promo exhausted');
expectRefusal(fn()=>lfPromo($db,'EXPIRED',200),'promo expired');
expectRefusal(fn()=>lfDepositDecision($db,1,2,'approve'),'repeat approval');
expectRefusal(fn()=>lfDepositDecision($db,2,2,'approve'),'duplicate reference');
lfDepositDecision($db,3,2,'reject');
expectRefusal(fn()=>lfDepositDecision($db,3,2,'approve'),'rejected receipt');
$db->exec("INSERT INTO payment_methods(name,account_name,account_number,min_amount,max_amount,is_auto) VALUES('NayaPay','Test','Test',50,500,1)");
$db->exec("INSERT INTO email_payments(txn_id,amount,verified_method_id) VALUES('email-001',150,1)");
expectRefusal(fn()=>lfClaim($db,1,'email-001',151,''),'incorrect amount');
$db->exec("UPDATE payment_methods SET is_auto=0 WHERE name='NayaPay'");
expectRefusal(fn()=>lfClaim($db,1,'email-001',150,''),'manual-only method');
$db->exec("UPDATE payment_methods SET is_auto=1 WHERE name='NayaPay'");
lfClaim($db,1,'email-001',150,'');
expectRefusal(fn()=>lfClaim($db,2,'email-001',150,''),'repeated claim');
check($wallet->getBalance(1)===1769.45,'mail credit');
foreach ([1,2] as $uid) {
    $net=lfQuery($db,"SELECT SUM(IF(type='debit',-amount,amount)) FROM wallet_ledger WHERE user_id=?",[$uid])->fetchColumn();
    check((float)$net===$wallet->getBalance($uid),'ledger totals');
}
require_once __DIR__.'/../includes/insights.php';
function formatCurrency($amount): string { return number_format((float)$amount,2,'.',''); }
$series=lfActivity($db,null,30);
check(count($series['points'])===30 && $series['count']>0,'monthly data');
check(count(lfActivity($db,1,500)['points'])===7,'invalid period fallback');
$customer=lfBuyerStats($db,1);
check($customer['balance']===formatCurrency($wallet->getBalance(1)),'buyer balance');
check(lfActivity($db,1,14)['count']+lfActivity($db,2,14)['count']===$series['count'],'buyer count isolation');
check(lfActivity($db,99999)['count']===0,'no orders for unknown buyer');
$netExpected=$db->query("SELECT SUM(charge-IFNULL(refund_paid,0)) FROM smm_orders WHERE status IN ('partial','completed')")->fetchColumn();
check($series['total']===formatCurrency($netExpected),'net sales after refunds');
require_once __DIR__.'/../includes/rentals.php';
function getCurrencyList():array { return ['PKR'=>[]]; }
$booking=['domain'=>'my.studio.test','admin_email'=>'owner@example.test','panel_type'=>'Child','quote'=>['Child'=>'100'],'currency'=>'PKR'];
$before=$wallet->getBalance(1);
expectRefusal(fn()=>lfReservePanel($db,1,$booking),'rentals closed by default');
lfRentalPricing($db,['child_panel_price'=>'100','rental_panel_price'=>'250','rental_open'=>1]);
check(lfRentalRates($db)['Child']===100.0,'rental PKR rate');
expectRefusal(fn()=>lfReservePanel($db,1,array_replace($booking,['quote'=>['Child'=>'9']])),'changed price');
$first=lfReservePanel($db,1,$booking);
check($wallet->getBalance(1)===$before-100,'first charge');
expectRefusal(fn()=>lfReservePanel($db,1,$booking),'duplicate domain');
expectRefusal(fn()=>lfRentalUpdate($db,2,$first,'cancel'),'reservation owner');
lfRentalUpdate($db,1,$first,'cancel');
expectRefusal(fn()=>lfRentalUpdate($db,1,$first,'cancel'),'duplicate cancellation');
check($wallet->getBalance(1)===$before,'pending refund');
$active=lfReservePanel($db,1,$booking);
lfRentalUpdate($db,2,$active,'activate',true);
expectRefusal(fn()=>lfRentalUpdate($db,2,$active,'activate',true),'no repeated activation');
lfRentalUpdate($db,1,$active,'renew');
lfQuery($db,'UPDATE panel_rentals SET expiry_date=NOW()-INTERVAL 1 DAY WHERE id=?',[$active]);
check(lfRenewPanel($db,$active) && !lfRenewPanel($db,$active),'renewal charged once');
check($wallet->getBalance(1)===$before-200,'renewal price');
lfRentalUpdate($db,1,$active,'stop');
lfQuery($db,'UPDATE panel_rentals SET expiry_date=NOW()-INTERVAL 1 DAY WHERE id=?',[$active]);
check(!lfRenewPanel($db,$active) && $wallet->getBalance(1)===$before-200,'stop renewal');
check(lfQuery($db,'SELECT status FROM panel_rentals WHERE id=?',[$active])->fetchColumn()==='Canceled','end of term');
$booking['renew']=1;
$restart=lfReservePanel($db,1,$booking);
lfRentalUpdate($db,2,$restart,'activate',true);
lfQuery($db,'UPDATE panel_rentals SET expiry_date=NOW()-INTERVAL 1 DAY WHERE id=?',[$restart]);
$balance=$wallet->getBalance(1);
$wallet->addDebit(1,$balance,'test',1);
check(!lfRenewPanel($db,$restart),'insufficient funds suspend');
expectRefusal(fn()=>lfRentalUpdate($db,1,$restart,'restart'),'no unpaid restarts');
$wallet->addCredit(1,$balance,'test',1);
lfRentalUpdate($db,1,$restart,'restart');
check($wallet->getBalance(1)===$balance-100,'funded restart');
expectRefusal(fn()=>lfRentalUpdate($db,1,$restart,'restart'),'no repeat charge');
require_once __DIR__.'/../includes/deals.php';
$before=$wallet->getBalance(1);
$db->exec("UPDATE smm_services SET is_active=1,owner_disabled=0,base_price=300,service_rate=500,service_type='Default' WHERE id=1");
$db->exec("UPDATE smm_providers SET is_active=1 WHERE id=2");
expectRefusal(fn()=>lfStartDeal($db,'smm',1,75,2,1),'reject below-cost sale');
$sale=lfStartDeal($db,'smm',1,20,2,2);
check(lfStartDeal($db,'random',0,10,24,10,true)===0,'scheduled rotation waits');
$claim=['deal_id'=>$sale,'quantity'=>500,'link'=>'https://example.test/service','expected_amount'=>200];
expectRefusal(fn()=>lfBuyDeal($db,1,['expected_amount'=>2]+$claim),'sale total');
check(str_starts_with(lfBuyDeal($db,1,$claim),'smm_history.php'),'discounted order');
expectRefusal(fn()=>lfBuyDeal($db,1,$claim),'one claim per buyer');
check(lfLiveDeal($db,1)===null && lfLiveDeal($db,2)['left']===1,'offer visibility');
check($wallet->getBalance(1)===$before-200,'sale charge once');
$db->exec("INSERT INTO products(name,slug,icon,is_digital,price,download_link) VALUES('Digital','digital','',1,100,'https://example.test/download')");
$product=(int)$db->lastInsertId();
$sale=lfStartDeal($db,'download',$product,10,5,1);
check(lfBuyDeal($db,1,['deal_id'=>$sale,'expected_amount'=>90])==='my_downloads.php','sale download');
check(lfLiveDeal($db)===null,'claim limit reached');
$db->exec("INSERT INTO products(name,slug,icon) VALUES('Plan','plan','')");
$product=(int)$db->lastInsertId();
lfQuery($db,"INSERT INTO product_variations(product_id,type,duration_months,price) VALUES(?,'Base',3,100)",[$product]);
$plan=(int)$db->lastInsertId();
$sale=lfStartDeal($db,'digital',$plan,15,5,1);
check(lfBuyDeal($db,1,['deal_id'=>$sale,'expected_amount'=>85])==='sub_orders.php','subscription sale');
check((int)$db->query("SELECT duration_months FROM orders ORDER BY id DESC LIMIT 1")->fetchColumn()===3,'preserve plan duration');
require_once __DIR__.'/../includes/AiEngine.php';
check(lfFindServices($db,1,'Design')[0]['rate']==='450.00 per 1,000','local service finder and custom rates');
check(lfFindServices($db,1,'NothingMatching')===[],'finder empty state');
if (extension_loaded('sodium')) {
    $path=sys_get_temp_dir().'/lf-secret-'.bin2hex(random_bytes(12)).'.php';
    try {
        $writer=new AiEngine($db,static function($endpoint,$body,$key) {
            check(in_array($endpoint,AiEngine::PROVIDERS,true) && $key==='synthetic' && $body['model']==='test-model','AI request mapping');
            check(str_contains($body['messages'][0]['content'],'Another brand'),'AI brand context');
            return ['choices'=>[['message'=>['content'=>'Local fixture']]]];
        },$path);
        check(!$writer->current(),'no provider default');
        foreach (array_keys(AiEngine::PROVIDERS) as $provider) {
            $writer->save($provider,'test-model','synthetic','Brief replies');
            check($writer->respond('caption','Design','Another brand')==='Local fixture','provider response adapter');
        }
        check($db->query("SELECT COUNT(*) FROM ai_settings WHERE api_key<>''")->fetchColumn()==0,'no new plaintext key');
        expectRefusal(fn()=>$writer->save('groq','test-model','',''),'no cross-provider key reuse');
    } finally { if (is_file($path)) unlink($path); }
}
require_once __DIR__.'/../includes/exchange.php';
$before=$wallet->getBalance(1);
$db->exec("INSERT INTO crypto_exchanges(name) VALUES ('Local test')");
$exchange=(int)$db->lastInsertId();
lfQuery($db,"INSERT INTO crypto_orders(user_id,exchange_id,amount_usdt,amount_pkr,wallet_address,rate_applied) VALUES(1,?,1,100,'Test',100)",[$exchange]);
$oid=(int)$db->lastInsertId();
$wallet->addDebit(1,100,'crypto_order',$oid,'Exchange order');
expectRefusal(fn()=>lfReviewExchange($db,$oid,'approve','',''),'transaction reference');
lfReviewExchange($db,$oid,'cancel','','Cancelled in test');
expectRefusal(fn()=>lfReviewExchange($db,$oid,'cancel','','Duplicate'),'no duplicate refunds');
expectRefusal(fn()=>lfReviewExchange($db,$oid,'approve','Test',''),'no reapproval');
check($wallet->getBalance(1)===$before,'exactly one exchange refund');
// Local mail fixture exercises the normal setup, confirmation and sign-in path.
require_once __DIR__.'/../includes/brand.php';
require_once __DIR__.'/../includes/customer_auth.php';
if (!defined('SITE_URL')) define('SITE_URL','https://example.test');
function sendEmail($to,$name,$subject,$body): array {
    $GLOBALS['testMessage']=$body;
    return ['success'=>true];
}
check(!lfSendVerification($db,2),'no verification without SMTP');
expectRefusal(fn()=>lfSendCode($db,2,'enable'),'no enrollment without delivery');
$GLOBALS['settings']=['smtp_host'=>'example.invalid','smtp_pass'=>'fixture','smtp_user'=>'fixture'];
check(lfSendVerification($db,2),'verification email');
preg_match('/token=([0-9a-f]{64})/',$GLOBALS['testMessage'],$match);
check(isset($match[1]) && lfVerifyEmail($db,$match[1]),'confirmation link');
check(!lfVerifyEmail($db,$match[1]),'one-time confirmation');
session_start();
$_SESSION['user_id']=2;
lfSendCode($db,2,'enable');
preg_match('/<b>([0-9]{6})<\/b>/',$GLOBALS['testMessage'],$match);
check(lfConfirmCode($db,$match[1])==='enable','confirmed enrollment');
check((int)$db->query('SELECT two_step_auth FROM users WHERE id=2')->fetchColumn()===1,'enrollment persisted');
$_SESSION=[];
lfSendCode($db,2,'login');
check(!isset($_SESSION['user_id']),'account pending until confirmed');
expectRefusal(fn()=>lfSendCode($db,2,'login'),'send cooldown');
preg_match('/<b>([0-9]{6})<\/b>/',$GLOBALS['testMessage'],$match);
check(lfConfirmCode($db,$match[1])==='login' && $_SESSION['user_id']===2,'confirmed sign-in');
check(!$db->query('SELECT remember_token FROM users WHERE id=2')->fetchColumn(),'second step on each sign-in');
lfSendCode($db,2,'disable');
preg_match('/<b>([0-9]{6})<\/b>/',$GLOBALS['testMessage'],$match);
check(lfConfirmCode($db,$match[1])==='disable','confirmed preference change');
require __DIR__.'/connections.php';
session_destroy();
echo "$checks checks passed.\n";

