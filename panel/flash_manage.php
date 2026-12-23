<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/iron_core.php';
require_once __DIR__.'/../includes/deals.php';
requireAdmin();
activateIronCore();
if (!hasPermission('manage_services') || !hasPermission('manage_products')) { http_response_code(403);exit; }
$problem='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh the page and try again.');
        $action=(string)($_POST['action']??'');
        $hours=(int)($_POST['hours']??0);
        $limit=(int)($_POST['limit']??0);
        $discount=(int)($_POST['discount']??0);
        if ($action==='end') {
            lfQuery($db,"UPDATE flash_sales SET status='expired' WHERE id=? AND status='active'",[(int)$_POST['id']]);
        } elseif ($action==='rotation') {
            if ($discount<1 || $discount>90 || $hours<1 || $hours>720 || $limit<1 || $limit>100000) throw new DomainException('Review the rotation settings.');
            lfAtomic($db,function() use ($db,$discount,$limit,$hours) {
                foreach (['lf_rotate'=>isset($_POST['enabled'])?'1':'0','lf_discount'=>$discount,'lf_quantity'=>$limit,'flash_deal_cycle'=>$hours] as $k=>$v) {
                    lfQuery($db,'INSERT INTO settings(setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)',[$k,$v]);
                }
            });
        } elseif ($action==='start') {
            [$type,$id]=array_pad(explode(':',(string)($_POST['item']??''),2),2,0);
            lfStartDeal($db,$type,(int)$id,$discount,$hours,$limit);
        } else throw new DomainException('Unrecognized action.');
        $_SESSION['lf_deal_notice']='Sale settings saved.';
        header('Location: flash_manage.php',true,303);exit;
    } catch (DomainException $e) { $problem=$e->getMessage(); }
    catch (Throwable $e) { $problem='Unable to save this sale. Please retry.'; }
}
$cfg=lfDealConfig($db);
$token=generateCsrfToken();
$term=mb_substr(trim((string)($_GET['q']??'')),0,80);
$q='%'.$term.'%';
$choices=lfQuery($db,"SELECT * FROM (
    SELECT CONCAT('smm:',s.id) AS code,CONCAT('Service #',s.id,' · ',s.name) AS label,s.service_rate AS rate
    FROM smm_services s JOIN smm_providers p ON p.id=s.provider_id WHERE p.is_active=1 AND s.is_active=1 AND s.owner_disabled=0
    AND s.manually_deleted=0 AND s.service_type IN ('Default','Package') AND (s.name LIKE ? OR s.category LIKE ? OR s.service_id=? OR s.id=?)
    UNION ALL SELECT CONCAT('download:',id),CONCAT('Download · ',name),price FROM products
    WHERE is_digital=1 AND is_active=1 AND COALESCE(download_link,'')<>'' AND name LIKE ?
    UNION ALL SELECT CONCAT('digital:',v.id),CONCAT('Plan · ',p.name,' · ',v.type,' · ',v.duration_months,' mo'),v.price FROM product_variations v JOIN products p ON v.product_id=p.id
    WHERE p.is_digital=0 AND p.is_active=1 AND v.is_active=1 AND v.duration_months>0 AND p.name LIKE ?) a ORDER BY label LIMIT 100",[$q,$q,$term,(int)$term,$q,$q])->fetchAll(PDO::FETCH_ASSOC);
