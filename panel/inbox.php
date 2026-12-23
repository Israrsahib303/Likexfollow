<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/iron_core.php';
requireAdmin();
activateIronCore();
if (!hasPermission('access_settings')) { http_response_code(403);exit; }
$states=['new'=>'New','open'=>'In progress','closed'=>'Closed'];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $to=$_POST['state']??'';
    if (!verifyCsrfToken($_POST['csrf_token']??'') || !isset($states[$to])) { http_response_code(422); exit('Please refresh the inbox.'); }
    $id=(int)($_POST['id']??0);
    lfQuery($db,'UPDATE lf_inquiries SET state=? WHERE id=?',[$to,$id]);
    logActivity('contact',"Inquiry #$id changed to $to");
    header('Location: inbox.php?view='.$to,true,303);exit;
}
$view=isset($states[$_GET['view']??''])?$_GET['view']:'new';
$count=$db->query('SELECT state,COUNT(*) FROM lf_inquiries GROUP BY state')->fetchAll(PDO::FETCH_KEY_PAIR);
$pages=max(1,ceil(($count[$view]??0)/15));
$page=max(1,min((int)($_GET['page']??1),$pages));
$offset=(int)(($page-1)*15);
$rows=lfQuery($db,"SELECT * FROM lf_inquiries WHERE state=? ORDER BY id DESC LIMIT 15 OFFSET $offset",[$view])->fetchAll();
include '_header.php';
?>
<section class="lf-card"><small>Site content</small><h1>Contact inbox</h1>
<nav style="display:flex;flex-wrap:wrap;gap:15px"><?php foreach ($states as $key=>$label):?><a href="?view=<?=$key?>" style="<?=$key===$view?'text-decoration:underline':''?>"><?=$label?> (<?=(int)($count[$key]??0)?>)</a><?php endforeach;?></nav>
<?php if (!$rows):?><p>No inquiries in this folder.</p><?php endif;?>
<?php foreach ($rows as $r):?>
<article style="border-top:1px solid var(--il-rule);margin-top:25px;padding-top:24px">
<small>#<?=(int)$r['id']?> · <?=lfE($r['created_at'])?></small><h2><?=lfE($r['subject'])?></h2>
<b><?=lfE($r['name'])?></b> <a href="mailto:<?=lfE($r['email'])?>?subject=<?=rawurlencode('Re: '.$r['subject'])?>"><?=lfE($r['email'])?></a>
<p><?=nl2br(lfE($r['message']))?></p>
<form method="post"><input name="id" type="hidden" value="<?=(int)$r['id']?>"><input name="csrf_token" type="hidden" value="<?=generateCsrfToken()?>">
<label>Move to<select name="state"><?php foreach ($states as $key=>$label): if ($key===$view) continue;?><option value="<?=$key?>"><?=$label?></option><?php endforeach;?></select></label>
<button>Update status</button></form>
</article>
<?php endforeach;?>
<?php if ($page>1):?><a href="?view=<?=$view?>&page=<?=$page-1?>">Previous</a><?php endif;?>
<?php if ($page<$pages):?><a href="?view=<?=$view?>&page=<?=$page+1?>">Next</a><?php endif;?>
</section><?php include '_footer.php';
