<?php
require_once __DIR__.'/wallet.class.php';
function lfReviewExchange(PDO $db,int $id,string $action,string $reference,string $note): void {
    lfAtomic($db,function() use ($db,$id,$action,$reference,$note) {
        $order=lfQuery($db,"SELECT user_id,amount_pkr FROM crypto_orders WHERE id=? AND status='pending' FOR UPDATE",[$id])->fetch();
        if (!$order) throw new DomainException('This order is no longer pending.');
        if (mb_strlen($note)>500) throw new DomainException('Shorten the note.');
        if ($action==='approve' && trim($reference)!=='' && strlen($reference)<=190) {
            lfQuery($db,"UPDATE crypto_orders SET status='completed',trx_id=?,admin_note=? WHERE id=?",[$reference,$note,$id]);
        } elseif ($action==='cancel' && trim($note)!=='') {
            (new Wallet($db))->addCredit($order['user_id'],$order['amount_pkr'],'crypto_refund',$id,'Exchange order refund');
            lfQuery($db,"UPDATE crypto_orders SET status='cancelled',admin_note=? WHERE id=?",[$note,$id]);
        } else throw new DomainException('Enter the transaction reference for completion or a reason for cancellation.');
    });
}

