<?php
if (!isset($manageRentals)) { http_response_code(404);exit; }
require_once __DIR__.'/helpers.php';
require_once __DIR__.'/iron_core.php';
require_once __DIR__.'/rentals.php';
if ($manageRentals) {
    requireAdmin();
    activateIronCore();
    if (!hasPermission('access_settings')) { http_response_code(403);exit; }
} else requireLogin();
$actor=(int)$_SESSION['user_id'];
$folder=$manageRentals?'panel':'user';
$here=$manageRentals?'rental_manager.php':'rent_panel.php';
$notice='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh the page and try again.');
        $action=(string)($_POST['action']??'');
        if ($manageRentals && $action==='pricing') lfRentalPricing($db,$_POST);
        elseif (!$manageRentals && $action==='reserve') lfReservePanel($db,$actor,$_POST);
        else lfRentalUpdate($db,$actor,(int)($_POST['id']??0),$action,$manageRentals);
        $_SESSION['lf_rental_success']='Changes saved.';
        header('Location: '.$here,true,303); exit;
    } catch (DomainException $e) { $notice=$e->getMessage(); }
    catch (Throwable $e) { $notice='Request could not be saved. Check your panel history before retrying.'; }
}
$rates=lfRentalRates($db);
$token=generateCsrfToken();
$where=$manageRentals?'':' WHERE user_id=?';
$args=$manageRentals?[]:[$actor];
$pages=max(1,(int)ceil(lfQuery($db,"SELECT COUNT(*) FROM panel_rentals".$where,$args)->fetchColumn()/15));
$pageNumber=min($pages,max(1,(int)($_GET['page']??1)));
$panels=lfQuery($db,'SELECT id,panel_type,domain,admin_user,currency,price_per_month,expiry_date,expiry_date>NOW() AS paid,status,lf_auto_renew
    FROM panel_rentals'.$where.' ORDER BY id DESC LIMIT 15 OFFSET '.(($pageNumber-1)*15),$args)->fetchAll(PDO::FETCH_ASSOC);
$history=[];
if ($panels) {
    $ids=implode(',',array_map('intval',array_column($panels,'id')));
    foreach ($db->query("SELECT rental_id,event,created_at FROM lf_rental_history WHERE rental_id IN ($ids) ORDER BY id DESC") as $event) $history[$event['rental_id']][]=$event;
}
include __DIR__.'/../'.$folder.'/_header.php';
?>
<main class="il-wrap il-dash il-rent">
<div class="il-topline"><div><span class="il-kicker">Panel rentals</span><h1 class="il-heading"><?=$manageRentals?'Plans and requests':'Rent a panel'?></h1></div>
<?php if (!$manageRentals):?><a class="il-light" href="wallet.php"><?=lfIcon('wallet',18)?> Wallet</a><?php endif;?></div>
<?php if ($notice):?><p class="il-panel" role="alert"><?=lfE($notice)?></p><?php elseif (isset($_SESSION['lf_rental_success'])):unset($_SESSION['lf_rental_success']);?><p class="il-kicker" role="status"><?=lfIcon('check')?> Changes saved</p><?php endif;?>
<?php if ($manageRentals):?>
<form method="post" class="il-panel il-form">
    <h2>Monthly pricing</h2><p class="il-note">These PKR amounts apply to new bookings. Existing panels keep their agreed rate. Connect the domain and send setup instructions before activating a request.</p>
    <input type="hidden" name="csrf_token" value="<?=$token?>">
    <div class="il-grid">
    <?php foreach (['Child','Rental'] as $type):?>
    <label><?=$type?> panel · PKR<input required type="number" name="<?=strtolower($type)?>_panel_price" step=".01" min=".01" max="99999999.99" value="<?=$rates[$type]?:''?>"></label>
    <?php endforeach;?></div>
    <label><input type="checkbox" name="rental_open" value="1" <?=$rates['open']?'checked':''?>> Accept new requests</label>
    <div><button class="il-action" name="action" value="pricing">Save pricing</button></div>
</form>
<?php elseif ($rates['open'] && $rates['Child']>0 && $rates['Rental']>0):?>
<form method="post" class="il-panel il-form">
    <input type="hidden" name="csrf_token" value="<?=$token?>">
    <h2>Choose your plan</h2>
    <div class="il-grid">
    <?php foreach (['Child'=>'A storefront connected to the parent panel.','Rental'=>'A separately managed panel for your domain.'] as $type=>$text):?>
    <label class="il-plan"><input type="radio" name="panel_type" value="<?=$type?>" <?=$type==='Child'?'checked':''?>>
    <?=$type?> panel <strong>PKR <?=number_format($rates[$type],2)?> / month</strong><small><?=$text?></small>
    <input type="hidden" name="quote[<?=$type?>]" value="<?=$rates[$type]?>"></label>
    <?php endforeach;?>
    </div>
    <div class="il-grid">
    <label>Domain<input name="domain" required autocomplete="off" maxlength="253" placeholder="yourdomain.com"></label>
    <label>Setup email<input type="email" name="admin_email" autocomplete="email" maxlength="100" required></label>
    <label>Panel currency<select name="currency"><?php foreach (getCurrencyList() as $k=>$v):?><option><?=lfE($k)?></option><?php endforeach;?></select></label>
    </div>
    <label><input type="checkbox" name="renew" value="1"> Auto-renew monthly from my wallet</label>
    <p class="il-note">The first month is charged now. Your billing period starts after manual domain setup and activation. Cancel a pending request for a wallet refund. Turn off renewal before the due date to end an active subscription.</p>
    <div><button class="il-action" name="action" value="reserve">Pay and request setup <?=lfIcon('arrow',17)?></button></div>
</form>
<?php else:?>
<section class="il-panel"><h2>New requests are paused</h2><p class="il-copy">Contact support about availability or a panel you already own.</p><a class="il-light" href="tickets.php">Contact support</a></section>
<?php endif;?>
<h2><?=$manageRentals?'All requests':'My panels'?></h2>
<?php if (!$panels):?><p class="il-panel il-empty">No requests yet.</p><?php endif;?>
<div class="il-grid">
<?php foreach ($panels as $p):
    $id=(int)$p['id'];$state=$p['status'];$options=[];
    if ($state==='Pending') {
        if ($manageRentals) $options['activate']='Confirm activation';
        $options['cancel']='Cancel and refund';
    }
    if ($manageRentals && in_array($state,['Active','Suspended'],true)) {
        if ($state==='Active') $options['suspend']='Suspend';
        elseif ($p['paid']) $options['resume']='Resume';
        $options['cancel']='Close panel';
    }
    if (!$manageRentals && $state==='Suspended' && !$p['paid'] && ($history[$id][0]['event']??'')==='Suspended for insufficient funds') $options['restart']='Pay and resume';
    if (!$manageRentals && in_array($state,['Active','Pending'],true)) $options[$p['lf_auto_renew']?'stop':'renew']=$p['lf_auto_renew']?'Stop renewal':'Enable renewal';
    ?>
    <section class="il-panel">
        <small class="il-kicker">#<?=$id?> · <?=lfE($p['panel_type'])?> · <?=lfE($state)?></small>
        <h3><?=lfE($p['domain'])?></h3>
        <p><?=lfE($p['admin_user'])?> · <?=lfE($p['currency'])?></p>
        <strong>PKR <?=number_format($p['price_per_month'],2)?> / month</strong>
        <p class="il-note">Renewal <?=$p['lf_auto_renew']?'on':'off'?><?=$p['expiry_date']?' · Period ends '.lfE($p['expiry_date']):''?></p>
        <?php if (isset($history[$id])):?><details><summary>Activity</summary>
            <?php foreach ($history[$id] as $event):?><p><?=lfE($event['created_at'])?> · <?=lfE($event['event'])?></p><?php endforeach;?>
        </details><?php endif;?>
        <?php if ($options):?><form class="il-actions" method="post" onsubmit="return confirm('Confirm this change for the selected panel?')">
        <input type="hidden" name="csrf_token" value="<?=$token?>"><input type="hidden" name="id" value="<?=$id?>">
        <?php foreach ($options as $key=>$label):?><button name="action" value="<?=$key?>" class="il-light"><?=$label?></button><?php endforeach;?>
        </form><?php endif;?>
    </section>
<?php endforeach;?></div>
<nav class="il-actions" aria-label="Pagination"><?php if ($pageNumber>1):?><a class="il-light" href="?page=<?=$pageNumber-1?>">Previous</a><?php endif;?>
<?php if ($pageNumber<$pages):?><a class="il-light" href="?page=<?=$pageNumber+1?>">Next</a><?php endif;?></nav>
</main>
<?php include __DIR__.'/../'.$folder.'/_footer.php';
