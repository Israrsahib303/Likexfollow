<?php
require_once __DIR__.'/runner.php';
lfRunJob($db,'refill_sync',function($db) {
    $count=$errors=0;
    foreach ($db->query("SELECT * FROM refill_requests WHERE refill_type='api' AND status IN ('Refilling','Pending') ORDER BY id") as $r) {
        ++$count;
        $a=json_decode($r['api_response']??'',true);
        $remote=$a['refill']??$a['refill_id']??null;
        if (!$remote) {
            lfQuery($db,"UPDATE refill_requests SET refill_type='manual',status='Pending' WHERE id=?",[$r['id']]);
            ++$errors;
            continue;
        }
        try {
            $status=lfRemote($db,$r['provider_id'])->refillStatus($remote);
            if (!$status) { ++$errors; continue; }
            lfQuery($db,"UPDATE refill_requests SET status=? WHERE id=? AND status IN ('Pending','Refilling')",[$status,$r['id']]);
        } catch (Throwable $e) { ++$errors; }
    }
    return [$count,$errors];
});
