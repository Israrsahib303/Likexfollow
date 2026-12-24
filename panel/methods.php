<?php
require_once __DIR__.'/_auth_check.php';
$icons=[''=>'Wallet','easypaisa.png'=>'Easypaisa','jazzcash.png'=>'JazzCash','nayapay.png'=>'NayaPay','sadapay.png'=>'SadaPay'];
$editId=(int)($_GET['edit']??0);
$edit=$editId?lfQuery($db,'SELECT * FROM payment_methods WHERE id=?',[$editId])->fetch():null;
if ($editId && !$edit) {http_response_code(404);exit('Payment method not found.');}
$notice=$_SESSION['lf_method_notice']??'';
unset($_SESSION['lf_method_notice']);
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf_token']??'')) throw new DomainException('Reload the form and try again.');
        $id=lfAtomic($db,function() use ($db,$icons,$editId) {
            $id=(int)($_POST['id']??0);
            $action=$_POST['action']??'';
            $old=$id?lfQuery($db,'SELECT * FROM payment_methods WHERE id=? FOR UPDATE',[$id])->fetch():null;
            if ($id && !$old) throw new DomainException('Method not found.');
            if ($action==='toggle' && $old) {
                lfQuery($db,'UPDATE payment_methods SET is_active=1-is_active WHERE id=?',[$id]);
            } elseif ($action==='delete' && $old && !$old['is_active']) {
                if (lfQuery($db,'SELECT id FROM payments WHERE method_id=? OR method=? LIMIT 1',[$id,$old['name']])->fetchColumn()
                    || lfQuery($db,'SELECT id FROM email_payments WHERE verified_method_id=? LIMIT 1',[$id])->fetchColumn()) {
                    throw new DomainException('Payment history is attached. Leave this method disabled.');
                }
                lfQuery($db,'DELETE FROM payment_methods WHERE id=?',[$id]);
            } elseif ($action==='save' && $id===$editId) {
                $data=[];
                foreach (['name'=>100,'account_name'=>255,'account_number'=>255,'note'=>1800,'icon_path'=>100,
                    'auto_mail_server'=>253,'auto_email_user'=>254,'mail_sender'=>254,'mail_auth_host'=>253] as $key=>$length) {
                    $data[$key]=trim($_POST[$key]??'');
                    if (mb_strlen($data[$key])>$length) throw new DomainException('A field exceeds the permitted length.');
                }
                if (!$data['name'] || !$data['account_name'] || !$data['account_number'] || !isset($icons[$data['icon_path']]))
                    throw new DomainException('Enter the method, account details and a valid icon.');
                if (lfQuery($db,'SELECT id FROM payment_methods WHERE name=? AND id<>? LIMIT 1',[$data['name'],$id])->fetchColumn())
                    throw new DomainException('Use a distinct method name.');
                foreach (['min_amount','max_amount'] as $key) {
                    $data[$key]=trim($_POST[$key]??'');
                    if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$data[$key])) throw new DomainException('Check the deposit limits in PKR.');
                }
                if ((float)$data['max_amount']>0 && (float)$data['max_amount']<(float)$data['min_amount'])
                    throw new DomainException('The maximum must cover the minimum deposit.');
                $data['is_active']=(int)isset($_POST['is_active']);
                $data['is_auto']=(int)isset($_POST['is_auto']);
                if ($old && ($old['name']!==$data['name'] || $old['account_number']!==$data['account_number'] || (int)$old['is_auto']!==$data['is_auto'])) {
                    if (lfQuery($db,"SELECT 1 FROM payments WHERE (method_id=? OR method=?) AND status='pending' LIMIT 1",[$id,$old['name']])->fetchColumn())
                        throw new DomainException('Reconcile pending payments before changing this account or method name.');
                    if ($old['name']!==$data['name'] && lfQuery($db,'SELECT 1 FROM payments WHERE method_id=? OR method=? LIMIT 1',[$id,$old['name']])->fetchColumn())
                        throw new DomainException('Leave the name on historical payments intact and create a new method.');
                }
                $data['auto_email_pass']='';
                if ($data['is_auto']) {
                    if (stripos(str_replace(' ','',$data['name']),'nayapay')===false || !lfNetworkHost($data['auto_mail_server'])
                        || !lfNetworkHost($data['mail_auth_host']) || !filter_var($data['mail_sender'],FILTER_VALIDATE_EMAIL)
                        || !filter_var($data['auto_email_user'],FILTER_VALIDATE_EMAIL)) {
                        throw new DomainException('NayaPay needs an IMAP host, mailbox, exact sender and trusted authentication server.');
                    }
                    $password=$_POST['auto_email_pass']??'';
                    $data['auto_email_pass']=$password!==''?lfProtect($password,lfInboxPurpose($data)):
                        ($old && lfInboxPurpose($data)===lfInboxPurpose($old)?$old['auto_email_pass']:'');
                    if (!$data['auto_email_pass']) throw new DomainException('Enter the app password for this mailbox.');
                }
                $hook=trim($_POST['callback_secret']??'');
                if ($hook!=='' && (strlen($hook)<32 || strlen($hook)>128 || !preg_match('/^[!-~]+$/D',$hook)))
                    throw new DomainException('Use a random signing secret of 32 to 128 printable characters.');
                if ($data['is_auto'] && $hook!=='') throw new DomainException('Select a single source for automatic payment verification.');
                if ($old) {
                    $sets=implode('=?,',array_keys($data)).'=?';
                    lfQuery($db,"UPDATE payment_methods SET $sets WHERE id=?",[...array_values($data),$id]);
                } else {
                    $keys=implode(',',array_keys($data));
                    $slots=implode(',',array_fill(0,count($data),'?'));
                    lfQuery($db,"INSERT INTO payment_methods ($keys) VALUES ($slots)",array_values($data));
                    $id=(int)$db->lastInsertId();
                }
                if ($hook!=='' || $data['is_auto'] || isset($_POST['disconnect']) || ($old && $old['account_number']!==$data['account_number'])) {
                    lfQuery($db,'UPDATE payment_methods SET callback_secret=? WHERE id=?',
                        [isset($_POST['disconnect'])?'':lfProtect($hook,'receipt:'.$id),$id]);
                }
            } else throw new DomainException('Check the selected method.');
            logActivity('payments',$action.' payment method #'.$id);
            return $id;
        });
        $_SESSION['lf_method_notice']='Payment settings saved.';
        header('Location: methods.php',true,303);exit;
    } catch(Throwable $e) {
        $error=$e instanceof DomainException?$e->getMessage():'Unable to save these payment settings.';
    }
}
$methods=$db->query("SELECT id,name,is_active,min_amount,max_amount,is_auto,COALESCE(callback_secret,'')<>'' AS signed_hook FROM payment_methods ORDER BY id")->fetchAll();
include __DIR__.'/_header.php';
?>
<section class="il-wrap il-work-list lf-connect">
<div class="il-section-head"><h1 class="il-heading">Payment methods</h1><a class="il-light" href="payments.php">Review deposits <?=lfIcon('arrow',16)?></a></div>
<?php if ($error): ?><p class="il-note-box" role="alert"><?=lfE($error)?></p>
<?php elseif ($notice): ?><p class="il-note-box" role="status"><?=lfE($notice)?></p><?php endif; ?>
<details class="il-panel" <?=($edit || !$methods || $error)?'open':''?>>
<summary><?=lfIcon('wallet',20)?> <?=$edit?'Edit payment method':'Add payment method'?></summary>
<form method="post" class="il-form">
    <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
    <input type="hidden" name="id" value="<?=$editId?>">
    <label>Method name<input name="name" required maxlength="100" list="knownMethods" value="<?=lfE($edit['name']??'')?>"></label>
    <datalist id="knownMethods"><?php foreach (['NayaPay','JazzCash','Easypaisa','SadaPay','Raast','Meezan Bank','Bank transfer','PayPal','Wise'] as $option): ?><option value="<?=lfE($option)?>"><?php endforeach; ?></datalist>
    <label>Icon<select name="icon_path"><?php foreach ($icons as $file=>$label): ?><option value="<?=$file?>" <?=($edit['icon_path']??'')===$file?'selected':''?>><?=$label?></option><?php endforeach; ?></select></label>
    <label>Account title<input name="account_name" required maxlength="255" value="<?=lfE($edit['account_name']??'')?>"></label>
    <label>Account number, IBAN or payment address<input name="account_number" required maxlength="255" value="<?=lfE($edit['account_number']??'')?>"></label>
    <label>Transfer instructions<textarea name="note" maxlength="1800"><?=lfE($edit['note']??'')?></textarea></label>
    <div class="lf-fields"><?php foreach (['min_amount'=>'Minimum PKR','max_amount'=>'Maximum PKR (0 for no cap)'] as $key=>$label): ?>
    <label><?=$label?><input type="number" min="0" step="0.01" name="<?=$key?>" value="<?=lfE($edit[$key]??'0')?>" required></label>
    <?php endforeach; ?></div>
    <label><input type="checkbox" name="is_active" <?=($edit['is_active']??1)?'checked':''?>> Show to customers</label>
    <p>Manual approval is the default. Verify the incoming transfer independently. For automation, configure one source below.</p>
    <details <?=!empty($edit['is_auto'])?'open':''?>>
        <summary>NayaPay inbox</summary><div class="il-form">
        <label><input type="checkbox" name="is_auto" <?=!empty($edit['is_auto'])?'checked':''?>> Enable NayaPay claims</label>
        <p>Use a dedicated mailbox. Your mail server must remove untrusted Authentication-Results headers. Verify its DKIM and DMARC results before enabling claims. Schedule check_email.php in hPanel.</p>
        <?php if (!extension_loaded('imap')): ?><p class="il-note-box">PHP IMAP is missing on this web server. Enable it for the scheduled job.</p><?php endif; ?>
        <?php foreach (['auto_mail_server'=>'IMAP hostname','auto_email_user'=>'Mailbox address','mail_sender'=>'Exact NayaPay sender address','mail_auth_host'=>'Trusted Authentication-Results server ID'] as $key=>$label): ?>
        <label><?=$label?><input name="<?=$key?>" autocomplete="off" value="<?=lfE($edit[$key]??'')?>"></label>
        <?php endforeach; ?>
        <label>Mailbox app password<input name="auto_email_pass" type="password" autocomplete="new-password" placeholder="Leave blank to keep the saved password"></label></div>
    </details>
    <details <?=!empty($edit['callback_secret'])?'open':''?>>
        <summary>Signed merchant confirmation</summary><div class="il-form">
        <p>Use a trusted server adapter that verifies your merchant's transaction before signing the deposit ID, transaction ID and amount. Use the request format in the installation guide. Enabling a method alone does not connect a merchant.</p>
        <label>Shared signing secret<input name="callback_secret" type="password" autocomplete="new-password" minlength="32" maxlength="128" placeholder="Leave blank to keep the saved secret"></label>
        <?php if (!empty($edit['callback_secret'])): ?><label><input type="checkbox" name="disconnect"> Disconnect signed confirmations</label><?php endif; ?></div>
    </details>
    <div class="il-buttons"><button class="il-action" name="action" value="save">Save method</button>
    <?php if ($edit): ?><a class="il-light" href="methods.php">Cancel</a><?php endif; ?></div>
