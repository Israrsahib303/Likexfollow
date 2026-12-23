<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/meta.php';
$term=mb_substr(trim((string)($_GET['q']??'')),0,100);
$type=in_array($_GET['type']??'',['download','subscription'],true)?$_GET['type']:'';
$filter=' WHERE p.is_active=1 AND p.name LIKE ?'.($type===''?'':($type==='download'?' AND p.is_digital=1':' AND p.is_digital=0'));
$args=['%'.$term.'%'];
$total=lfQuery($db,'SELECT COUNT(*) FROM products p'.$filter,$args)->fetchColumn();
$pages=max(1,(int)ceil($total/24));
$page=max(1,min((int)($_GET['page']??1),$pages));
$offset=($page-1)*24;
$items=lfQuery($db,"SELECT p.id,p.name,p.icon,p.price,p.description,p.is_digital,
    (SELECT MIN(price) FROM product_variations v WHERE v.product_id=p.id AND v.is_active=1) AS plan_price
    FROM products p $filter ORDER BY p.id DESC LIMIT 24 OFFSET $offset",$args)->fetchAll();
$rates=new RateBook($db,(int)($_SESSION['user_id']??0));
lfStart($db);
?>
<main class="il-wrap il-page"><small class="il-kicker">Store · <?=(int)$total?> results</small><h1 class="il-heading">Digital products</h1>
<form class="il-filterbar" method="get"><div class="il-searchbox"><?=lfIcon('search',18)?><input type="search" name="q" placeholder="Search products" aria-label="Product name" value="<?=lfE($term)?>"><button class="il-action" style="min-height:38px;padding:9px 14px">Search</button></div>
<select name="type" aria-label="Product type" onchange="this.form.submit()"><option value="">All products</option><option value="download" <?=$type==='download'?'selected':''?>>Downloads</option><option value="subscription" <?=$type==='subscription'?'selected':''?>>Subscriptions</option></select></form>
<div class="il-grid">
<?php if (!$items):?><section class="il-panel"><h2><?=$term!==''||$type!==''?'No matching products':'No products listed yet'?></h2>
<a class="il-light" href="<?=$term!==''||$type!==''?'products.php':'contact.php'?>"><?=$term!==''||$type!==''?'Clear filters':'Ask about a product'?></a></section><?php endif;?>
<?php foreach ($items as $item):
 $digital=(bool)$item['is_digital'];
 $price=$digital?$item['price']:($item['plan_price']===null?null:$rates->subscription($item['plan_price']));
 $icon=basename($item['icon']??'');
?>
<article class="il-panel il-service" data-enter>
<?php if ($icon && is_file(__DIR__.'/assets/img/'.$icon)):?><img width="54" height="54" loading="lazy" src="assets/img/<?=rawurlencode($icon)?>" style="object-fit:contain;border-radius:14px" alt="">
<?php else:?><span class="il-badge"><?=lfIcon($digital?'down':'bag')?></span><?php endif;?>
<small class="il-kicker"><?=$digital?'Download':'Subscription'?></small><h2><?=lfE($item['name'])?></h2>
<p><?=lfE(mb_strimwidth(strip_tags($item['description']??''),0,110,'…'))?></p>
<div class="il-price"><?=$price===null?'No active plans':($digital?'':'From ').lfE(formatCurrency($price))?></div>
<a href="product_details.php?id=<?=(int)$item['id']?>" class="il-light">View details <?=lfIcon('arrow',18)?></a>
</article><?php endforeach;?></div>
<?php if ($pages>1):?><nav class="il-pager"><?php foreach ([-1,0,1] as $step):$p=$page+$step;if($p<1||$p>$pages)continue;if(!$step):?><?=$page?> / <?=$pages?><?php else:?><a class="il-light" href="?<?=lfE(http_build_query(['q'=>$term,'type'=>$type,'page'=>$p]))?>"><?=$step<0?'Previous':'Next'?></a><?php endif;endforeach;?></nav><?php endif;?>
</main><?php lfFinish();
