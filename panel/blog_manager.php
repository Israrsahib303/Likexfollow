<?php
require_once __DIR__.'/../includes/helpers.php';
requireAdmin();
if (!hasPermission('manage_blogs') && !hasPermission('seo_full_access')) {http_response_code(403);exit;}
$id=(int)($_POST['id']??$_GET['edit']??0);
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!verifyCsrfToken($_POST['csrf_token']??'')) exit('Refresh this page.');
    $title=trim($_POST['title']??'');
    $slug=trim(strtolower(preg_replace('/[^a-zA-Z0-9-]+/','-',trim($_POST['slug']??''))),'-');
    $body=trim($_POST['content']??'');
    $live=isset($_POST['publish'])?1:0;
    $cat=(int)($_POST['category_id']??0);
    if (!$title || !$slug || !$body) $error='Enter a title, slug and article text.';
    else {
        try {
            $args=[$title,$slug,nl2br(sanitize($body)),$cat,$title,trim($_POST['summary']??''),$live];
            if ($id) lfQuery($db,'UPDATE seo_blogs SET title=?,slug=?,content=?,category_id=?,meta_title=?,meta_description=?,status=? WHERE id=?',[...$args,$id]);
            else lfQuery($db,'INSERT INTO seo_blogs(title,slug,content,category_id,meta_title,meta_description,status) VALUES(?,?,?,?,?,?,?)',$args);
            redirect('blog_manager.php?saved=1');
        } catch (PDOException $e) { $error='Cannot save. Check for a duplicate slug or a field that is too long.'; }
    }
}
$article=$id?lfQuery($db,'SELECT * FROM seo_blogs WHERE id=?',[$id])->fetch():[];
$articles=$db->query('SELECT id,title,slug,status FROM seo_blogs ORDER BY id DESC');
include '_header.php';
?>
<section class="lf-card"><h1>Blog manager</h1><p role="status"><?= $error?: (isset($_GET['saved'])?'Article saved.':'') ?></p>
<form method="post">
<input name="csrf_token" type="hidden" value="<?=generateCsrfToken()?>">
<input name="id" type="hidden" value="<?=$id?>">
<label>Title<input name="title" maxlength="255" required value="<?=sanitize($_POST['title']??$article['title']??'')?>"></label>
<label>URL slug<input name="slug" pattern="[a-z0-9-]+" maxlength="230" required value="<?=sanitize($_POST['slug']??$article['slug']??'')?>"></label>
<label>Category<select name="category_id"><?php foreach ($db->query('SELECT * FROM seo_blog_categories') as $c): ?>
<option value="<?=(int)$c['id']?>" <?=$c['id']==($article['category_id']??0)?'selected':''?>><?=sanitize($c['name'])?></option>
<?php endforeach; ?></select></label>
<label>Summary<textarea name="summary" maxlength="500"><?=sanitize($_POST['summary']??$article['meta_description']??'')?></textarea></label>
<label>Article text<textarea name="content" rows="10" required><?=sanitize($_POST['content']??html_entity_decode(strip_tags($article['content']??'')))?></textarea></label>
<p>Saving uses plain text and replaces previous rich formatting.</p>
<label><input type="checkbox" name="publish" <?=!empty($article['status'])?'checked':''?>> Publish on site</label>
<button>Save article</button></form><a href="blog_manager.php">New article</a>
<h2>Articles</h2>
<?php foreach ($articles as $a): ?><p><a href="?edit=<?=(int)$a['id']?>"><?=sanitize($a['title'])?></a> ·
<?php if ($a['status']): ?><a href="../blog_post.php?slug=<?=urlencode($a['slug'])?>">View</a><?php else: ?>Draft<?php endif; ?></p><?php endforeach; ?>
</section><?php include '_footer.php';
