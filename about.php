<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/meta.php';
$b=lfBrand();
lfStart($db);
?>
<main class="il-wrap"><section class="il-hero">
<div data-enter><small class="il-kicker">About</small>
<h1><?=lfE($b['show_owner']==='1'?$b['owner_name']:$b['site_name'])?></h1>
<p class="il-copy"><?=nl2br(lfE($b['show_owner']==='1'?$b['owner_bio']:$b['hero_text']))?></p>
<div class="il-buttons"><a class="il-action" href="contact.php">Get in touch <?=lfIcon('arrow',18)?></a><a class="il-light" href="services.php">View services</a></div></div>
<div class="il-art"><div class="il-orbit"><span></span></div>
<div class="il-portrait"><?php if ($b['show_owner']==='1' && $b['owner_image']):?><img src="<?=lfE(lfImage('owner_image'))?>" alt="<?=lfE($b['owner_name'])?>"><?php else:?><div class="il-monogram"><?=lfLogo()?></div><?php endif;?></div>
<a class="il-say" href="blog.php"><?=lfIcon('order',19)?> Articles</a></div>
</section></main>
<?php lfFinish();
