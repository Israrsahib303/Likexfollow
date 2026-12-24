<?php
if (!is_file(__DIR__.'/includes/config.php') && !is_file(__DIR__.'/includes/access.php')) {
    header('Cache-Control: no-store');
    header('Location: install.php', true, 302);
    exit;
}
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/meta.php';
$b=lfBrand();
$summary=$db->query("SELECT COUNT(*) AS active, COUNT(DISTINCT s.category) AS groups_count
 FROM smm_services s JOIN smm_providers p ON p.id=s.provider_id
 WHERE s.is_active=1 AND p.is_active=1 AND s.manually_deleted=0 AND s.owner_disabled=0")->fetch();
$posts=$db->query("SELECT title,slug,created_at FROM seo_blogs WHERE status=1 ORDER BY created_at DESC,id DESC LIMIT 3")->fetchAll();
lfStart($db);
?>
<main class="il-wrap">
<section class="il-hero">
<div class="il-hello" data-enter>
<div class="il-kicker"><span class="il-dot"></span><?=lfE($b['show_owner']==='1'?$b['owner_name']:$b['site_name'])?> &nbsp; / &nbsp; DIGITAL SERVICES</div>
<h1><?php
$heading=preg_split('/,\s+/u',$b['hero_heading'],2);
echo lfE($heading[0]).(isset($heading[1])?', <em>'.lfE($heading[1]).'</em>':'');
?></h1>
<p class="il-copy"><?=lfE($b['hero_text'])?></p>
<div class="il-buttons">
<a class="il-action" href="services.php">Explore services <?=lfIcon('arrow',19)?></a>
<a class="il-light" href="<?=isLoggedIn()?'user/tickets.php':'register.php'?>"><?=isLoggedIn()?'Get support':'Create account'?></a>
</div>
</div>
<div class="il-art" aria-label="Professional services">
<div class="il-orbit"><span></span></div><div class="il-orbit il-orbit-b"><span></span></div>
<div class="il-portrait">
<?php if ($b['show_owner']==='1' && $b['owner_image']): ?>
<img src="<?=lfE(lfImage('owner_image'))?>" alt="<?=lfE($b['owner_name'])?>" fetchpriority="high">
<?php else: ?><div class="il-monogram"><?=lfLogo()?></div><?php endif; ?>
</div>
<span class="il-glyph"><?=lfIcon('spark',30)?></span>
<a class="il-chit" href="services.php"><span class="il-badge"><?=lfIcon('layers')?></span>
<span><?php if ($summary['active']): ?><b data-count="<?=(int)$summary['active']?>"><?=(int)$summary['active']?></b> <?=((int)$summary['active']===1?'service':'services')?><small>Available in the catalog</small>
<?php else: ?><b>Service catalog</b><small>Explore the latest options</small><?php endif;?></span><?=lfIcon('out',16)?></a>
<a class="il-say" href="contact.php"><?=lfIcon('support',19)?> Get in touch</a>
</div>
</section>
<section class="il-grid il-doors" aria-label="Quick links">
<?php foreach ([['layers','Service catalog','Prices and delivery options','services'],['bag','Digital store','Products and subscriptions','products'],['code','Developer API','Connect your own dashboard','api-docs']] as [$icon,$name,$about,$url]):?>
<a data-enter class="il-path" href="<?=$url?>.php"><span class="il-badge"><?=lfIcon($icon)?></span><span><b><?=$name?></b><small><?=$about?></small></span><?=lfIcon('out',18)?></a>
<?php endforeach; ?>
</section>
<section class="il-story" data-enter>
<div><small class="il-kicker">How it works</small><h2 class="il-heading">From a brief to an order.</h2><p class="il-copy">Have a question before you begin? Send me the details of your project.</p><a class="il-light" href="contact.php">Ask a question <?=lfIcon('send',17)?></a></div>
<ol class="il-steps">
<?php foreach ([['Choose a service','Read the description, quantity range and refill terms.'],['Confirm your budget','Check the total before you pay from your wallet.'],['Follow your order','See status updates and contact support with your order ID.']] as $n=>[$title,$detail]):?>
<li><span>0<?=$n+1?></span><div><b><?=$title?></b><p><?=$detail?></p></div></li>
<?php endforeach;?></ol>
</section>
<?php if ($posts):?><section data-enter><small class="il-kicker">From the blog</small><h2 class="il-heading">Latest articles</h2><div class="il-grid">
<?php foreach ($posts as $post):?><a class="il-path" href="blog_post.php?slug=<?=rawurlencode($post['slug'])?>"><span><b><?=lfE($post['title'])?></b><small><?=date('j M Y',strtotime($post['created_at']))?></small></span><?=lfIcon('arrow')?></a><?php endforeach;?>
</div></section><?php endif;?>
</main>
<?php lfFinish();
