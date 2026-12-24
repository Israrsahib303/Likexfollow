<?php
require_once __DIR__.'/_auth_check.php';
require_once __DIR__.'/../includes/backup.php';
header('Cache-Control: private, no-store');
$feedback='';
$active=($GLOBALS['settings']['maintenance_mode']??'0')==='1';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf_token']??null)) throw new DomainException('Refresh this page and try again.');
        if (($_POST['action']??'')==='maintenance') {
            $next=isset($_POST['maintenance_mode'])?'1':'0';
            lfQuery($db,"INSERT INTO settings(setting_key,setting_value) VALUES('maintenance_mode',?)
                ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)",[$next]);
            logActivity('maintenance',$next==='1'?'Enabled public maintenance page':'Disabled public maintenance page');
            $_SESSION['lf_maintenance_saved']=true;
            header('Location: system_controls.php',true,303);exit;
        }
        $scope=$_POST['scope']??'';
        if (($_POST['action']??'')!=='backup' || !in_array($scope,['database','full'],true)) throw new DomainException('Choose a backup type.');
        lfOwnerConfirm($db);
        $phrase=$_POST['archive_pass']??'';
        if ($phrase!==($_POST['confirm_pass']??null) || $phrase===$_POST['owner_password'] || $phrase===$_POST['access_code'])
            throw new DomainException('Confirm a separate password for this archive.');
        @set_time_limit(240);
        $temp=lfBackupDirectory();
        register_shutdown_function('lfDiscardBackup',$temp);
        $file=lfBackupArchive($db,$temp,$phrase,$scope==='full');
        logActivity('backup','Verified '.$scope.' archive');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="panel-'.$scope.'-'.gmdate('Ymd-His').'.zip"');
        header('Content-Length: '.filesize($file));
        session_write_close();
        readfile($file);exit;
    } catch (Throwable $e) {
        if (isset($temp)) lfDiscardBackup($temp);
        $feedback=$e instanceof DomainException?$e->getMessage():'Export stopped. Check temporary storage, permissions and server limits.';
        error_log('System controls '.get_class($e).' line '.$e->getLine());
    }
}
include __DIR__.'/_header.php';
?>
<section class="il-wrap il-work-list lf-connect">
<div class="il-section-head"><h1 class="il-heading">System controls</h1><?=lfIcon('shield')?></div>
<?php if ($feedback): ?><p role="alert" class="il-note-box"><?=lfE($feedback)?></p>
<?php elseif (!empty($_SESSION['lf_maintenance_saved'])): unset($_SESSION['lf_maintenance_saved']); ?><p role="status" class="il-note-box">Maintenance settings saved.</p><?php endif; ?>
<form method="post" class="il-panel il-form">
    <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
    <h2>Maintenance</h2>
    <label><input type="checkbox" name="maintenance_mode" <?=$active?'checked':''?>> Show the maintenance page to visitors</label>
    <p>Admin sign-in stays available. Pause scheduled jobs and external payment notifications separately before moving the database.</p>
    <button class="il-action" name="action" value="maintenance">Save maintenance settings</button>
</form>
<section class="il-panel" id="backup">
<h2>Encrypted backup</h2>
<p>Each file is encrypted with AES-256 and verified before download. Full backups include private configuration and keys. Store the archive and its password separately.</p>
<?php if (lfZipAvailable()): ?>
<form method="post" class="il-form">
    <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
    <input type="hidden" name="action" value="backup">
    <label>Include<select name="scope"><option value="database">Database only</option><option value="full" <?=($_GET['scope']??'')==='full'?'selected':''?>>Database and site files</option></select></label>
    <?php lfOwnerFields(); ?>
    <label>Archive password<input name="archive_pass" type="password" autocomplete="new-password" required minlength="14" maxlength="128"></label>
    <label>Confirm archive password<input name="confirm_pass" type="password" autocomplete="new-password" required minlength="14" maxlength="128"></label>
    <button class="il-action">Download verified ZIP <?=lfIcon('down',18)?></button>
</form>
<?php else: ?><p class="il-note-box">Enable PHP Zip with AES-256 support in your hosting account, then reload this page.</p><?php endif; ?>
</section>
<div class="il-buttons">
    <a class="il-light" href="site_seo.php">Page metadata</a>
    <a class="il-light" href="security.php">Sign-in settings</a>
    <a class="il-light" href="setup.php">Setup &amp; updates</a>
</div></section>
<?php include __DIR__.'/_footer.php';
