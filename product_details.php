<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/meta.php';
$id=(int)($_GET['id']??0);
$product=lfQuery($db,'SELECT id,name,description,is_digital,price,language,file_size FROM products WHERE id=? AND is_active=1',[$id])->fetch();
if (!$product) {
    http_response_code(404);
    lfStart($db,['title'=>'Product unavailable']);
    echo '<main class="il-wrap il-page"><h1 class="il-heading">Product unavailable</h1><a class="il-action" href="products.php">Back to store</a></main>';
    lfFinish();exit;
}
$options=lfQuery($db,'SELECT id,type,duration_months,price FROM product_variations WHERE product_id=? AND is_active=1 ORDER BY price,id',[$id])->fetchAll();
$rates=new RateBook($db,(int)($_SESSION['user_id']??0));
$desc=strip_tags($product['description']??'');
lfStart($db,['title'=>$product['name'].' · '.lfBrand()['site_name'],'path'=>'product_details.php?id='.$id,'description'=>mb_substr($desc,0,170)]);
?>
<main class="il-wrap il-page il-columns">
<section><a class="il-kicker" href="products.php">Digital store</a><h1 class="il-heading"><?=lfE($product['name'])?></h1>
<p class="il-copy"><?=nl2br(lfE($desc))?></p></section>
<section class="il-panel">
<?php if ($product['is_digital']):?>
<small class="il-kicker">Download · <?=lfE($product['language'])?> · <?=lfE($product['file_size'])?></small>
<h2><?=lfE(formatCurrency($product['price']))?></h2>
<?php if (isLoggedIn()):?>
<form method="post" action="user/downloads.php"><input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>"><input type="hidden" name="product_id" value="<?=$id?>">
<button type="submit" class="il-action" name="buy_product" value="1">Pay <?=lfE(formatCurrency($product['price']))?> from wallet</button></form>
<?php endif;?>
<?php else:?><small class="il-kicker">Available plans</small>
<dl class="il-detail-list">
<?php foreach ($options as $v):?><div><dt><?=lfE($v['type'])?> · <?=(int)$v['duration_months']?> mo</dt><dd><?=lfE(formatCurrency($rates->subscription($v['price'])))?></dd></div><?php endforeach;?>
</dl>
<?php if (!$options):?><p>No plans available at the moment.</p>
<?php elseif (isLoggedIn()):?><a class="il-action" href="user/checkout.php?product_id=<?=$id?>">Choose plan <?=lfIcon('arrow',18)?></a><?php endif;endif;?>
<?php if (!isLoggedIn()):?><a href="login.php?product=<?=$id?>" class="il-action">Sign in to continue</a><?php endif;?>
</section></main>
<?php lfFinish();
