<?php
require_once __DIR__.'/../includes/helpers.php';
requireLogin();
$uid=(int)$_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) { http_response_code(422);exit('Please refresh the page.'); }
    $id=(int)($_POST['service']??0);
    if (isset($_POST['save'])) {
        lfQuery($db,'INSERT IGNORE INTO user_favorite_services(user_id,service_id)
            SELECT ?,s.id FROM smm_services s JOIN smm_providers p ON p.id=s.provider_id
            WHERE s.id=? AND s.is_active=1 AND s.owner_disabled=0 AND s.manually_deleted=0 AND p.is_active=1',[$uid,$id]);
    } elseif (isset($_POST['remove'])) {
        lfQuery($db,'DELETE FROM user_favorite_services WHERE user_id=? AND service_id=?',[$uid,$id]);
    }
    header('Location: favorites.php',true,303);exit;
}
$book=new RateBook($db,$uid);
$items=lfQuery($db,'SELECT s.*,p.is_active AS available FROM user_favorite_services f JOIN smm_services s ON s.id=f.service_id
    LEFT JOIN smm_providers p ON p.id=s.provider_id WHERE f.user_id=? ORDER BY f.id DESC',[$uid])->fetchAll();
include '_header.php';
?>
<main class="il-wrap il-work-list"><div class="il-section-head"><h1 class="il-heading">Saved services</h1>
<a class="il-light" href="../services.php">Browse catalog <?=lfIcon('arrow',16)?></a></div>
<?php if (!$items):?><section class="il-panel il-empty"><div class="il-badge"><?=lfIcon('spark')?></div><h3>Your shortlist is empty</h3><p>Open a service in the catalog and select Save service to keep it here.</p></section><?php endif;?>
<?php foreach ($items as $s): $available=$s['is_active'] && !$s['owner_disabled'] && !$s['manually_deleted'] && $s['available'];?>
<section class="il-panel">
<small class="il-kicker"><?=lfE($s['category'])?> · #<?=(int)$s['id']?></small><h2 style="overflow-wrap:anywhere"><?=lfE($s['name'])?></h2>
<p><?= $available?lfE(formatCurrency($book->rate($s))).(strcasecmp($s['service_type'],'Package')===0?' per package':' per 1,000'):'Currently unavailable'?></p>
<form class="il-actions" method="post">
<input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>"><input type="hidden" name="service" value="<?=(int)$s['id']?>">
<?php if ($available):?><a class="il-action" href="smm_order.php?service=<?=(int)$s['id']?>">New order <?=lfIcon('arrow',16)?></a><?php endif;?>
<button name="remove" value="1" class="il-light">Remove</button>
</form></section>
<?php endforeach;?></main>
<?php include '_footer.php';
