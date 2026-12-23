<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/insights.php';
requireLogin();
if (!isset($_GET['refresh']) && isset($_SESSION['lf_intent'])) {
    $intent=$_SESSION['lf_intent'];unset($_SESSION['lf_intent']);
    if ($intent['until']>=time() && isset($intent['product'])) redirect('../product_details.php?id='.(int)$intent['product']);
    if ($intent['until']>=time()) redirect('smm_order.php?'.http_build_query(['service'=>$intent['service'],'quantity'=>$intent['quantity']]));
}
$uid=(int)$_SESSION['user_id'];
try { $buyer=lfBuyerStats($db,$uid); }
catch (DomainException $e) { http_response_code(403); exit('Account unavailable.'); }
$activity=lfActivity($db,$uid,(int)($_GET['days']??7));
if (isset($_GET['refresh'])) {
    header('Content-Type: application/json');
    header('Cache-Control: private, no-store');
    echo json_encode(['buyer'=>$buyer,'series'=>$activity],JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
$links=lfBuyerLinks();
include '_header.php';
?>
<main class="il-wrap il-dash">
<div class="il-topline">
<div><small class="il-kicker">Your workspace</small>
<h1 class="il-heading">Welcome, <?=lfE(explode(' ',trim($buyer['name']))[0])?></h1></div>
<button class="il-light" data-find type="button"><?=lfIcon('search',18)?> Find a page <kbd>Ctrl K</kbd></button>
</div>
<section class="il-wallet" data-enter>
<div class="il-funds"><span><?=lfIcon('wallet',20)?> Available balance</span>
<strong data-stat="balance"><?=lfE($buyer['balance'])?></strong>
<div class="il-actions">
<a href="add-funds.php"><?=lfIcon('plus',17)?> Add funds</a><a href="wallet.php">Activity <?=lfIcon('arrow',17)?></a>
</div></div>
<div class="il-totals">
<?php foreach (['count'=>['All orders','all'],'active'=>['Active','active'],'completed'=>['Completed','completed']] as $k=>[$label,$state]):?>
<a href="smm_history.php?status=<?=$state?>"><b data-stat="<?=$k?>" data-count="<?=$buyer[$k]?>"><?=$buyer[$k]?></b><?=$label?></a>
<?php endforeach;?>
</div>
</section>
<nav class="il-quick" aria-label="Quick actions">
<?php foreach (['smm_order.php','smm_history.php','favorites.php','tickets.php'] as $file):[$icon,$title]=$links[$file];?>
<a class="il-path" href="<?=$file?>"><span class="il-badge"><?=lfIcon($icon,21)?></span><b><?=$title?></b></a>
<?php endforeach;?>
</nav>
<?php include __DIR__.'/flash_banner.php';?>
<div class="il-refresh"><span class="il-dot"></span><span id="il-updated" role="status">Updated <?=lfE($buyer['time'])?></span><button type="button" id="il-refresh">Refresh</button></div>
<div class="il-split">
<?php lfChart($activity,true); ?>
<section class="il-panel" data-enter><div class="il-section-head"><h2>Recent orders</h2><a href="smm_history.php">View all</a></div>
<div id="il-recent"><?php foreach ($buyer['orders'] as $o):?>
<a class="il-recent" href="smm_history.php?search=<?=$o['id']?>"><b>#<?=$o['id']?> · <?=lfE($o['name'])?></b><span><?=lfE($o['state'])?> · <?=lfE($o['amount'])?></span></a>
<?php endforeach; if (!$buyer['orders']):?><div class="il-empty"><span class="il-badge"><?=lfIcon('order')?></span><h3>No orders yet</h3><p>Choose a service and check your price before ordering.</p><a class="il-light" href="../services.php">Browse services</a></div><?php endif;?></div></section>
</div>
<section class="il-other"><div class="il-section-head"><h2>Explore your account</h2><button data-find type="button" class="il-light">All pages <?=lfIcon('arrow',16)?></button></div>
<div class="il-grid"><?php foreach (['sub_dashboard.php','downloads.php','tools.php','p2p_trading.php','api.php','rent_panel.php'] as $file):
 [$icon,$label,$caption]=$links[$file];?>
<a class="il-path" href="<?=$file?>"><span class="il-badge"><?=lfIcon($icon)?></span><span><b><?=$label?></b><small><?=$caption?></small></span><?=lfIcon('out',17)?></a>
<?php endforeach;?></div></section>
</main>
<?php include '_footer.php';
