<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/meta.php';
$uid=(int)($_SESSION['user_id']??0);
$rates=new RateBook($db,$uid);
$term=mb_substr(trim((string)($_GET['q']??'')),0,120);
$cat=mb_substr(trim((string)($_GET['category']??'')),0,255);
$from=' FROM smm_services s JOIN smm_providers p ON p.id=s.provider_id WHERE p.is_active=1 AND s.is_active=1 AND s.manually_deleted=0 AND s.owner_disabled=0';
$categories=$db->query('SELECT DISTINCT s.category'.$from.' ORDER BY s.category')->fetchAll(PDO::FETCH_COLUMN);
$args=[];
if ($cat!=='') { $from.=' AND s.category=?';$args[]=$cat; }
if ($term!=='') {
    $from.=' AND (s.name LIKE ? OR s.category LIKE ? OR s.id=?)';
    $args[]='%'.$term.'%';$args[]='%'.$term.'%';$args[]=(int)preg_replace('/^LXF-/i','',$term);
}
$total=(int)lfQuery($db,'SELECT COUNT(*)'.$from,$args)->fetchColumn();
$pages=max(1,ceil($total/24));
$page=(int)max(1,min((int)($_GET['page']??1),$pages));
$offset=($page-1)*24;
$services=lfQuery($db,'SELECT s.*'.$from." ORDER BY s.category,s.service_rate,s.id LIMIT 24 OFFSET $offset",$args);
lfStart($db);
?>
<main class="il-wrap il-page">
<small class="il-kicker">Catalog · <?=number_format($total)?> <?=($total===1?'service':'services')?></small>
<h1 class="il-heading">Find a service</h1>
<form class="il-filterbar" method="get">
<div class="il-searchbox"><?=lfIcon('search',18)?><input name="q" aria-label="Search by service, category or ID" type="search" value="<?=lfE($term)?>" placeholder="Search by name or ID"><button class="il-action" style="min-height:38px;padding:9px 14px">Search</button></div>
<select aria-label="Filter by category" name="category" onchange="this.form.submit()"><option value="">All categories</option>
<?php foreach ($categories as $name):?><option value="<?=lfE($name)?>" <?=$cat===$name?'selected':''?>><?=lfE($name)?></option><?php endforeach;?></select></form>
<?php if (!$total):?><section class="il-panel"><h2><?=$term!==''||$cat!==''?'No matching services':'The catalog is currently empty'?></h2>
<p class="il-copy">You can also request a quote directly.</p>
<div class="il-buttons"><?php if ($term!==''||$cat!==''):?><a href="services.php" class="il-light">Clear filters</a><?php endif;?><a class="il-action" href="contact.php">Contact me</a></div></section><?php endif;?>
<div class="il-grid">
<?php foreach ($services as $s): $pack=strcasecmp($s['service_type']??'','Package')===0;?>
<article class="il-panel il-service" data-enter>
<small class="il-kicker">#<?=(int)$s['id']?> · <?=lfE($s['category'])?></small>
<h2><?=lfE($s['name'])?></h2>
<p><?=$pack?'Single package':number_format($s['min']).' – '.number_format($s['max']).' units'?><?=$s['has_refill']?' · Refill available':''?><?=$s['has_cancel']?' · Cancellation request':''?></p>
<div class="il-price"><?=lfE(formatCurrency($rates->rate($s)))?> <small><?=$pack?'per package':'per 1,000'?></small></div>
<a class="il-light" href="service.php?id=<?=(int)$s['id']?>">View details <?=lfIcon('arrow',17)?></a>
</article>
<?php endforeach;?></div>
<?php if ($pages>1):?><nav class="il-pager"><?php foreach ([-1,0,1] as $step): $p=$page+$step; if ($p<1 || $p>$pages) continue; if (!$step):?><?=$page?> / <?=$pages?><?php else:?><a class="il-light" href="?<?=lfE(http_build_query(['q'=>$term,'category'=>$cat,'page'=>$p]))?>"><?=$step<0?'Previous':'Next'?></a><?php endif;endforeach;?></nav><?php endif;?>
</main><?php lfFinish();