</form></details>
<?php foreach ($methods as $method): ?>
<article class="il-panel">
<span class="il-kicker"><?=$method['is_active']?'Enabled':'Disabled'?> · <?=$method['is_auto']?'NayaPay inbox':($method['signed_hook']?'Signed confirmation':'Manual review')?></span>
<h2><?=lfE($method['name'])?></h2>
<p>PKR <?=number_format($method['min_amount'],2)?> to <?=$method['max_amount']>0?number_format($method['max_amount'],2):'no upper limit'?></p>
<?php if ($method['signed_hook']): ?><p>Webhook URL</p><code><?=lfE(lfBase('payment_webhook.php?method='.$method['id']))?></code><?php endif; ?>
<form class="il-buttons" method="post">
    <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
    <input type="hidden" name="id" value="<?=(int)$method['id']?>">
    <a href="?edit=<?=(int)$method['id']?>" class="il-light">Edit</a>
    <button class="il-action" name="action" value="toggle"><?=$method['is_active']?'Disable':'Enable'?></button>
    <?php if (!$method['is_active']): ?><button class="il-light" name="action" value="delete" onclick="return confirm('Delete this unused method?')">Remove</button><?php endif; ?>
</form>
</article>
<?php endforeach; ?>
</section>
<?php include __DIR__.'/_footer.php';
