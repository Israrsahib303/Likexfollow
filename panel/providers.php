<?php
require_once __DIR__.'/_auth_check.php';
require_once __DIR__.'/../includes/smm_api.class.php';
$notice=$_SESSION['lf_provider_notice']??'';
unset($_SESSION['lf_provider_notice']);
$error='';
$editId=(int)($_GET['edit']??0);
$edit=null;
if ($editId) {
    $edit=lfQuery($db,"SELECT id,name,api_url,profit_margin,is_active FROM smm_providers WHERE id=? AND api_url<>'manual_internal'",[$editId])->fetch();
    if (!$edit) { http_response_code(404);exit('Provider not found.'); }
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf_token']??'')) throw new DomainException('Refresh the page and try again.');
        $id=(int)($_POST['id']??0);
        $action=$_POST['action']??'';
        if ($action==='balance') {
            $row=lfQuery($db,"SELECT * FROM smm_providers WHERE id=? AND api_url<>'manual_internal'",[$id])->fetch();
            if (!$row) throw new DomainException('Select a provider first.');
            $result=(new SmmApi($row['api_url'],$row['api_key']))->balance();
            if (!$result['success']) throw new DomainException('Could not verify the balance. Check the HTTPS endpoint and API key.');
            $currency=preg_match('/^[A-Z]{3}$/D',(string)$result['currency'])?$result['currency']:'provider units';
            $notice=$row['name'].' · '.number_format($result['balance'],4).' '.$currency.' available';
        } else {
            lfAtomic($db,function() use ($db,$action,$id) {
                $old=$id?lfQuery($db,'SELECT * FROM smm_providers WHERE id=? FOR UPDATE',[$id])->fetch():null;
                if ($id && (!$old || $old['api_url']==='manual_internal')) throw new DomainException('Choose a remote provider.');
                if ($action==='delete' && $id) {
                    if (lfQuery($db,'SELECT 1 FROM smm_services WHERE provider_id=? LIMIT 1',[$id])->fetchColumn()
                        || lfQuery($db,'SELECT 1 FROM smm_orders WHERE provider_id=? LIMIT 1',[$id])->fetchColumn()) {
                        throw new DomainException('This provider has linked services or orders. Disable it to preserve the history.');
                    }
                    lfQuery($db,'DELETE FROM smm_providers WHERE id=?',[$id]);
                } elseif ($action==='toggle' && $id) {
                    lfQuery($db,'UPDATE smm_providers SET is_active=1-is_active WHERE id=?',[$id]);
                } elseif ($action==='save') {
                    $name=trim($_POST['name']??'');
                    $url=trim($_POST['url']??'');
                    $key=trim($_POST['key']??'');
                    $margin=filter_var($_POST['margin']??'',FILTER_VALIDATE_INT);
                    if ($name==='' || mb_strlen($name)>100 || $margin===false || $margin<0 || $margin>10000)
                        throw new DomainException('Enter a name and a profit margin between 0 and 10,000%.');
                    lfProviderHost($url);
                    if ($key==='' && (!$old || $url!==$old['api_url'] || !$old['api_key']))
                        throw new DomainException('Enter an API key for this address.');
                    if ($old && $url!==$old['api_url'] && lfQuery($db,"SELECT 1 FROM smm_orders WHERE provider_id=? AND status IN ('pending','in_progress') LIMIT 1",[$id])->fetchColumn())
                        throw new DomainException('Finish or reconcile open orders before changing the endpoint.');
                    $sealed=$key!==''?lfProtect($key,'provider:'.$url):$old['api_key'];
                    $params=[$name,$url,$sealed,$margin,(int)isset($_POST['is_active'])];
                    if ($id) lfQuery($db,'UPDATE smm_providers SET name=?,api_url=?,api_key=?,profit_margin=?,is_active=? WHERE id=?',[...$params,$id]);
                    else lfQuery($db,'INSERT INTO smm_providers(name,api_url,api_key,profit_margin,is_active) VALUES(?,?,?,?,?)',$params);
                } else throw new DomainException('Unknown provider action.');
                logActivity('provider',$action.' provider #'.($id?:$db->lastInsertId()));
            });
            $notice=$action==='delete'?'Provider removed.':'Provider settings saved.';
        }
        $_SESSION['lf_provider_notice']=$notice;
        header('Location: providers.php',true,303);exit;
    } catch(Throwable $e) {
        $error=$e instanceof DomainException?$e->getMessage():'Could not update the provider. Check your database settings.';
    }
}
$providers=$db->query("SELECT p.id,p.name,p.api_url,p.profit_margin,p.is_active,
    (SELECT COUNT(*) FROM smm_services s WHERE s.provider_id=p.id) service_count FROM smm_providers p
    WHERE p.api_url<>'manual_internal' ORDER BY p.name,p.id")->fetchAll();
include __DIR__.'/_header.php';
?>
<section class="il-wrap il-work-list lf-connect">
<div class="il-section-head"><h1 class="il-heading">Providers</h1><a href="smm_services.php" class="il-light">Services <?=lfIcon('arrow',17)?></a></div>
<?php if ($error): ?><p role="alert" class="il-note-box"><?=lfE($error)?></p>
<?php elseif ($notice): ?><p role="status" class="il-note-box"><?=lfE($notice)?></p><?php endif; ?>
<details class="il-panel" <?=($edit || !$providers || $error)?'open':''?>>
    <summary><?=lfIcon('globe',21)?> <?=$edit?'Edit provider':'Connect a provider'?></summary>
    <form method="post" class="il-form">
        <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
        <input type="hidden" name="id" value="<?=(int)$editId?>">
        <label>Name<input name="name" required maxlength="100" value="<?=lfE($edit['name']??'')?>"></label>
        <label>HTTPS API address<input name="url" required type="url" maxlength="255" value="<?=lfE($edit['api_url']??'')?>" placeholder="https://provider.example/api/v2"></label>
        <label>API key<input type="password" name="key" autocomplete="new-password" <?=$edit?'':'required'?> placeholder="<?=$edit?'Leave blank to keep the saved key':'Enter your provider key'?>"></label>
        <label>Profit margin (%)<input name="margin" type="number" min="0" max="10000" required value="<?=(int)($edit['profit_margin']??50)?>"></label>
        <label><input type="checkbox" name="is_active" <?=($edit['is_active']??1)?'checked':''?>> Enable provider</label>
        <div class="il-buttons"><button class="il-action" name="action" value="save">Save provider</button>
        <?php if ($edit): ?><a class="il-light" href="providers.php">Cancel</a><?php endif; ?></div>
    </form>
</details>
<?php if (!$providers): ?><p>Connect your first provider, check its balance and import services from the Services page.</p><?php endif; ?>
<?php foreach ($providers as $provider): ?>
<article class="il-panel">
    <span class="il-kicker"><?=$provider['is_active']?'Enabled':'Disabled'?> · <?=(int)$provider['service_count']?> services</span>
    <h2><?=lfE($provider['name'])?></h2>
    <p><?=lfE($provider['api_url'])?> · <?=(int)$provider['profit_margin']?>% margin</p>
    <form method="post" class="il-buttons">
        <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
        <input type="hidden" name="id" value="<?=(int)$provider['id']?>">
        <button class="il-action" name="action" value="balance">Check balance</button>
        <a class="il-light" href="?edit=<?=(int)$provider['id']?>">Edit</a>
        <button class="il-light" name="action" value="toggle"><?=$provider['is_active']?'Disable':'Enable'?></button>
        <?php if (!$provider['service_count'] && !$provider['is_active']): ?>
        <button class="il-light" name="action" value="delete" onclick="return confirm('Remove this unused provider?')">Remove</button>
        <?php endif; ?>
    </form>
</article>
<?php endforeach; ?>
</section>
<?php include __DIR__.'/_footer.php';
