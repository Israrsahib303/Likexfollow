<?php
require_once dirname(__DIR__).'/db.php';
require_once dirname(__DIR__).'/fulfilment.php';
if (PHP_SAPI!=='cli' && !(defined('LF_ADMIN_JOB') && LF_ADMIN_JOB===true)) { http_response_code(403); exit; }

function lfRunJob(PDO $db,string $job,callable $fn): void {
    $lock='lf.'.md5($db->query('SELECT DATABASE()')->fetchColumn()).'.'.$job;
    if (!lfQuery($db,'SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()) {
        echo "Already running.\n";
        return;
    }
    $status='failed';
    $detail='Run failed. Check job configuration.';
    try {
        lfQuery($db,"INSERT INTO lf_runs(job,started_at,result) VALUES (?,NOW(),'running') ON DUPLICATE KEY UPDATE result='running',started_at=NOW(),detail=NULL",[$job]);
        [$count,$errors]=$fn($db);
        $status=$errors?'warning':'ok';
        $detail="$count checked, $errors need attention.";
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log($job.' failed. '.get_class($e).' in '.basename($e->getFile()).' line '.$e->getLine());
    } finally {
        lfQuery($db,"UPDATE lf_runs SET result=?,detail=?,finished_at=NOW(),succeeded_at=IF(?='ok',NOW(),succeeded_at) WHERE job=?",[$status,$detail,$status,$job]);
        lfQuery($db,'SELECT RELEASE_LOCK(?)',[$lock]);
    }
    $dir=dirname(__DIR__,2).'/assets/logs';
    if (!is_dir($dir)) mkdir($dir,0750,true);
    $line=date('c')." $status $detail\n";
    file_put_contents("$dir/$job.log",$line,FILE_APPEND|LOCK_EX);
    echo $line;
}

function lfProcessOrders(PDO $db,bool $place): array {
    $count=$errors=0;
    // Never automatically resend a stale submission whose outcome is unknown.
    if ($place) {
        $errors+=$db->exec("UPDATE smm_orders SET dispatch_state='review',api_error='Verify submission with provider' WHERE status='pending' AND dispatch_state='sending' AND updated_at<DATE_SUB(NOW(),INTERVAL 10 MINUTE)");
    }
    $where=$place?"status='pending' AND dispatch_state='ready' AND COALESCE(provider_order_id,'') IN ('','0')":"status='in_progress'";
    $ids=$db->query("SELECT id FROM smm_orders WHERE $where AND (next_check_at IS NULL OR next_check_at<=NOW()) ORDER BY next_check_at,id LIMIT 50")->fetchAll(PDO::FETCH_COLUMN);
    $start=microtime(true);
    foreach ($ids as $id) {
        if (microtime(true)-$start>75) break;
        ++$count;
        try {
            $state=$place?lfDispatch($db,$id):lfPoll($db,$id);
            if ($state==='needs_review') ++$errors;
        } catch (Throwable $e) {
            ++$errors;
            lfQuery($db,"UPDATE smm_orders SET next_check_at=DATE_ADD(NOW(),INTERVAL 5 MINUTE),api_error='Check provider or mapping' WHERE id=? AND status IN ('pending','in_progress')",[$id]);
        }
    }
    return [$count,$errors];
}
