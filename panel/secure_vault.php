<?php
require_once __DIR__.'/_auth_check.php';
header('Cache-Control: no-store');
$feedback='';
$reveal=null;
$target=(int)($_GET['item']??0);
$search=mb_substr(trim((string)($_GET['search']??'')),0,100);
$item=$target?lfQuery($db,'SELECT id,title,username,category FROM admin_vault WHERE id=?',[$target])->fetch():null;
if ($target && !$item) {http_response_code(404);exit('Item unavailable.');}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf_token']??null)) throw new DomainException('Refresh the vault and try again.');
        $action=$_POST['action']??'';
        if ((int)($_POST['id']??0)!==$target) throw new DomainException('Reload the selected item.');
        lfOwnerConfirm($db);
        if ($action==='reveal' && $item) {
            $reveal=lfReveal((string)lfQuery($db,'SELECT secret_value FROM admin_vault WHERE id=?',[$target])->fetchColumn(),'vault:'.$target);
            logActivity('vault','Opened item #'.$target);
        } else {
            lfAtomic($db,function() use ($db,$target,$action) {
                $id=$target;
                if ($action==='delete' && $target) {
                    lfQuery($db,'DELETE FROM admin_vault WHERE id=?',[$target]);
                } elseif ($action==='save') {
                    $title=trim($_POST['title']??'');
                    $username=trim($_POST['username']??'');
                    $category=trim($_POST['category']??'')?:'General';
                    $secret=$_POST['secret_value']??'';
                    if (!$title || mb_strlen($title)>255 || mb_strlen($username)>255 || mb_strlen($category)>100 || (!$id && $secret===''))
                        throw new DomainException('Check the title, category and secret.');
                    if ($id) lfQuery($db,'UPDATE admin_vault SET title=?,username=?,category=? WHERE id=?',[$title,$username,$category,$id]);
                    else {
                        lfQuery($db,"INSERT INTO admin_vault (title,username,category,secret_value) VALUES(?,?,?,'')",[$title,$username,$category]);
                        $id=(int)$db->lastInsertId();
                    }
                    if ($secret!=='') lfQuery($db,'UPDATE admin_vault SET secret_value=? WHERE id=?',[lfProtect($secret,'vault:'.$id),$id]);
                } else throw new DomainException('Choose an item first.');
                logActivity('vault',$action.' item #'.$id);
            });
            $_SESSION['vault_notice']=$action==='delete'?'Item deleted.':'Item saved.';
            header('Location: secure_vault.php',true,303);exit;
        }
    } catch(Throwable $e) {
        $feedback=$e instanceof DomainException?$e->getMessage():'The vault could not complete this request.';
    }
}
$rows=lfQuery($db,'SELECT id,title,category,updated_at FROM admin_vault WHERE title LIKE ? OR category LIKE ? ORDER BY updated_at DESC,id DESC',['%'.$search.'%','%'.$search.'%'])->fetchAll();
include __DIR__.'/_header.php';
?>
<section class="il-wrap il-work-list lf-connect">
<div class="il-section-head"><h1 class="il-heading">Secure vault</h1><?=lfIcon('lock')?></div>
<?php if ($feedback): ?><p class="il-note-box" role="alert"><?=lfE($feedback)?></p>
<?php elseif (isset($_SESSION['vault_notice'])): ?><p class="il-note-box" role="status"><?=lfE($_SESSION['vault_notice'])?></p><?php unset($_SESSION['vault_notice']);endif; ?>
<?php if ($reveal!==null): ?>
<div class="il-panel il-form">
<label>Selected secret<textarea readonly id="vault-item" rows="3"><?=lfE($reveal)?></textarea></label>
<a href="secure_vault.php" class="il-light">Hide now</a>
</div>
<script>
const secretField=document.querySelector('#vault-item');
function clearSecret(){secretField.value='';secretField.textContent='';secretField.closest('div').hidden=true;}
window.addEventListener('pagehide',clearSecret);
window.setTimeout(clearSecret,30000);
</script>
<?php endif; ?>
<details class="il-panel" <?=($item || !$rows || $feedback)?'open':''?>>
<summary><?=$item?'Manage item':'Save a secret'?></summary>
<form method="post" class="il-form">
<input type="hidden" name="id" value="<?=$target?>"><input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
<label>Title<input name="title" required maxlength="255" value="<?=lfE($item['title']??'')?>"></label>
<label>Category<input name="category" maxlength="100" value="<?=lfE($item['category']??'General')?>"></label>
<label>Username<input name="username" maxlength="255" autocomplete="off" value="<?=lfE($item['username']??'')?>"></label>
<label>Secret<input type="password" name="secret_value" autocomplete="new-password" <?=$item?'':'required'?> placeholder="<?=$item?'Leave blank to keep the saved value':'Enter the value'?>"></label>
<?php lfOwnerFields(); ?>
<div class="il-buttons">
<button name="action" value="save" class="il-action">Save</button>
<?php if ($item): ?><button name="action" value="reveal" class="il-light">Show for 30 seconds</button>
<button name="action" value="delete" class="il-light" onclick="return confirm('Permanently remove this vault item?')">Delete</button>
<a class="il-light" href="secure_vault.php">Close</a><?php endif; ?>
</div></form></details>
<form method="get" class="il-panel il-form"><label>Title or category<input type="search" name="search" value="<?=lfE($search)?>"></label><button class="il-light">Search vault</button></form>
<?php if (!$rows): ?><p>No matching items.</p><?php endif; ?>
<?php foreach ($rows as $row): ?><a class="il-path" href="?item=<?=(int)$row['id']?>"><span class="il-badge"><?=lfIcon('lock')?></span>
<span><b><?=lfE($row['title'])?></b><small><?=lfE($row['category'])?> · <?=lfE($row['updated_at'])?></small></span><?=lfIcon('arrow')?></a><?php endforeach; ?>
</section>
<?php include __DIR__.'/_footer.php';
