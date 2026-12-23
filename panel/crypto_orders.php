<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/iron_core.php';
require_once __DIR__.'/../includes/exchange.php';
requireAdmin();
activateIronCore();
if (!hasPermission('add_balance')) { http_response_code(403);exit; }
$problem='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh the page and try again.');
        lfReviewExchange($db,(int)($_POST['id']??0),(string)($_POST['action']??''),trim((string)($_POST['reference']??'')),trim((string)($_POST['note']??'')));
        $_SESSION['lf_reviewed']='Order updated.';
        header('Location: crypto_orders.php',true,303);exit;
    } catch (DomainException $e) { $problem=$e->getMessage(); }
    catch (Throwable $e) { $problem='Could not save that decision. Verify the order before retrying.'; }
}
$filter=in_array($_GET['state']??'',['pending','cancelled','completed'],true)?$_GET['state']:'';
$search=mb_substr(trim((string)($_GET['q']??'')),0,100);
$where=" FROM crypto_orders o LEFT JOIN users u ON u.id=o.user_id LEFT JOIN crypto_exchanges e ON o.exchange_id=e.id
        WHERE (u.email LIKE ? OR o.id=? OR o.trx_id=?)".($filter?' AND o.status=?':'');
$args=['%'.$search.'%',(int)$search,$search];if ($filter) $args[]=$filter;
$pages=max(1,(int)ceil(lfQuery($db,'SELECT COUNT(*)'.$where,$args)->fetchColumn()/24));
$pg=min($pages,max(1,(int)($_GET['page']??1)));
$queue=lfQuery($db,'SELECT o.*,u.email,e.name AS method'.$where.' ORDER BY o.id DESC LIMIT 24 OFFSET '.(($pg-1)*24),$args)->fetchAll(PDO::FETCH_ASSOC);
$token=generateCsrfToken();
include '_header.php';
?>
<main class="il-dash il-rent il-work-list">
    <span class="il-kicker">Exchange desk</span><h1 class="il-heading">USDT orders</h1>
    <?php if ($problem):?><p class="il-panel" role="alert"><?=lfE($problem)?></p><?php endif;?>
    <?php if (isset($_SESSION['lf_reviewed'])):unset($_SESSION['lf_reviewed']);?><p role="status">Order updated.</p><?php endif;?>
    <form method="get" class="il-ledger-filter">
        <input type="search" name="q" value="<?=lfE($search)?>" placeholder="Email, reference or order ID" aria-label="Search orders">
        <select name="state" aria-label="Filter by status"><option value="">All statuses</option><?php foreach (['pending','completed','cancelled'] as $st):?><option value="<?=$st?>" <?=$st===$filter?'selected':''?>><?=ucfirst($st)?></option><?php endforeach;?></select>
        <button class="il-light">Filter</button>
    </form>
    <?php if (!$queue):?><p class="il-panel il-empty">No matching orders.</p><?php endif;?>
    <div class="il-grid" style="margin-block:20px">
    <?php foreach ($queue as $r):?>
        <section class="il-panel">
            <span class="il-kicker">#<?=(int)$r['id']?> · <?=lfE($r['status'])?></span>
            <h2><?=number_format($r['amount_usdt'],2)?> USDT</h2>
            <strong>PKR <?=number_format($r['amount_pkr'],2)?> · <?=lfE($r['method'])?></strong>
            <p class="il-note"><?=lfE($r['email'])?> · <?=lfE($r['created_at'])?></p>
            <p><?=lfE($r['wallet_address'])?></p>
            <?php if ($r['status']==='pending'):?>
                <details><summary>Review order</summary>
                <form method="post" class="il-form" onsubmit="return confirm('Confirm this decision? Only mark completed after transferring funds.')">
                    <input type="hidden" name="csrf_token" value="<?=$token?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>">
                    <label>Transaction reference<input name="reference" maxlength="190"></label>
                    <label>Note or cancellation reason<textarea name="note" maxlength="500"></textarea></label>
                    <button class="il-action" name="action" value="approve">Mark completed</button>
                    <button class="il-light" name="action" value="cancel">Cancel and refund</button>
                </form></details>
            <?php else:?><p><?=lfE($r['trx_id'])?></p><p class="il-note"><?=lfE($r['admin_note'])?></p><?php endif;?>
        </section>
    <?php endforeach;?></div>
    <nav class="il-actions" aria-label="Pagination">
    <?php foreach ([$pg-1=>'Previous',$pg+1=>'Next'] as $ix=>$text): if ($ix<1 || $ix>$pages) continue; ?>
        <a class="il-light" href="?<?=lfE(http_build_query(['q'=>$search,'state'=>$filter,'page'=>$ix]))?>"><?=$text?></a>
    <?php endforeach;?>
    </nav>
</main>
<?php include '_footer.php';

