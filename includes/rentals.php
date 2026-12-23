<?php
require_once __DIR__.'/wallet.class.php';

// Wallet and renewal prices are always in PKR. Currency is the requested panel display preference.
function lfRentalRates(PDO $db): array {
    $settings=$db->query("SELECT setting_key,setting_value FROM settings WHERE setting_key IN ('child_panel_price','rental_panel_price','rental_open')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $legacy=$db->query('SELECT child_panel_price,rental_panel_price FROM settings WHERE child_panel_price IS NOT NULL OR rental_panel_price IS NOT NULL ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    return ['Child'=>round((float)($settings['child_panel_price']??$legacy['child_panel_price']??0),2),
        'Rental'=>round((float)($settings['rental_panel_price']??$legacy['rental_panel_price']??0),2),
        'open'=>($settings['rental_open']??'0')==='1'];
}
function lfRentalPricing(PDO $db,array $in): void {
    lfAtomic($db,function() use ($db,$in) {
        $save=$db->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
        foreach (['child_panel_price','rental_panel_price'] as $name) {
            $raw=trim((string)($in[$name]??''));
            if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$raw) || (float)$raw<=0) throw new DomainException('Enter valid monthly rates in PKR.');
            $save->execute([$name,$raw]);
        }
        $save->execute(['rental_open',empty($in['rental_open'])?'0':'1']);
    });
}
function lfRentalEvent(PDO $db,int $id,int $by,string $event): void {
    lfQuery($db,'INSERT INTO lf_rental_history(rental_id,actor,event) VALUES(?,?,?)',[$id,$by,$event]);
}
function lfReservePanel(PDO $db,int $uid,array $in): int {
    $type=(string)($in['panel_type']??'');
    $domain=strtolower(rtrim(trim((string)($in['domain']??'')),'.'));
    $email=trim((string)($in['admin_email']??''));
    $currency=(string)($in['currency']??'');
    if (!in_array($type,['Child','Rental'],true) || !isset(getCurrencyList()[$currency])) throw new DomainException('Select a plan and currency.');
    if (!str_contains($domain,'.') || filter_var($domain,FILTER_VALIDATE_IP) ||
        !filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)) throw new DomainException('Enter a valid domain without the protocol or a path.');
    if (strlen($email)>100 || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new DomainException('Enter a valid contact email.');
    $lock='rent.'.substr(hash('sha256',$domain),0,48);
    if (!lfQuery($db,'SELECT GET_LOCK(?,3)',[$lock])->fetchColumn()) throw new DomainException('This domain is being checked. Try again.');
    try {
        return lfAtomic($db,function() use ($db,$uid,$type,$domain,$email,$currency,$in) {
            $rates=lfRentalRates($db);
            $price=$rates[$type];
            if (!$rates['open'] || $price<=0) throw new DomainException('New requests are currently paused.');
            if (!isset($in['quote'][$type]) || !is_numeric($in['quote'][$type]) || (float)$in['quote'][$type]!==$price) throw new DomainException('Pricing changed. Review the rates and submit again.');
            if (!lfQuery($db,"SELECT id FROM users WHERE id=? AND status='active' FOR UPDATE",[$uid])->fetchColumn()) throw new DomainException('Account unavailable.');
            if (lfQuery($db,"SELECT id FROM panel_rentals WHERE domain=? AND status IN ('Pending','Active','Suspended') LIMIT 1 FOR UPDATE",[$domain])->fetchColumn()) throw new DomainException('A panel request already exists for this domain.');
            lfQuery($db,"INSERT INTO panel_rentals(user_id,panel_type,domain,admin_user,admin_pass,currency,price_per_month,status,expiry_date,lf_auto_renew)
                        VALUES(?,?,?,?,'',?,?,'Pending',NULL,?)",[$uid,$type,$domain,$email,$currency,$price,empty($in['renew'])?0:1]);
            $id=(int)$db->lastInsertId();
            if (!(new Wallet($db))->addDebit($uid,$price,'rent',$id,'First rental period')) throw new DomainException('Insufficient balance. Add funds and try again.');
            lfRentalEvent($db,$id,$uid,'Requested');
            return $id;
        });
    } finally { lfQuery($db,'SELECT RELEASE_LOCK(?)',[$lock]); }
}
function lfRentalUpdate(PDO $db,int $actor,int $id,string $action,bool $manager=false): void {
    lfAtomic($db,function() use ($db,$actor,$id,$action,$manager) {
        $r=lfQuery($db,'SELECT id,user_id,status,price_per_month,expiry_date,expiry_date>NOW() AS paid FROM panel_rentals WHERE id=? FOR UPDATE',[$id])->fetch();
        if (!$r || (!$manager && $actor!==(int)$r['user_id']) || $r['status']==='Canceled') throw new DomainException('Request unavailable.');
        $uid=(int)$r['user_id'];
        if (!$manager && in_array($action,['renew','stop'],true) && in_array($r['status'],['Active','Pending'],true)) {
            lfQuery($db,'UPDATE panel_rentals SET lf_auto_renew=? WHERE id=?',[(int)($action==='renew'),$id]);
            lfRentalEvent($db,$id,$actor,$action==='renew'?'Auto-renewal on':'Auto-renewal off');return;
        }
        if ($action==='cancel' && $r['status']==='Pending') {
            $entry=lfQuery($db,"SELECT amount FROM wallet_ledger WHERE user_id=? AND type='debit' AND ref_type='rent' AND ref_id=? FOR UPDATE",[$uid,$id])->fetchAll(PDO::FETCH_COLUMN);
            if (count($entry)!==1 || (float)$entry[0] !== (float)$r['price_per_month']) throw new DomainException('Legacy booking. Support must reconcile the first payment before cancellation.');
            (new Wallet($db))->addCredit($uid,$entry[0],'rent_refund',$id,'Pending panel canceled');
            lfQuery($db,"UPDATE panel_rentals SET status='Canceled',lf_auto_renew=0 WHERE id=?",[$id]);
            lfRentalEvent($db,$id,$actor,'Canceled and refunded');return;
        }
        if (!$manager && $action==='restart' && $r['status']==='Suspended' && $r['expiry_date'] && !$r['paid']) {
            $last=lfQuery($db,'SELECT event FROM lf_rental_history WHERE rental_id=? ORDER BY id DESC LIMIT 1',[$id])->fetchColumn();
            if ($last!=='Suspended for insufficient funds') throw new DomainException('Contact support to resume this panel.');
            if (!(new Wallet($db))->addDebit($uid,$r['price_per_month'],'renewal',$id,'Panel reactivation')) throw new DomainException('Add funds to resume your plan.');
            lfQuery($db,"UPDATE panel_rentals SET status='Active',expiry_date=DATE_ADD(NOW(),INTERVAL 1 MONTH) WHERE id=?",[$id]);
            lfRentalEvent($db,$id,$actor,'Renewed');return;
        }
        if (!$manager) throw new DomainException('Unsupported change.');
        if ($action==='activate' && $r['status']==='Pending') {
            lfQuery($db,"UPDATE panel_rentals SET status='Active',expiry_date=DATE_ADD(NOW(),INTERVAL 1 MONTH) WHERE id=?",[$id]);
            lfRentalEvent($db,$id,$actor,'Activated');
        } elseif ($action==='suspend' && $r['status']==='Active') {
            lfQuery($db,"UPDATE panel_rentals SET status='Suspended' WHERE id=?",[$id]);
            lfRentalEvent($db,$id,$actor,'Suspended');
        } elseif ($action==='resume' && $r['status']==='Suspended' && $r['paid']) {
            lfQuery($db,"UPDATE panel_rentals SET status='Active' WHERE id=?",[$id]);
            lfRentalEvent($db,$id,$actor,'Resumed');
        } elseif ($action==='cancel' && in_array($r['status'],['Active','Suspended'],true)) {
            lfQuery($db,"UPDATE panel_rentals SET status='Canceled',lf_auto_renew=0 WHERE id=?",[$id]);
            lfRentalEvent($db,$id,$actor,'Closed');
        } else throw new DomainException('Review the current status before continuing.');
    });
}
function lfRenewPanel(PDO $db,int $id): bool {
    return lfAtomic($db,function() use ($db,$id) {
        $p=lfQuery($db,"SELECT id,user_id,price_per_month,expiry_date,lf_auto_renew FROM panel_rentals WHERE id=? AND status='Active' AND expiry_date<=NOW() FOR UPDATE",[$id])->fetch();
        if (!$p) return false;
        if (!$p['lf_auto_renew']) {
            lfQuery($db,"UPDATE panel_rentals SET status='Canceled' WHERE id=?",[$id]);
            lfRentalEvent($db,$id,0,'Period ended');return false;
        }
        $ok=(new Wallet($db))->addDebit($p['user_id'],$p['price_per_month'],'renewal',$id,'Rental renewal '.$p['expiry_date']);
        if ($ok) {
            lfQuery($db,'UPDATE panel_rentals SET expiry_date=DATE_ADD(NOW(),INTERVAL 1 MONTH) WHERE id=?',[$id]);
            lfRentalEvent($db,$id,0,'Renewed');
        } else {
            lfQuery($db,"UPDATE panel_rentals SET status='Suspended' WHERE id=?",[$id]);
            lfRentalEvent($db,$id,0,'Suspended for insufficient funds');
        }
        return $ok;
    });
}
