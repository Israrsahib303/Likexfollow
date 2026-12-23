<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/meta.php';
$slug=mb_substr(trim((string)($_GET['slug']??'')),0,255);
$legacy=basename($_SERVER['SCRIPT_NAME'])==='blog_view.php';
$row=lfQuery($db,$legacy
    ?"SELECT id,title,content,meta_desc AS summary,created_at FROM blogs WHERE slug=? AND status='published' LIMIT 1"
    :"SELECT id,title,content,meta_description AS summary,created_at,featured_image,meta_title FROM seo_blogs WHERE slug=? AND status=1 LIMIT 1",[$slug])->fetch();
if (!$row) {
    if ($legacy && lfQuery($db,'SELECT id FROM seo_blogs WHERE slug=? AND status=1',[$slug])->fetchColumn()) {
        header('Location: '.lfBase('blog_post.php?slug='.rawurlencode($slug)),true,301); exit;
    }
    http_response_code(404);
    lfStart($db,['title'=>'Article unavailable']);
    echo '<main class="il-wrap il-page"><h1 class="il-heading">Article unavailable</h1><a class="il-action" href="'.lfE(lfBase('blog.php')).'">All articles</a></main>';
    lfFinish();exit;
}
$table=$legacy?'blogs':'seo_blogs';
lfQuery($db,"UPDATE $table SET views=views+1 WHERE id=?",[$row['id']]);
$path=($legacy?'blog_view':'blog_post').'.php?slug='.rawurlencode($slug);
$meta=['path'=>$path,'title'=>($row['meta_title']??'')?:$row['title'],
    'description'=>$row['summary']?:mb_substr(html_entity_decode(strip_tags($row['content'])),0,170),
    'article'=>date('c',strtotime($row['created_at']))];
$file=basename($row['featured_image']??'');
if ($file!=='' && is_file(__DIR__.'/assets/img/blog/'.$file)) $meta['image']=lfBase('assets/img/blog/'.rawurlencode($file));
lfStart($db,$meta);
// Retain article formatting, never execute arbitrary markup from historical posts.
$prose=strip_tags($row['content'],'<p><br><strong><b><i><em><u><ul><ol><li><blockquote><h2><h3><h4><code><pre><hr>');
$prose=preg_replace('~<([a-z0-9]+)\b[^>]*>~i','<$1>',$prose);
?>
<main class="il-wrap il-page il-single"><a class="il-kicker" href="<?=lfE(lfBase('blog.php'))?>">Articles / <?=date('j M Y',strtotime($row['created_at']))?></a>
<h1 class="il-heading"><?=lfE($row['title'])?></h1>
<article class="il-panel il-article">
<?php if (!empty($meta['image'])):?><img src="<?=lfE($meta['image'])?>" alt="<?=lfE($row['title'])?>"><?php endif;?>
<?=$prose?></article><p><a class="il-light" href="<?=lfE(lfBase('blog.php'))?>">All articles</a></p></main>
<?php lfFinish();
