<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/history.php';
require_once __DIR__.'/../includes/fulfilment.php';
requireLogin();
$uid=(int)$_SESSION['user_id'];
header('Cache-Control: private, no-store');
if (!lfQuery($db,"SELECT id FROM users WHERE id=? AND status='active'",[$uid])->fetchColumn()) {
    http_response_code(403); exit('Account unavailable.');
}
$history=new OrderHistory($db,$uid,$_GET);
$page=max(1,(int)($_GET['page']??1));
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action'])) {
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh the page and try again.');
        $_SESSION['history_notice']=lfAfterSale($db,$uid,(int)($_POST['order_id']??0),(string)$_POST['action'])['message'];
    } catch (Throwable $e) {
        $_SESSION['history_notice']=$e instanceof DomainException?$e->getMessage():'Unable to confirm this request. Check with support.';
    }
    header('Location: '.$history->url($page),true,303);exit;
}
if (isset($_GET['csv'])) $history->export();
$partial=$_SERVER['REQUEST_METHOD']==='GET' && ($_GET['view']??'')==='orders';
$total=$history->count();
$pages=max(1,(int)ceil($total/20));
$page=min($page,$pages);
$orders=$history->orders($page);
$totals=$history->totals();
if (!$partial):
    include '_smm_header.php';
?>
<link rel="stylesheet" href="<?=lfE(lfAsset('assets/css/history.css'))?>">
<main class="il-wrap il-work-list il-history">
    <div class="il-section-head">
        <div><span class="il-kicker">Activity</span><h1 class="il-heading">My orders</h1></div>
        <a class="il-action" href="smm_order.php"><?=lfIcon('plus',16)?> New order</a>
    </div>
    <?php if (isset($_SESSION['history_notice'])):?>
        <div class="il-note-box" role="status"><?=lfE($_SESSION['history_notice'])?></div>
    <?php unset($_SESSION['history_notice']); endif;?>
    <form method="get" class="il-ledger-filter" role="search">
        <input name="search" type="search" maxlength="120" aria-label="Search orders" placeholder="Order ID, service or link" value="<?=lfE($history->term)?>">
        <select name="status" aria-label="Order status">
            <?php foreach (OrderHistory::STATES as $value=>$name):?>
                <option value="<?=$value?>" <?=$value===$history->status?'selected':''?>><?=$name?></option>
            <?php endforeach;?>
        </select>
        <button class="il-action"><?=lfIcon('search',16)?> Filter</button>
        <button class="il-light" name="csv" value="1" title="Download the latest 10,000 matching orders"><?=lfIcon('down',16)?> Export CSV</button>
    </form>
    <span id="history-sync" role="status"></span>
