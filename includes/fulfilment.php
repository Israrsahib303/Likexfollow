<?php
require_once __DIR__.'/wallet.class.php';
require_once __DIR__.'/smm_api.class.php';

function lfRemote(PDO $db,int $id) {
    $p=lfQuery($db,'SELECT * FROM smm_providers WHERE id=? AND is_active=1',[$id])->fetch();
    if (!$p) throw new DomainException('Provider unavailable. Check the service mapping.');
    return new SmmApi($p['api_url'],$p['api_key']);
}

function lfOrder(PDO $db,int $id,bool $lock=false) {
    $order=lfQuery($db,'SELECT o.*,COALESCE(NULLIF(o.provider_id,0),s.provider_id) AS route,
        COALESCE(o.remote_service,s.service_id) AS remote_id,s.has_refill,s.has_cancel
        FROM smm_orders o JOIN smm_services s ON s.id=o.service_id WHERE o.id=?'.($lock?' FOR UPDATE':''),[$id])->fetch();
    if (!$order) throw new DomainException('Order not found.');
    return $order;
}

// $target is the cumulative refund, in paisa. Never pay the full amount twice.
function lfRefund(PDO $db,array $o,int $target): float {
    if ($o['refund_paid']===null && $o['status']==='partial') {
        throw new DomainException('Reconcile this legacy partial refund before making another payment.');
    }
    $paid=(int)round((float)$o['refund_paid']*100);
    $target=min((int)round($o['charge']*100),max(0,$target));
    if ($target>$paid) {
        (new Wallet($db))->addCredit($o['user_id'],($target-$paid)/100,'refund',$o['id'],'SMM refund #'.$o['id']);
    }
    return max($target,$paid)/100;
}

function lfSettle(PDO $db,int $id,array $data): string {
    return lfAtomic($db,function() use($db,$id,$data) {
        $o=lfOrder($db,$id,true);
        if ($o['status']!=='in_progress') return $o['status'];
        $state=str_replace([' ','-'],'_',strtolower(trim($data['status']??'')));
        $state=match($state) {
            'pending','waiting','processing','inprogress','in_progress'=>'in_progress',
            'complete','completed'=>'completed',
            'cancelled','canceled','refunded'=>'cancelled',
            'partial'=>'partial',default=>'unknown'
        };
        $qty=(int)$o['quantity']*(int)$o['runs'];
        $remains=filter_var($data['remains']??'invalid',FILTER_VALIDATE_INT);
        $start=filter_var($data['start_count']??'invalid',FILTER_VALIDATE_INT);
        if ($qty<1 || $state==='unknown' || ($state==='partial' && ($remains===false || $remains<=0 || $remains>$qty))) {
            lfQuery($db,"UPDATE smm_orders SET api_error='Check provider status and quantity', next_check_at=DATE_ADD(NOW(),INTERVAL 10 MINUTE) WHERE id=?",[$id]);
            return 'needs_review';
        }
        $paid=$o['refund_paid'];
        if ($state==='cancelled' || $state==='partial') {
            // A confirmed cancellation is a full reversal. Partial is proportional.
            if ($state==='cancelled') $remains=$qty;
            $paid=lfRefund($db,$o,(int)round(round($o['charge']*100)*$remains/$qty));
        }
        if ($state==='completed') $remains=0;
        lfQuery($db,"UPDATE smm_orders SET status=?, start_count=?, remains=?, refund_paid=?, api_error=NULL,
            next_check_at=DATE_ADD(NOW(), INTERVAL 2 MINUTE),completed_at=IF(?='completed',NOW(),completed_at) WHERE id=?",
            [$state,$start!==false && $start>=0?$start:$o['start_count'],
            $remains!==false && $remains>=0 && $remains<=$qty?$remains:$o['remains'],$paid,$state,$id]);
        return $state;
    });
}

// A lost reply can hide a successful purchase. Keep the claim until staff reconcile it.
function lfDispatch(PDO $db,int $id,?callable $factory=null): string {
    $o=lfOrder($db,$id);
    $provider=($factory??'lfRemote')($db,(int)$o['route']);
    $claimed=lfQuery($db,"UPDATE smm_orders SET dispatch_state='sending',provider_id=?,remote_service=?,api_error=NULL
        WHERE id=? AND status='pending' AND dispatch_state='ready' AND COALESCE(provider_order_id,'') IN ('','0')",[$o['route'],$o['remote_id'],$id]);
    if (!$claimed->rowCount()) return 'skipped';
    $drip=$o['runs']>1?['runs'=>$o['runs'],'interval'=>$o['interval_minutes']]:null;
    try {
        $reply=$provider->placeOrder($o['remote_id'],$o['link'],$o['quantity'],$drip,$o['comments']);
    } catch (Throwable $e) { $reply=[]; }
    return lfAtomic($db,function() use($db,$id,$reply) {
        $row=lfOrder($db,$id,true);
        if ($row['dispatch_state']!=='sending') throw new DomainException('Reconcile provider result.');
        $remote=$reply['provider_order_id']??null;
        if (!empty($reply['success']) && is_scalar($remote) && preg_match('/^[a-zA-Z0-9_.:-]{1,128}$/D',(string)$remote)) {
            lfQuery($db,"UPDATE smm_orders SET provider_order_id=?,dispatch_state='sent',status='in_progress',next_check_at=NOW() WHERE id=?",[$remote,$id]);
            return 'in_progress';
        }
        if (!empty($reply['rejected'])) {
            $paid=lfRefund($db,$row,(int)round($row['charge']*100));
            lfQuery($db,"UPDATE smm_orders SET status='cancelled',dispatch_state='rejected',refund_paid=?,api_error='Rejected by provider' WHERE id=?",[$paid,$id]);
            return 'cancelled';
        }
        lfQuery($db,"UPDATE smm_orders SET dispatch_state='review',api_error='Submission uncertain. Verify with provider before any retry.' WHERE id=?",[$id]);
        return 'needs_review';
    });
}

function lfPoll(PDO $db,int $id,?callable $factory=null): string {
    $o=lfOrder($db,$id);
    if ($o['status']!=='in_progress') return $o['status'];
    if (!$o['provider_order_id']) throw new DomainException('Missing provider order ID.');
    $reply=($factory??'lfRemote')($db,$o['route'])->getOrderStatus($o['provider_order_id']);
    if (empty($reply['success'])) throw new DomainException('Status unavailable. Retry later.');
    return lfSettle($db,$id,$reply['status_data']);
}

function lfAdminOrder(PDO $db,int $id,string $action, string $remote=''): string {
    if ($action==='resend_order') {
        $state=lfDispatch($db,$id);
        if ($state==='skipped') throw new DomainException('Already submitted or awaiting review. Not sent again.');
        return 'Order state: '.$state;
    }
    return lfAtomic($db,function() use($db,$id,$action,$remote) {
        $o=lfOrder($db,$id,true);
        if ($o['dispatch_state']==='sending') throw new DomainException('Waiting for provider response.');
        if (in_array($o['status'],['cancelled','refunded'],true)) throw new DomainException('Order already closed.');
        if ($action==='confirm_remote' && $o['dispatch_state']==='review' && preg_match('/^[A-Za-z0-9_.:-]{1,128}$/D',$remote)) {
            lfQuery($db,"UPDATE smm_orders SET status='in_progress',dispatch_state='sent',provider_order_id=?,api_error=NULL WHERE id=?",[$remote,$id]);
            return 'Provider order linked.';
        }
        if ($action==='refund_order') {
            $paid=lfRefund($db,$o,(int)round($o['charge']*100));
            lfQuery($db,"UPDATE smm_orders SET status='refunded',refund_paid=?,api_error=NULL WHERE id=?",[$paid,$id]);
            return 'Refund settled.';
        }
        if (!in_array($o['status'],['pending','in_progress'],true)) throw new DomainException('Order is already final.');
        if ($action==='cancel_no_refund') {
            lfQuery($db,"UPDATE smm_orders SET status='cancelled',api_error='Cancelled manually without refund' WHERE id=?",[$id]);
            return 'Cancelled without refund.';
        }
        if ($action==='force_complete') {
            lfQuery($db,"UPDATE smm_orders SET status='completed',remains=0,completed_at=NOW(),api_error=NULL WHERE id=?",[$id]);
            return 'Completed.';
        }
        throw new DomainException('Invalid order operation.');
    });
}

function lfAfterSale(PDO $db,int $uid,int $id,string $action,?callable $factory=null): array {
    [$o,$ref]=lfAtomic($db,function() use($db,$uid,$id,$action) {
        $o=lfOrder($db,$id,true);
        if ((int)$o['user_id']!==$uid || !$o['provider_order_id']) throw new DomainException('Order unavailable.');
        if ($action==='cancel' && $o['has_cancel'] && $o['status']==='in_progress') return [$o,null];
        if ($action!=='refill' || !$o['has_refill'] || $o['status']!=='completed') throw new DomainException('Action not available for this order.');
        $ready=$o['last_refill_request_at']??$o['completed_at']??$o['updated_at'];
        if (lfQuery($db,'SELECT DATE_ADD(?,INTERVAL 24 HOUR)>NOW()',[$ready])->fetchColumn()) throw new DomainException('Please allow 24 hours after completion or a refill.');
        $open=lfQuery($db,"SELECT id FROM refill_requests WHERE user_id=? AND order_id=? AND status IN ('Pending','Refilling')",[$uid,$id])->fetchColumn();
        if ($open) throw new DomainException('Refill already pending.');
        lfQuery($db,"INSERT INTO refill_requests(user_id,order_id,provider_id,api_order_id,status) VALUES(?,?,?,?,'Pending')",[$uid,$id,$o['route'],$o['provider_order_id']]);
        $ref=(int)$db->lastInsertId();
        lfQuery($db,'UPDATE smm_orders SET completed_at=COALESCE(completed_at,updated_at), last_refill_request_at=NOW() WHERE id=?',[$id]);
        return [$o,$ref];
    });
    try {
        $api=($factory??'lfRemote')($db,$o['route']);
        if ($action==='cancel') {
            $result=$api->cancelOrder($o['provider_order_id']);
            if (empty($result['success'])) throw new DomainException('Cancellation not confirmed.');
            return ['message'=>'Cancellation requested. Awaiting confirmation.','order'=>$id];
        }
        $response=$api->refillOrder($o['provider_order_id']);
    } catch (Throwable $e) {
        if (!$ref) throw $e;
        $response=[];
    }
    $remote=$response['refill_id']??null;
    $tracked=!empty($response['success']) && $remote && $remote!=='OK';
    lfQuery($db,'UPDATE refill_requests SET refill_type=?,status=?,api_response=? WHERE id=?',
        [$tracked?'api':'manual',$tracked?'Refilling':'Pending',json_encode(['refill'=>$remote]),$ref]);
    return ['refill'=>$ref,'message'=>$tracked?'Refill submitted.':'Refill queued for staff review.'];
}
