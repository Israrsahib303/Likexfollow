<?php
declare(strict_types=1);
require_once __DIR__.'/connections.php';
require_once __DIR__.'/deposits.php';

// The merchant adapter signs the exact bytes after confirming settlement.
// A callback identifies an existing deposit. It cannot choose a recipient or set the credited amount.
function lfPaymentEvent(PDO $db,int $methodId,string $body,string $stamp,string $signature): string {
    if ($methodId<1 || strlen($body)>8192 || !preg_match('/^\d{10}$/D',$stamp) || abs(time()-(int)$stamp)>300 ||
        !preg_match('/^[a-f0-9]{64}$/D',$signature)) throw new DomainException('Invalid confirmation.',401);
    return lfAtomic($db,function() use ($db,$methodId,$body,$stamp,$signature) {
        $method=lfQuery($db,"SELECT * FROM payment_methods WHERE id=? AND is_active=1 AND is_auto=0 FOR UPDATE",[$methodId])->fetch();
        if (empty($method['callback_secret'])) throw new DomainException('Invalid confirmation.',401);
        $key=lfReveal($method['callback_secret'],'receipt:'.$methodId);
        $expected=hash_hmac('sha256',$methodId.'.'.$stamp.'.'.$body,$key);
        if (!hash_equals($expected,$signature)) throw new DomainException('Invalid confirmation.',401);
        $data=json_decode($body,true,8);
        if (!is_array($data) || !is_string($data['event_id']??null) || !preg_match('/^[A-Za-z0-9_.:-]{6,96}$/D',$data['event_id'])
            || !is_int($data['deposit_id']??null) || $data['deposit_id']<1 || !is_string($data['txn_id']??null)
            || !is_int($data['amount_minor']??null) || $data['amount_minor']<1
            || ($data['currency']??null)!=='PKR' || ($data['status']??null)!=='settled') {
            throw new DomainException('Unsupported settlement.',422);
        }
        $digest=hash('sha256',$body);
        $previous=lfQuery($db,'SELECT digest FROM lf_callback_events WHERE method_id=? AND event_id=?',[$methodId,$data['event_id']])->fetchColumn();
        if ($previous) {
            if (hash_equals($previous,$digest)) return 'duplicate';
            throw new DomainException('Conflicting event.',409);
        }
        $payment=lfQuery($db,'SELECT * FROM payments WHERE id=? AND method_id=? FOR UPDATE',[$data['deposit_id'],$methodId])->fetch();
        if (!$payment || $payment['status']!=='pending' || !hash_equals((string)$payment['txn_id'],$data['txn_id'])
            || $data['amount_minor']!==(int)round((float)$payment['amount']*100)
            || $payment['amount']<$method['min_amount'] || ($method['max_amount']>0 && $payment['amount']>$method['max_amount'])) {
            throw new DomainException('No matching pending deposit.',409);
        }
        lfQuery($db,'INSERT INTO lf_callback_events(method_id,event_id,payment_id,digest) VALUES (?,?,?,?)',
            [$methodId,$data['event_id'],$payment['id'],$digest]);
        lfDepositDecision($db,(int)$payment['id'],0,'approve');
        lfQuery($db,'UPDATE payments SET gateway_ref=? WHERE id=?',['signed:'.$data['event_id'],$payment['id']]);
        return 'credited';
    });
}

function lfInboxReceipt(string $headers,string $text,string $sender,string $receiver): ?array {
    // Use only a mailbox whose inbound server strips forged Authentication-Results for its own ID.
    $sender=strtolower(trim($sender));
    $receiver=strtolower(trim($receiver));
    if (!filter_var($sender,FILTER_VALIDATE_EMAIL) || !lfNetworkHost($receiver) || strlen($headers)>65536 || strlen($text)>300000) return null;
    $domain=substr(strrchr($sender,'@'),1);
    $headers=preg_replace("/\r?\n[ \t]+/",' ',$headers);
    if (preg_match_all('/^From:[ \t]*(.+)$/mi',$headers,$from)!==1) return null;
    $from=trim($from[1][0]);
    if (preg_match('/^[^<>@]*<([^<>]+)>$/D',$from,$m)) $from=$m[1];
    if (!hash_equals($sender,strtolower($from))) return null;
    if (!preg_match('/^Authentication-Results:[ \t]*([^;\s]+)[ \t]*;(.+)$/im',$headers,$auth) ||
        strtolower($auth[1])!==$receiver) return null;
    $domain=preg_quote($domain,'/');
    foreach (['dkim'=>'header\.d','dmarc'=>'header\.from'] as $name=>$key) {
        if (!preg_match('/(?:^|;)\s*'.$name.'=pass\b[^;]*\b'.$key.'='.$domain.'(?=[\s;]|$)/i',$auth[2])) return null;
    }
    $body=html_entity_decode(strip_tags(preg_replace('~<[^>]+>~',' ',$text)),ENT_QUOTES|ENT_HTML5,'UTF-8');
    $body=preg_replace('/\s+/u',' ',$body)??'';
    if (preg_match_all('/\b(?:Transaction|Txn) ID\s*[:\-]?\s*([A-Za-z0-9][A-Za-z0-9_-]{5,99})(?=[\s.,;]|$)/i',$body,$refs)!==1 ||
        preg_match_all('/\b(?:Amount Received|You have received)\s*[:\-]?\s*(?:Rs\.?|PKR)\s*((?:[0-9]{1,3}(?:,[0-9]{3})+|[0-9]{1,8})(?:\.[0-9]{1,2})?)(?=\s|[.;,](?!\d)|$)/i',$body,$values)!==1) return null;
    $amount=str_replace(',','',$values[1][0]);
    if ((float)$amount<=0 || (float)$amount>99999999.99) return null;
    return [$refs[1][0],number_format((float)$amount,2,'.','')];
}