<?php endif;?>
    <section id="history-results" aria-label="Order results">
        <div class="il-panel oh-summary">
            <div><small>Net spend</small><strong><?=lfE(formatCurrency($totals['spent']))?></strong></div>
            <div><small>Active</small><strong><?=number_format($totals['active'])?></strong></div>
            <div><small>Completed</small><strong><?=number_format($totals['completed'])?></strong></div>
        </div>
        <div class="oh-line oh-summary-line">
            <span><?=number_format($total)?> <?=$total===1?'order':'orders'?></span>
            <?php if ($history->term!=='' || $history->status!=='all'):?><a href="smm_history.php">Clear filters</a><?php endif;?>
        </div>
        <?php if (!$orders):?>
            <div class="il-panel il-empty"><?=lfIcon('order',30)?>
                <h2><?=$history->term!=='' || $history->status!=='all'?'No matching orders':'No orders yet'?></h2>
                <a href="smm_order.php" class="il-light">Browse services <?=lfIcon('arrow',16)?></a>
            </div>
        <?php endif;?>
        <?php foreach ($orders as $o):
            $id=(int)$o['id'];
            $status=$o['status'];
            $runs=max(1,(int)$o['runs']);
            $quantity=(int)$o['quantity'];
            [$done,$left,$pct]=OrderHistory::progress($o);
            $label=OrderHistory::STATES[$status]??'Awaiting update';
            if ($status==='pending' && $o['dispatch_state']==='review') $label='Under review';
            $refill=$o['provider_order_id'] && $o['has_refill'] && $status==='completed';
            $cancel=$o['provider_order_id'] && $o['has_cancel'] && $status==='in_progress';
            $target=filter_var($o['link'],FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($o['link'],PHP_URL_SCHEME)),['http','https'],true);
        ?>
        <article class="il-panel oh-card" id="order-<?=$id?>">
            <div class="oh-line">
                <button type="button" data-copy="<?=$id?>" class="oh-id" aria-label="Copy order ID <?=$id?>">#<?=$id?> <?=lfIcon('copy',14)?></button>
                <span class="oh-state"><?=lfIcon($status==='completed'?'check':'clock',14)?> <?=lfE($label)?></span>
            </div>
            <div class="oh-line oh-title"><h2><?=lfE($o['title'])?></h2><strong><?=lfE(formatCurrency($o['charge']))?></strong></div>
            <div class="oh-line oh-caption">
                <span><?=number_format($quantity*$runs)?> units</span>
                <span><?=date('j M Y · g:i a',strtotime($o['created_at']))?></span>
            </div>
            <?php if ($runs>1):?><p>Drip feed · <?=$runs?> runs of <?=number_format($quantity)?> every <?=(int)$o['interval_minutes']?> minutes</p><?php endif;?>
            <?php if ($status!=='refunded' && $status!=='cancelled'):?>
                <?php if ($pct!==null):?>
                    <div class="oh-line oh-progress">
                        <progress value="<?=$pct?>" max="100" aria-label="Delivery progress"></progress><strong><?=$pct?>%</strong>
                    </div>
                    <div class="oh-numbers">
                        <div><small>Start count</small><strong><?=$status==='pending'?'—':number_format((int)$o['start_count'])?></strong></div>
                        <div><small>Delivered</small><strong><?=number_format($done)?></strong></div>
                        <div><small>Remaining</small><strong><?=number_format($left)?></strong></div>
                    </div>
                <?php else:?><p>Waiting for delivery counts from the provider.</p><?php endif;?>
            <?php endif;?>
            <?php if ((float)$o['refund_paid']>0):?><p class="il-note-box">Returned to wallet · <?=lfE(formatCurrency($o['refund_paid']))?></p><?php endif;?>
            <div class="oh-tools">
                <a href="share_card.php?id=<?=$id?>"><?=lfIcon('order',15)?> Receipt</a>
                <a href="tickets.php?order=<?=$id?>"><?=lfIcon('support',15)?> Support</a>
                <?php if ($target):?><a href="<?=lfE($o['link'])?>" target="_blank" rel="noopener noreferrer"><?=lfIcon('out',15)?> Target</a>
                <button type="button" data-copy="<?=lfE($o['link'])?>" aria-label="Copy target link"><?=lfIcon('copy',16)?></button><?php endif;?>
            </div>
            <?php if ($o['can_repeat'] || $cancel || $refill):?>
                <div class="oh-more">
                    <?php if ($o['can_repeat']):?>
                        <a class="il-action" href="smm_order.php?service=<?=(int)$o['service_id']?>&amp;quantity=<?=$quantity?>"><?=lfIcon('repeat',16)?> Order again</a>
                    <?php endif;?>
                    <?php if ($refill && $o['refilling']):?>
                        <a href="refills.php" class="il-light">Track refill</a>
                    <?php elseif ($refill || $cancel):?>
                        <form method="post" data-confirm="<?=$cancel?'Request order cancellation? A refund depends on provider confirmation.':'Send this refill request?'?>">
                            <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
                            <input type="hidden" name="order_id" value="<?=$id?>">
                            <input type="hidden" name="action" value="<?=$cancel?'cancel':'refill'?>">
                            <?php if ($refill && $o['wait_seconds']>0):?>
                                <button class="il-light" disabled data-wait="<?=(int)$o['wait_seconds']?>">Refill available in <?=ceil($o['wait_seconds']/60)?> min</button>
                            <?php else:?>
                                <button class="il-light"><?=$cancel?'Request cancellation':'Request refill'?></button>
                            <?php endif;?>
                        </form>
                    <?php endif;?>
                </div>
            <?php endif;?>
        </article>
        <?php endforeach;?>
        <?php if ($pages>1):?>
            <nav class="oh-line" aria-label="Order pages">
                <?php if ($page>1):?><a class="il-light" href="<?=lfE($history->url($page-1))?>">Back</a><?php endif;?>
                <span>Page <?=$page?> of <?=$pages?></span>
                <?php if ($page<$pages):?><a class="il-light" href="<?=lfE($history->url($page+1))?>">Next</a><?php endif;?>
            </nav>
        <?php endif;?>
    </section>
<?php if (!$partial):?>
</main>
<script src="<?=lfE(lfAsset('assets/js/history.js'))?>"></script>
<?php include '_smm_footer.php'; endif;
