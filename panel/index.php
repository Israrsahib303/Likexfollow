<?php
require_once __DIR__.'/../includes/helpers.php';
requireAdmin();
require_once __DIR__.'/../includes/insights.php';

function lfOverview(PDO $db): array {
    $tiles=[];
    $orders=[];
    if (hasPermission('view_orders')) {
        $totals=$db->query("SELECT COUNT(*) total,COALESCE(SUM(status='pending'),0) queued,
            COALESCE(SUM(status='pending' AND dispatch_state='review'),0) review,
            COALESCE(SUM(status='in_progress'),0) live FROM smm_orders")->fetch();
        $tiles[]=['All orders',$totals['total'],'smm_orders.php'];
        $tiles[]=['In progress',$totals['live'],'smm_orders.php?status=in_progress'];
        $tiles[]=['Pending',$totals['queued'],'smm_orders.php?status=pending'];
        $tiles[]=['Provider review',$totals['review'],'smm_orders.php?status=pending'];
        $orders=$db->query("SELECT id,COALESCE(NULLIF(service_name,''),'Service order') service,
            IF(dispatch_state='review' AND status='pending','Provider review',REPLACE(status,'_',' ')) state
            FROM smm_orders ORDER BY id DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
    }
    if (hasPermission('view_users')) $tiles[]=['Customers',$db->query('SELECT COUNT(*) FROM users WHERE is_admin=0')->fetchColumn(),'users.php'];
    if (hasPermission('add_balance')) {
        $tiles[]=['Pending deposits',$db->query("SELECT COUNT(*) FROM payments WHERE status='pending'")->fetchColumn(),'payments.php?filter=pending'];
        $tiles[]=['Net SMM revenue',formatCurrency($db->query("SELECT COALESCE(SUM(charge-COALESCE(refund_paid,0)),0) FROM smm_orders WHERE status IN ('completed','partial')")->fetchColumn()),'reports.php'];
    }
    if (hasPermission('manage_products')) $tiles[]=['Digital products',$db->query('SELECT COUNT(*) FROM products WHERE is_digital=1')->fetchColumn(),'downloads_manager.php'];
    if (hasPermission('access_settings')) {
        $newInquiries=$db->query("SELECT COUNT(*) FROM lf_inquiries WHERE state='new'")->fetchColumn();
        $tiles[]=['New inquiries',$newInquiries,'inbox.php'];
    }
    $data=['tiles'=>$tiles,'orders'=>$orders,'time'=>$db->query("SELECT DATE_FORMAT(NOW(),'%H:%i:%s')")->fetchColumn()];
    if (hasPermission('view_orders') && hasPermission('add_balance')) $data['series']=lfActivity($db,null,(int)($_GET['days']??7));
    return $data;
}
if (isset($_GET['refresh'])) {
    require_once __DIR__.'/../includes/iron_core.php';
    activateIronCore();
    header('Content-Type: application/json');
    header('Cache-Control: private, no-store');
    echo json_encode(lfOverview($db));
    exit;
}
include '_header.php';
$overview=lfOverview($db);
?>
<section class="lf-overview il-admin-overview">
    <header class="intro">
        <div><small><?=lfE(lfBrand()['site_name'])?> &nbsp; / &nbsp; ADMINISTRATION</small>
        <h1>Panel overview</h1>
        <div class="il-refresh"><span class="il-dot"></span><span id="il-updated" role="status">Updated <?=lfE($overview['time'])?></span>
        <button id="il-refresh" type="button">Refresh</button></div></div>
        <button class="il-light" data-find type="button"><?=lfIcon('search',18)?> Find a page <kbd>Ctrl K</kbd></button>
    </header>
    <div class="tiles" id="lf-tiles">
    <?php foreach ($overview['tiles'] as $i=>[$name,$value,$link]): ?>
        <a class="tile" href="<?=lfE($link)?>"><span><?=lfIcon(['layers','chart','clock','order','user','wallet','chart','bag','support'][$i]??'grid',18)?><?=lfE($name)?></span>
        <strong <?=is_numeric($value)?'data-count="'.(int)$value.'"':''?>><?=lfE($value)?></strong></a>
    <?php endforeach; ?>
    </div>
    <div class="il-split">
    <?php if (isset($overview['series'])) lfChart($overview['series']); ?>
    <?php if (hasPermission('view_orders')): ?>
    <section class="il-panel"><div class="il-section-head"><h2>Latest orders</h2><a href="smm_orders.php">View all</a></div>
        <div id="lf-orders">
        <?php foreach ($overview['orders'] as $o): ?>
            <div class="il-recent"><b>#<?=(int)$o['id']?> · <?=lfE($o['service'])?></b><span><?=lfE(ucfirst($o['state']))?></span></div>
        <?php endforeach; if (!$overview['orders']): ?><div class="il-empty"><span class="il-badge"><?=lfIcon('order')?></span><h3>No orders yet</h3><p>New orders will appear here.</p></div><?php endif;?>
        </div>
    </section>
    <?php endif; ?>
    </div>
    <section class="il-other"><h2>Quick links</h2><div class="il-grid">
    <?php if ($is_super_admin): ?>
        <a class="il-path" href="setup.php"><span class="il-badge"><?=lfIcon('shield')?></span><span><b>Setup &amp; updates</b></span><?=lfIcon('arrow',18)?></a>
    <?php endif; ?>
    <?php foreach ([['access_settings','Brand & appearance','theme_editor.php','spark'],['access_settings','Contact inbox','inbox.php','support'],['manage_services','Services','smm_services.php','layers'],['view_orders','Order management','smm_orders.php','order'],['manage_products','Digital store','products.php','bag'],['add_balance','Crypto orders','crypto_orders.php','wallet'],['manage_blogs','Articles','blog_manager.php','order']] as [$perm,$label,$url,$icon]): if (hasPermission($perm)): ?>
        <a class="il-path" href="<?=$url?>"><span class="il-badge"><?=lfIcon($icon)?></span><span><b><?=$label?></b></span><?=lfIcon('arrow',18)?></a>
    <?php endif; endforeach; ?>
    <a class="il-path" href="profile.php"><span class="il-badge"><?=lfIcon('user')?></span><span><b>My profile</b></span><?=lfIcon('arrow',18)?></a></div></section>
    <?php if (!isset($overview['series'])):?><script>document.getElementById('il-refresh').onclick=()=>location.reload();</script><?php endif; ?>
</section>
<?php include '_footer.php';
