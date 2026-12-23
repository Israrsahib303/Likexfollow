<?php
require_once __DIR__.'/runner.php';
require_once dirname(__DIR__).'/rentals.php';
lfRunJob($db,'rental_billing',function(PDO $db) {
    $ids=$db->query("SELECT id FROM panel_rentals WHERE status='Active' AND expiry_date<=NOW() ORDER BY expiry_date,id LIMIT 500")->fetchAll(PDO::FETCH_COLUMN);
    $failed=0;
    foreach ($ids as $id) {
        try {
            lfRenewPanel($db,(int)$id);
        } catch (Throwable $e) { ++$failed; }
    }
    return [count($ids),$failed];
});
