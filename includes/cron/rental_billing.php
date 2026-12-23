<?php
require_once __DIR__.'/runner.php';
lfRunJob($db,'rental_billing',function(PDO $db) {
    $ids=$db->query("SELECT id FROM panel_rentals WHERE status='Active' AND expiry_date<=NOW() ORDER BY expiry_date,id LIMIT 500")->fetchAll(PDO::FETCH_COLUMN);
    $failed=0;
    foreach ($ids as $id) {
        try {
            lfAtomic($db,function() use($db,$id) {
                $p=lfQuery($db,"SELECT * FROM panel_rentals WHERE id=? AND status='Active' AND expiry_date<=NOW() FOR UPDATE",[$id])->fetch();
                if (!$p) return;
                $ok=(new Wallet($db))->addDebit($p['user_id'],$p['price_per_month'],'renewal',$id,'Rental renewal '.$p['expiry_date']);
                if ($ok) {
                    lfQuery($db,"UPDATE panel_rentals SET expiry_date=DATE_ADD(GREATEST(NOW(),expiry_date),INTERVAL 1 MONTH) WHERE id=?",[$id]);
                } else {
                    lfQuery($db,"UPDATE panel_rentals SET status='Suspended' WHERE id=?",[$id]);
                }
            });
        } catch (Throwable $e) { ++$failed; }
    }
    return [count($ids),$failed];
});
