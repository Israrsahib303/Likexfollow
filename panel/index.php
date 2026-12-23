<?php
require_once __DIR__.'/../includes/helpers.php';
requireAdmin();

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
    return ['tiles'=>$tiles,'orders'=>$orders,'time'=>date('H:i:s')];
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
<section class="lf-overview">
    <header class="intro"><small><?=lfE(lfBrand()['site_name'])?> &nbsp; / &nbsp; ADMINISTRATION</small>
        <h1>Panel overview</h1><p id="lf-updated" role="status">Updated <?= $overview['time'] ?> · Refreshes every 30 seconds</p>
    </header>
    <div class="tiles" id="lf-tiles">
    <?php foreach ($overview['tiles'] as [$name,$value,$link]): ?>
        <a class="tile" href="<?=sanitize($link)?>"><span><?=sanitize($name)?></span><strong><?=sanitize((string)$value)?></strong></a>
    <?php endforeach; ?>
    </div>
    <?php if (hasPermission('view_orders')): ?>
    <div class="lf-card"><h2>Latest orders</h2>
        <div id="lf-orders">
        <?php foreach ($overview['orders'] as $o): ?>
            <div class="lf-item"><b>#<?=(int)$o['id']?> · <?=sanitize($o['service'])?></b><span><?=sanitize(ucfirst($o['state']))?></span></div>
        <?php endforeach; if (!$overview['orders']): ?><p>New orders will appear here.</p><?php endif;?>
        </div>
    </div>
    <?php endif; ?>
    <div class="lf-card"><h2>Quick links</h2>
    <?php foreach ([['manage_services','Services','smm_services.php'],['view_orders','Order management','smm_orders.php'],['manage_products','Digital store','products.php'],['add_balance','Crypto orders','crypto_orders.php'],['manage_blogs','Articles','blog_manager.php']] as [$perm,$label,$url]): if (hasPermission($perm)): ?>
        <a class="lf-item" href="<?=$url?>"><?=$label?><span>Open</span></a>
    <?php endif; endforeach; ?>
    <a class="lf-item" href="profile.php">My profile<span>Open</span></a></div>
</section>
<script>
setInterval(async ()=>{
    if(document.hidden) return;
    const label=document.getElementById('lf-updated');
    try {
        const r=await fetch('index.php?refresh=1',{cache:'no-store'});
        if(!r.ok) throw Error();
        const d=await r.json();
        const row=(tag,cls,txt)=>{const el=document.createElement(tag);el.className=cls;el.textContent=txt;return el};
        document.getElementById('lf-tiles').replaceChildren(...d.tiles.map(([name,value,link])=>{
            const a=row('a','tile',''); a.href=link; a.append(row('span','',name),row('strong','',value)); return a;
        }));
        const list=document.getElementById('lf-orders');
        if(list) list.replaceChildren(...(d.orders.length?d.orders.map(o=>{
            const div=row('div','lf-item','');
            div.append(row('b','','#'+o.id+' · '+o.service),row('span','',o.state));return div;
        }):[row('p','','New orders will appear here.')]));
        label.textContent='Updated '+d.time+' · Refreshes every 30 seconds';
    } catch {label.textContent='Refresh failed. Showing the last saved data.'}
},30000);
</script>
<?php include '_footer.php';
