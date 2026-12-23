<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/meta.php';
$id=(int)($_GET['id']??0);
$s=lfQuery($db,'SELECT s.* FROM smm_services s JOIN smm_providers p ON p.id=s.provider_id WHERE s.id=? AND p.is_active=1 AND s.is_active=1 AND s.manually_deleted=0 AND s.owner_disabled=0',[$id])->fetch();
if (!$s) {
    http_response_code(404);
    lfStart($db,['title'=>'Service unavailable']);
    echo '<main class="il-page il-wrap"><h1 class="il-heading">Service unavailable</h1><a class="il-action" href="'.lfE(lfBase('services.php')).'">Browse services</a></main>';
    lfFinish();exit;
}
$rate=(new RateBook($db,(int)($_SESSION['user_id']??0)))->rate($s);
$pack=strcasecmp($s['service_type']??'','Package')===0;
$low=$pack?1:max(1,(int)$s['min']);
$high=$pack?1:(int)$s['max'];
$description=trim(strip_tags($s['description']??''));
$target='user/smm_order.php?service='.$id;
$currency=getSelectedCurrency();
lfStart($db,['title'=>$s['name'].' · '.lfBrand()['site_name'],'path'=>'service.php?id='.$id,
    'description'=>mb_substr($description?:$s['name'].' • '.$s['category'],0,170),
    'schema'=>['@type'=>'Service','serviceType'=>$s['category']]]);
?>
<main class="il-wrap il-page il-columns">
<section><a class="il-kicker" href="<?=lfE(lfBase('services.php'))?>">Services / <?=lfE($s['category'])?></a>
<h1 class="il-heading" style="overflow-wrap:anywhere"><?=lfE($s['name'])?></h1>
<p class="il-copy"><?=nl2br(lfE($description))?></p>
<a class="il-light" href="<?=lfE(lfBase('contact.php'))?>"><?=lfIcon('support',18)?> Ask about this service</a>
<?php if(isLoggedIn()):
$saved=(bool)lfQuery($db,'SELECT id FROM user_favorite_services WHERE user_id=? AND service_id=?',[$_SESSION['user_id'],$id])->fetchColumn();?>
<form method="post" action="<?=lfE(lfBase('user/favorites.php'))?>" style="margin-top:12px">
<input type="hidden" name="service" value="<?=$id?>"><input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
<button class="il-light" name="<?=$saved?'remove':'save'?>" value="1"><?=lfIcon('spark',18)?> <?=$saved?'Remove from saved':'Save service'?></button>
<a class="il-light" style="margin-top:8px" href="<?=lfE(lfBase('user/service_card.php?id='.$id))?>"><?=lfIcon('layers',18)?> Create card</a>
</form><?php endif;?>
</section>
<section class="il-panel">
<small class="il-kicker">Estimate · #<?=$id?></small>
<dl class="il-detail-list">
<div><dt><?=$pack?'Package price':'Per 1,000 units'?></dt><dd><?=lfE(formatCurrency($rate))?></dd></div>
<div><dt>Quantity</dt><dd><?=$pack?'1 package':number_format($low).' – '.number_format($high)?></dd></div>
<div><dt>Refill</dt><dd><?=$s['has_refill']?'Available':'Unavailable'?></dd></div>
<div><dt>Cancellation request</dt><dd><?=$s['has_cancel']?'Available':'Unavailable'?></dd></div>
<?php if (!$pack):?><div><dt><label for="il-estimate">Units</label></dt><dd><input class="il-num" style="width:130px" type="number" id="il-estimate" min="<?=$low?>" max="<?=$high?>" value="<?=$low?>"></dd></div><?php endif;?>
<div><dt>Total</dt><dd id="il-est-total" aria-live="polite"><?=lfE(formatCurrency(round($rate*($pack?1:$low/1000),2)))?></dd></div>
</dl>
<p class="il-copy" style="font-size:14px">You’ll confirm your final price in PKR before placing an order.</p>
<a id="il-order-link" class="il-action" href="<?=lfE(lfBase(isLoggedIn()?$target:'login.php?service='.$id))?>"><?=isLoggedIn()?'Open order form':'Sign in to order'?> <?=lfIcon('arrow',17)?></a>
</section></main>
<?php if (!$pack):?><script>
const q=document.getElementById('il-estimate'),dest=document.getElementById('il-order-link');
function estimate(){
 const ok=q.value!==''&&q.checkValidity();
 const amt=Math.round((q.valueAsNumber*<?=json_encode($rate)?>/1000+Number.EPSILON)*100)/100;
 document.getElementById('il-est-total').textContent=ok?<?=json_encode($currency['symbol'].' ')?>+(amt*<?=json_encode($currency['rate'])?>).toFixed(2):'Check quantity';
 const link=new URL(dest.href);
 if(ok)link.searchParams.set('quantity',q.value);else link.searchParams.delete('quantity');
 dest.href=link;dest.hidden=!ok;
}
q.addEventListener('input',estimate);estimate();
</script><?php endif;lfFinish();
