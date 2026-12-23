<?php
require_once __DIR__.'/../includes/helpers.php';
requireAdmin();
require_once __DIR__.'/../includes/meta.php';
if (!hasPermission('manage_site_seo') && !hasPermission('seo_full_access') && !hasPermission('manage_seo')) {http_response_code(403);exit;}
$pages=array_keys(lfPages());
$page=$_POST['page']??$_GET['page']??'index.php';
if (!in_array($page,$pages,true)) $page='index.php';
$notice='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!verifyCsrfToken($_POST['csrf_token']??'')) exit('Refresh this page.');
    $url=$page==='index.php'?'/':'/'.$page;
    $id=lfMetaRow($db,$page)['id']??0;
    $args=[trim($_POST['title']),trim($_POST['description']),trim($_POST['keywords'])];
    if ($id) lfQuery($db,'UPDATE site_seo SET meta_title=?,meta_description=?,meta_keywords=? WHERE id=?',[...$args,$id]);
    else lfQuery($db,'INSERT INTO site_seo(meta_title,meta_description,meta_keywords,page_name,page_url) VALUES (?,?,?,?,?)',[...$args,$page,$url]);
    logActivity('metadata','Updated '.$page);
    header('Location: site_seo.php?saved=1&page='.rawurlencode($page),true,303);exit;
}
$item=lfMetaRow($db,$page);
if (isset($_GET['saved'])) $notice='Changes published. Open the page to see its new title and description.';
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
<div class="il-panel"><small>Search preview</small><p><?=lfE(lfBase($page))?></p><b id="meta-preview"></b><p id="desc-preview"></p></div>
<button>Save changes</button>
<script>
const metaForm=document.currentScript.closest('form');
function previewPage(){
 document.getElementById('meta-preview').textContent=metaForm.elements.title.value || 'Automatic title';
 document.getElementById('desc-preview').textContent=metaForm.elements.description.value || 'Automatic description';
}
metaForm.addEventListener('input',previewPage);previewPage();
</script></form><a href="../<?=$page?>">View page</a></section>
<?php include '_footer.php';
