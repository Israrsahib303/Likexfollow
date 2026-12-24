<?php
require_once __DIR__.'/wallet.class.php';

function lfPromo(PDO $db,string $code,float $amount,bool $lock=false): array {
    $r=lfQuery($db,"SELECT * FROM promo_codes WHERE code=? AND is_active=1 AND (expires_at IS NULL OR expires_at>NOW())
        AND min_deposit<=? AND (max_uses=0 OR current_uses<max_uses)".($lock?' FOR UPDATE':''),[trim($code),$amount])->fetch();
    if (!$r) throw new DomainException('Promo unavailable. Check the expiry, minimum and usage limit.');
    return ['status'=>true,'id'=>$r['id'],'code'=>$r['code'],'percent'=>$r['deposit_bonus'],'bonus'=>round($amount*$r['deposit_bonus']/100,2)];
}

function lfDepositDecision(PDO $db,int $id,int $admin,string $action): float {
    return lfAtomic($db,function() use($db,$id,$admin,$action) {
        $p=lfQuery($db,"SELECT * FROM payments WHERE id=? AND status='pending' FOR UPDATE",[$id])->fetch();
        if (!$p) throw new DomainException('Payment not found or already processed.');
        if ($action==='reject') {
            lfQuery($db,"UPDATE payments SET status='rejected',admin_id=? WHERE id=?",[$admin,$id]);
            return 0;
        }
        if ($action!=='approve' || $p['amount']<=0) throw new DomainException('Invalid payment.');
        $txn=trim(explode(' | ',$p['txn_id']??'')[0]);
        if ($txn==='') throw new DomainException('Transaction reference required.');
        $method=stripos(str_replace(' ','',$p['method']),'nayapay')!==false?'NayaPay':$p['method'];
        try {
            lfQuery($db,'INSERT INTO lf_deposit_refs(method,txn,payment_id) VALUES(?,?,?)',[$method,$txn,$id]);
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1]??0)===1062) throw new DomainException('Transaction already credited.');
            throw $e;
        }
        $legacy=lfQuery($db,"SELECT id FROM payments WHERE status='approved' AND SUBSTRING_INDEX(txn_id,' | ',1)=?
            AND (method=? OR (?='NayaPay' AND REPLACE(method,' ','') LIKE '%nayapay%')) LIMIT 1",[$txn,$method,$method])->fetchColumn();
        if ($legacy) throw new DomainException('Transaction already credited.');
        $bonus=0;
        if ($p['promo_id']) {
            $code=lfQuery($db,'SELECT code FROM promo_codes WHERE id=? FOR UPDATE',[$p['promo_id']])->fetchColumn();
            $promo=lfPromo($db,(string)$code,(float)$p['amount'],true);
            $bonus=$promo['bonus'];
            lfQuery($db,'UPDATE promo_codes SET current_uses=current_uses+1 WHERE id=?',[$promo['id']]);
        }
        lfQuery($db,"UPDATE payments SET status='approved', approved_at=NOW(),admin_id=?,bonus_amount=? WHERE id=? AND status='pending'",[$admin?:null,$bonus,$id]);
        $wallet=new Wallet($db);
        $wallet->addCredit($p['user_id'],$p['amount'],'deposit',$id,"Deposit #$id");
        if ($bonus>0) $wallet->addCredit($p['user_id'],$bonus,'bonus',$id,"Promo on deposit #$id");
        return $bonus;
    });
}

function lfClaim(PDO $db,int $uid,string $txn,float $amount,string $code): float {
    return lfAtomic($db,function() use($db,$uid,$txn,$amount,$code) {
        $item=lfQuery($db,"SELECT * FROM email_payments WHERE txn_id=? AND status='pending' FOR UPDATE",[$txn])->fetch();
        if (!$item || (float)$item['amount']!==$amount || $amount<=0) throw new DomainException('No matching pending payment.');
        $method=lfQuery($db,"SELECT min_amount,max_amount FROM payment_methods WHERE id=? AND is_active=1 AND is_auto=1 AND REPLACE(name,' ','') LIKE '%NayaPay%' FOR UPDATE",[$item['verified_method_id']])->fetch();
        if (!$method || $amount<$method['min_amount'] || ($method['max_amount']>0 && $amount>$method['max_amount'])) throw new DomainException('Check NayaPay availability and deposit limits.');
        $promo=$code!==''?lfPromo($db,$code,$amount,true)['id']:null;
        lfQuery($db,"INSERT INTO payments(user_id,method,amount,txn_id,status,gateway_ref,promo_id) VALUES(?,'NayaPay-Auto',?,?,'pending',?,?)",[$uid,$amount,$txn,'email_payment_id:'.$item['id'],$promo]);
        $id=(int)$db->lastInsertId();
        $bonus=lfDepositDecision($db,$id,0,'approve');
        lfQuery($db,"UPDATE email_payments SET status='claimed',claimed_by_user_id=?,claimed_at=NOW() WHERE id=? AND status='pending'",[$uid,$item['id']]);
        return $bonus;
    });
}
