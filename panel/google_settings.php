<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/iron_core.php';
requireAdmin();
activateIronCore();
if (!hasPermission('access_settings')) { http_response_code(403);exit; }
$feedback='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh this page before saving.');
        $enabled=isset($_POST['google_login']);
        $id=trim((string)($_POST['client_id']??''));
        $secret=trim((string)($_POST['client_secret']??''));
        $remove=isset($_POST['remove']);
        if ($remove) { $enabled=false; $id=''; $secret=''; }
        if ($id!=='' && !preg_match('/^[A-Za-z0-9._-]{1,230}\.apps\.googleusercontent\.com$/D',$id))
            throw new DomainException('Enter the full web application client ID.');
        if (!$remove && $secret==='' && $id===($GLOBALS['settings']['google_client_id']??'')) {
            $secret=lfReveal($GLOBALS['settings']['google_client_secret']??'','google:'.$id);
        }
        if (($enabled || $id!=='' || $secret!=='') && (!$id || !$secret || strlen($secret)>1024))
            throw new DomainException('Enter the matching client ID and secret together.');
        lfAtomic($db,function() use ($db,$id,$secret,$enabled) {
            foreach (['google_login'=>(int)$enabled,'google_client_id'=>$id,'google_client_secret'=>lfProtect($secret,'google:'.$id)] as $k=>$v)
                lfQuery($db,"INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)",[$k,$v]);
        });
        logActivity('settings',$enabled?'Google sign-in enabled':'Google sign-in disabled');
        $_SESSION['google_saved']=true;
        header('Location: google_settings.php',true,303);exit;
    } catch (Throwable $e) {
        $feedback=$e instanceof DomainException?$e->getMessage():'Could not update sign-in settings.';
    }
}
$id=$GLOBALS['settings']['google_client_id']??'';
$stored=!empty($GLOBALS['settings']['google_client_secret']);
$on=$stored && $id!=='' && ($GLOBALS['settings']['google_login']??'')==='1';
$callback=lfBase('google_callback.php');
include '_header.php';
?>
<section class="il-wrap il-work-list">
<div class="il-section-head"><h1 class="il-heading">Google sign-in</h1><?=lfIcon('shield',22)?></div>
<?php if ($feedback):?><p class="il-note-box" role="alert"><?=lfE($feedback)?></p>
<?php elseif (!empty($_SESSION['google_saved'])):unset($_SESSION['google_saved']);?><p class="il-note-box" role="status">Settings saved.</p><?php endif;?>
<div class="il-panel">
    <span class="il-kicker"><?=$on?'Enabled':'Off'?></span>
    <h2>Authorized redirect URI</h2>
    <p>Add this exact address to your web application client in Google Cloud. Review it again after a domain change.</p>
    <code style="overflow-wrap:anywhere;color:var(--il-tone)"><?=lfE($callback)?></code>
</div>
<form class="il-panel il-form" method="post">
    <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
    <label>Client ID<input name="client_id" value="<?=lfE($id)?>" autocomplete="off"></label>
    <label>Client secret<input type="password" name="client_secret" autocomplete="new-password" placeholder="<?=$stored?'Leave blank to keep the current secret':'Enter the client secret'?>"></label>
    <label><input type="checkbox" name="google_login" value="1" <?=$on?'checked':''?>> Show Google on customer sign-in and registration</label>
    <p class="il-note">Verify the connection by signing in from a separate browser. Staff with administrator access use the administrator sign-in page.</p>
    <div class="il-actions">
        <button class="il-action" type="submit">Save changes</button>
        <?php if ($stored):?><button class="il-light" name="remove" value="1" onclick="return confirm('Turn off Google sign-in and remove the saved credentials?')">Disconnect</button><?php endif;?>
    </div>
</form>
</section>
<?php include '_footer.php';
