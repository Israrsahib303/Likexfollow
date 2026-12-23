<?php
require_once __DIR__.'/../includes/helpers.php';
requireAdmin();
if (!hasPermission('manage_site_seo') && !hasPermission('seo_full_access') && !hasPermission('manage_seo')) {http_response_code(403);exit;}
$pages=['index.php','about.php','faq.php','services.php','products.php','contact.php','blog.php','login.php','register.php','api-docs.php','terms.php'];
$page=$_POST['page']??$_GET['page']??'index.php';
if (!in_array($page,$pages,true)) $page='index.php';
$notice='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!verifyCsrfToken($_POST['csrf_token']??'')) exit('Refresh this page.');
    $url=$page==='index.php'?'/':'/'.$page;
    $id=lfQuery($db,'SELECT id FROM site_seo WHERE page_url=? OR page_name=? LIMIT 1',[$url,$page])->fetchColumn();
    $args=[trim($_POST['title']),trim($_POST['description']),trim($_POST['keywords'])];
    if ($id) lfQuery($db,'UPDATE site_seo SET meta_title=?,meta_description=?,meta_keywords=? WHERE id=?',[...$args,$id]);
    else lfQuery($db,'INSERT INTO site_seo(meta_title,meta_description,meta_keywords,page_name,page_url) VALUES (?,?,?,?,?)',[...$args,$page,$url]);
    $notice='Changes saved.';
}
$item=lfQuery($db,'SELECT * FROM site_seo WHERE page_url=? OR page_name=? LIMIT 1',[$page==='index.php'?'/':'/'.$page,$page])->fetch();
include '_header.php';
?>
<section class="lf-card"><h1>Page metadata</h1>
<form method="get"><label>Public page<select name="page" onchange="this.form.submit()">
<?php foreach ($pages as $p): ?><option <?= $p===$page?'selected':'' ?>><?=$p?></option><?php endforeach; ?>
</select></label></form>
<p role="status"><?=$notice?></p><form method="post">
<input type="hidden" name="page" value="<?=$page?>">
<input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
<label>Title<input maxlength="255" name="title" value="<?=sanitize($item['meta_title']??'')?>"></label>
<label>Description<textarea rows="4" name="description"><?=sanitize($item['meta_description']??'')?></textarea></label>
<label>Keywords<input name="keywords" value="<?=sanitize($item['meta_keywords']??'')?>"></label>
<button>Save changes</button></form><a href="../<?=$page?>">View page</a></section>
<?php include '_footer.php';