$live=$db->query("SELECT id,item_name,end_time,discounted_price,claimed_count,max_claims FROM flash_sales WHERE status='active' AND end_time>NOW() ORDER BY id DESC LIMIT 1")->fetch();
$sales=$db->query("SELECT f.id,f.item_name,f.start_time,COUNT(o.id) AS claims,COALESCE(SUM(o.amount_paid),0) AS gross FROM
    (SELECT id,item_name,start_time FROM flash_sales ORDER BY id DESC LIMIT 15) f LEFT JOIN flash_orders o ON o.flash_id=f.id
    GROUP BY f.id,f.item_name,f.start_time ORDER BY f.id DESC")->fetchAll(PDO::FETCH_ASSOC);
include '_header.php';
?>
<main class="il-dash il-rent">
    <span class="il-kicker">Promotions</span><h1 class="il-heading">Flash deals</h1>
    <?php if ($problem):?><p role="alert" class="il-panel"><?=lfE($problem)?></p><?php endif;?>
    <?php if (isset($_SESSION['lf_deal_notice'])):unset($_SESSION['lf_deal_notice']);?><p role="status">Sale settings saved.</p><?php endif;?>
    <?php if ($live):?>
    <section class="il-panel">
        <div class="il-section-head"><h2><?=lfE($live['item_name'])?></h2><strong><?=lfE(formatCurrency($live['discounted_price']))?></strong></div>
        <p>Ends <?=lfE($live['end_time'])?> · <?=(int)$live['claimed_count']?> of <?=(int)$live['max_claims']?> claimed</p>
        <?php if (!lfLiveDeal($db)): ?><p role="alert">This offer is unavailable or sold out. Replace it to show a new offer.</p><?php endif;?>
        <form method="post"><input type="hidden" name="csrf_token" value="<?=$token?>"><input type="hidden" name="id" value="<?=(int)$live['id']?>"><button class="il-light" name="action" value="end">End this deal</button></form>
    </section>
    <?php endif;?>
    <form method="get" class="il-panel il-form">
        <label>Find a service, download or plan<input name="q" value="<?=lfE($term)?>" placeholder="Search by name, category, service or provider ID"></label>
        <div><button class="il-light">Search catalog <?=lfIcon('search',17)?></button></div>
    </form>
    <div class="il-split">
    <?php foreach (['start'=>'Launch a deal','rotation'=>'Automatic rotation'] as $key=>$title):?>
    <form class="il-panel il-form" method="post">
        <input type="hidden" name="csrf_token" value="<?=$token?>">
        <h2><?=$title?></h2>
        <?php if ($key==='start'):?>
        <label>Catalog item · PKR
        <select name="item" required>
            <option value="">Select one of <?=count($choices)?> matches</option>
            <?php foreach ($choices as $c):?><option value="<?=lfE($c['code'])?>"><?=lfE($c['label'])?> · <?=lfE($c['rate'])?></option><?php endforeach;?>
            <option value="random:0">Random eligible service</option>
        </select></label>
        <p class="il-note">Showing up to 100 matches. A new deal replaces the current one. Minimum sale price is recorded cost plus 5%.</p>
        <?php else:?>
        <label><input type="checkbox" name="enabled" value="1" <?=$cfg['lf_rotate']?'checked':''?>> Rotate eligible services</label>
        <p class="il-note">Schedule includes/cron/rotate_flash.php in hPanel. The job starts a deal when none is running. Ending a sale early allows the next job to replace it.</p>
        <?php endif;?>
        <label>Discount (%)<input name="discount" type="number" min="1" max="90" required value="<?=(int)$cfg['lf_discount']?>"></label>
        <label>Duration in hours<input name="hours" type="number" min="1" max="720" required value="<?=(int)$cfg['flash_deal_cycle']?>"></label>
        <label>Order limit<input name="limit" type="number" min="1" max="100000" required value="<?=(int)$cfg['lf_quantity']?>"></label>
        <button class="il-action" name="action" value="<?=$key?>"><?=$key==='start'?'Publish deal':'Save rotation'?></button>
    </form>
    <?php endforeach;?></div>
    <section class="il-panel">
    <h2>Recent deals</h2><p class="il-note">Gross sales before refunds · Last 15 offers</p>
    <?php if (!$sales):?><p>No sales have been published yet.</p><?php endif;?>
    <?php foreach ($sales as $sale):?><div class="il-recent"><b><?=lfE($sale['item_name'])?></b><span><?=lfE($sale['start_time'])?> · <?=(int)$sale['claims']?> orders · <?=lfE(formatCurrency($sale['gross']))?></span></div><?php endforeach;?>
    </section>
</main>
<?php include '_footer.php';

