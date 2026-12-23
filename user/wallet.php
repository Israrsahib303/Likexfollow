<?php
require_once __DIR__.'/../includes/helpers.php';
requireLogin();
$uid=(int)$_SESSION['user_id'];
$type=in_array($_GET['type']??'',['credit','debit'],true)?$_GET['type']:'';
$q=mb_substr(trim((string)($_GET['q']??'')),0,90);
$sql=' FROM wallet_ledger WHERE user_id=?';
$args=[$uid];
if ($type!=='') { $sql.=' AND type=?'; $args[]=$type; }
if ($q!=='') { $sql.=' AND (note LIKE ? OR ref_type LIKE ? OR ref_id=?)';array_push($args,"%$q%","%$q%",(int)$q); }
$stats=lfQuery($db,"SELECT COUNT(*) AS total,SUM(IF(type='credit',amount,0)) AS credits,SUM(IF(type='debit',amount,0)) AS debits".$sql,$args)->fetch();
$pages=max(1,(int)ceil($stats['total']/25));
$page=max(1,min($pages,(int)($_GET['page']??1)));
$offset=($page-1)*25;
$export=isset($_GET['csv']);
$rows=lfQuery($db,"SELECT id,created_at,type,amount,ref_type,ref_id,note".$sql.' ORDER BY id DESC LIMIT '.($export?'10000':"25 OFFSET $offset"),$args);
if ($export) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="wallet-'.date('Y-m-d').'.csv"');
    header('Cache-Control: private, no-store');
    $f=fopen('php://output','wb');
    fputcsv($f,['ID','Date','Type','PKR','Reference type','Reference','Note'],',','"','');
    foreach ($rows as $r) {
        $values=[];
        foreach ($r as $cell) $values[]=preg_match('/^[\s]*[=+\-@]/u',(string)$cell)?"'".$cell:$cell;
        fputcsv($f,$values,',','"','');
    }
    fclose($f);exit;
}
include '_header.php';
?>
<main class="il-wrap il-work-list">
<div class="il-topline"><div><span class="il-kicker">Wallet activity</span><h1 class="il-heading"><?=lfE(formatCurrency($user_balance))?></h1></div>
<a class="il-action" href="add-funds.php"><?=lfIcon('plus',17)?> Add funds</a></div>
<form method="get" class="il-ledger-filter">
<input name="q" type="search" value="<?=lfE($q)?>" placeholder="Note or reference" aria-label="Search entries">
<select name="type" aria-label="Transaction type"><option value="">All transactions</option>
<?php foreach (['debit','credit'] as $k):?><option value="<?=$k?>" <?=$type===$k?'selected':''?>><?=ucfirst($k)?></option><?php endforeach;?></select>
<button class="il-action">Filter</button>
<button class="il-light" name="csv" value="1"><?=lfIcon('down',17)?> Export CSV</button>
</form>
<p class="il-note-box"><?=number_format($stats['total'])?> matches · Credits <?=lfE(formatCurrency($stats['credits']))?> · Debits <?=lfE(formatCurrency($stats['debits']))?></p>
<section class="il-panel">
<?php if (!$stats['total']):?><p>No matching entries.</p><?php endif;?>
<?php foreach ($rows as $r):?>
<div class="il-ledger-row"><div><b><?=lfE($r['note']?:ucfirst($r['ref_type']))?></b>
<small><?=lfE($r['created_at'])?> · <?=lfE($r['ref_type'])?> #<?=(int)$r['ref_id']?></small></div>
<strong class="il-<?=$r['type']?>"><?=$r['type']==='credit'?'+':'−'?><?=lfE(formatCurrency($r['amount']))?></strong></div>
<?php endforeach;?>
</section>
<nav class="il-section-head">
<?php foreach ([-1,0,1] as $step): $p=$page+$step; if ($p<1 || $p>$pages) continue; if (!$step):?>Page <?=$page?> of <?=$pages?><?php else:?><a class="il-light" href="?<?=lfE(http_build_query(['q'=>$q,'type'=>$type,'page'=>$p]))?>"><?=$step<0?'Previous':'Next'?></a><?php endif;endforeach;?>
</nav><p class="il-note">CSV exports include up to 10,000 matching entries in PKR. Historical entries may exclude opening balances.</p>
</main><?php include '_footer.php';
