<?php
require_once __DIR__.'/../includes/helpers.php';
requireLogin();
if (isset($_GET['svc'])) {
    header('Location: service_card.php?id='.(int)$_GET['svc'],true,302);
    exit;
}
$id=(int)($_GET['id']??0);
$uid=(int)$_SESSION['user_id'];
$kind=($_GET['kind']??'')==='subscription'?'subscription':'service';
if ($kind==='service') {
    $record=lfQuery($db,"SELECT o.id,COALESCE(NULLIF(o.service_name,''),s.name) AS label,o.charge AS total,o.refund_paid,o.status,o.quantity AS units,o.created_at
        FROM smm_orders o LEFT JOIN smm_services s ON s.id=o.service_id WHERE o.id=? AND o.user_id=?",[$id,$uid])->fetch(PDO::FETCH_ASSOC);
} else {
    $record=lfQuery($db,"SELECT o.id,p.name AS label,o.total_price AS total,NULL AS refund_paid,o.status,o.duration_months AS units,o.created_at
        FROM orders o JOIN products p ON o.product_id=p.id WHERE o.id=? AND o.user_id=?",[$id,$uid])->fetch(PDO::FETCH_ASSOC);
}
if (!$record) { http_response_code(404);exit('Order unavailable.'); }
header('Cache-Control: private, no-store');
include '_header.php';
$info=[
    'Order'=>ucfirst($kind).' #'.$id,
    'Date'=>$record['created_at'],
    'Status'=>ucfirst(str_replace('_',' ',$record['status'])),
    $kind==='service'?'Quantity':'Months'=>number_format($record['units']),
    'Order total'=>'PKR '.number_format($record['total'],2)
];
if ($record['refund_paid']!==null) {
    $info['Refund recorded']='PKR '.number_format($record['refund_paid'],2);
    $info['Net amount']='PKR '.number_format($record['total']-$record['refund_paid'],2);
}
?>
<main class="il-work-list il-wrap" style="max-width:570px">
    <a class="il-kicker" href="<?=$kind==='service'?'smm_history.php':'sub_orders.php'?>">Back to orders</a>
    <section id="il-receipt" class="il-panel" style="margin-block:18px;overflow-wrap:anywhere">
        <?=lfLogo()?>
        <h1 class="il-heading" style="font-size:29px"><?=lfE($record['label']?:'Order details')?></h1>
        <?php foreach ($info as $k=>$v):?><div class="il-ledger-row"><span><?=lfE($k)?></span><strong><?=lfE($v)?></strong></div><?php endforeach;?>
        <p class="il-note">This summary shows the order status at the time of export.</p>
    </section>
    <div class="il-actions">
        <button class="il-action" id="il-export"><?=lfIcon('down',18)?> Save PNG</button>
        <button class="il-light" type="button" onclick="window.print()">Print</button>
    </div>
</main>
<style>@media print{body *{visibility:hidden}#il-receipt,#il-receipt *{visibility:visible}#il-receipt{position:absolute;left:0;top:0;background:white!important;color:black!important;width:100%}}</style>
<script>
document.getElementById('il-export').addEventListener('click',async function(){
    const card=document.getElementById('il-receipt'),canvas=document.createElement('canvas'),ctx=canvas.getContext('2d');
    const props=getComputedStyle(document.documentElement),primary=props.getPropertyValue('--il-primary').trim();
    const name=<?=json_encode(lfBrand()['site_name'],JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE)?>;
    const rows=card.querySelectorAll('.il-ledger-row');
    ctx.font='bold 42px system-ui';
    const lines=[''];
    for(const c of card.querySelector('h1').textContent){
        if(ctx.measureText(lines.at(-1)+c).width>892)lines.push('');
        lines[lines.length-1]+=c;
    }
    canvas.width=1024;canvas.height=347+lines.length*58+rows.length*77;
    ctx.fillStyle='#ffffff';ctx.fillRect(0,0,1024,canvas.height);
    ctx.fillStyle=primary;ctx.fillRect(0,0,1024,166);
    const logo=card.querySelector('img');
    let left=64;
    if(logo && logo.complete && logo.naturalWidth>0){
        const w=Math.min(260,Math.round(74*logo.naturalWidth/logo.naturalHeight));
        ctx.fillStyle='white';ctx.fillRect(52,34,w+24,98);
        ctx.drawImage(logo,64,46,w,74);left+=w+32;
    }
    ctx.fillStyle='#ffffff';ctx.font='bold 34px system-ui';ctx.fillText(name,left,94,955-left);
    let y=248;ctx.fillStyle='#201634';ctx.font='bold 42px system-ui';
    for (const line of lines){ctx.fillText(line,64,y);y+=58;}
    for (const row of rows) {
        ctx.fillStyle='#665d79';ctx.font='29px system-ui';ctx.textAlign='left';ctx.fillText(row.children[0].innerText,64,y,328);
        ctx.fillStyle='#201634';ctx.font='bold 29px system-ui';ctx.textAlign='right';ctx.fillText(row.children[1].innerText,960,y,550);
        y+=77;
    }
    ctx.fillStyle='#665d79';ctx.textAlign='left';ctx.font='24px system-ui';
    ctx.fillText(card.querySelector('.il-note').textContent,64,y+23,896);
    const link=document.createElement('a');
    link.download='order-<?=$kind?>-<?=$id?>.png';link.href=canvas.toDataURL('image/png');link.click();
});
</script>
<?php include '_footer.php';

