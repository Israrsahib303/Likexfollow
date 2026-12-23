<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/meta.php';
$cat=mb_substr(trim((string)($_GET['cat']??'')),0,150);
$page=max(1,(int)($_GET['page']??1));
$cats=$db->query('SELECT DISTINCT c.name,c.slug FROM seo_blog_categories c JOIN seo_blogs b ON b.category_id=c.id WHERE b.status=1 ORDER BY c.name')->fetchAll();
$query="SELECT b.title,b.slug,b.meta_description AS summary,b.created_at,c.name AS category,'blog_post' AS route
          FROM seo_blogs b LEFT JOIN seo_blog_categories c ON c.id=b.category_id WHERE b.status=1";
$params=[];
if ($cat!=='') {
    $query.=' AND c.slug=?'; $params[]=$cat;
} else {
    $query.=" UNION ALL SELECT title,slug,meta_desc,created_at,'Archive','blog_view' FROM blogs old
        WHERE status='published' AND NOT EXISTS(SELECT 1 FROM seo_blogs current_blog WHERE current_blog.slug=old.slug AND current_blog.status=1)";
}
$max=max(1,(int)ceil(lfQuery($db,"SELECT COUNT(*) FROM ($query) AS posts",$params)->fetchColumn()/12));
$page=min($page,$max);
$offset=($page-1)*12;
$articles=lfQuery($db,$query." ORDER BY created_at DESC,slug LIMIT 12 OFFSET $offset",$params)->fetchAll();
lfStart($db);
?>
<main class="il-wrap il-page"><small class="il-kicker">From <?=lfE(lfBrand()['site_name'])?></small>
<h1 class="il-heading">Articles & updates</h1>
<?php if ($cats): ?><div class="il-buttons" style="margin:0 0 20px"><a class="<?=$cat===''?'il-action':'il-light'?>" href="blog.php">All topics</a>
<?php foreach ($cats as $c):?><a class="<?=$cat===$c['slug']?'il-action':'il-light'?>" href="?cat=<?=rawurlencode($c['slug'])?>"><?=lfE($c['name'])?></a><?php endforeach;?></div><?php endif;?>
<div class="il-grid">
<?php if (!$articles):?><section class="il-panel"><h2>No articles here yet</h2><a class="il-light" href="services.php">Explore services</a></section><?php endif;?>
<?php foreach ($articles as $a):?><article class="il-panel il-service" data-enter>
<small class="il-kicker"><?=lfE($a['category']?:'Article')?> · <?=date('j M Y',strtotime($a['created_at']))?></small>
<h2><?=lfE($a['title'])?></h2><p><?=lfE(mb_strimwidth(strip_tags($a['summary']??''),0,180,'…'))?></p>
<a style="margin-top:auto" class="il-light" href="<?=$a['route']?>.php?slug=<?=rawurlencode($a['slug'])?>">Read article <?=lfIcon('arrow',18)?></a>
</article><?php endforeach;?></div>
<?php if ($max>1):?><nav class="il-pager"><?php if ($page>1):?><a href="?cat=<?=rawurlencode($cat)?>&amp;page=<?=$page-1?>" class="il-light">Previous</a><?php endif;?>
<?=$page?> / <?=$max?>
<?php if ($page<$max):?><a href="?cat=<?=rawurlencode($cat)?>&amp;page=<?=$page+1?>" class="il-light">Next</a><?php endif;?></nav><?php endif;?></main>
<?php lfFinish();
