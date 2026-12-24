<?php
declare(strict_types=1);
require_once __DIR__.'/_auth_check.php';
require_once __DIR__.'/../includes/upgrade.php';
header('Cache-Control: no-store');
if ($lfAccount['role'] !== 'admin') { http_response_code(403); exit; }

$installLock = __DIR__.'/../includes/access.php';
$locked = is_readable($installLock);
$revision = lfUpgradeRevision();
$current = hash_equals($revision, $GLOBALS['settings']['lf_schema_revision'] ?? '');
$feedback = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!is_string($_POST['csrf_token'] ?? null) || !verifyCsrfToken($_POST['csrf_token'])) {
            throw new DomainException('Refresh this page before starting an update.');
        }
        if (!$locked || $current || ($_POST['revision'] ?? null) !== $revision) {
            throw new DomainException('The update state has changed. Reload the page.');
        }
        if (($_POST['backup'] ?? null) !== '1') throw new DomainException('Back up this site and pause orders and scheduled jobs first.');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $failed = lfQuery($db, 'SELECT COUNT(*) FROM login_attempts WHERE ip_address=? AND attempt_time>NOW()-INTERVAL 15 MINUTE', [$ip])->fetchColumn();
        if ($failed >= 8) throw new DomainException('Too many attempts. Try again in 15 minutes.');
        $passwordHash = lfQuery($db, "SELECT password_hash FROM users WHERE id=? AND role='admin' AND status='active'", [$_SESSION['user_id']])->fetchColumn();
        if (!is_string($_POST['password'] ?? null) || !is_string($_POST['code'] ?? null)
            || !$passwordHash || !password_verify($_POST['password'], $passwordHash)
            || !password_verify($_POST['code'], require $installLock)) {
            lfQuery($db, 'INSERT INTO login_attempts(ip_address) VALUES (?)', [$ip]);
            logActivity('maintenance', 'Database update confirmation failed');
            throw new DomainException('Check your admin password and access code.');
        }
        logActivity('maintenance', 'Started database update');
        lfUpgrade($db);
        logActivity('maintenance', 'Completed database update '.substr($revision, 0, 12));
        $_SESSION['lf_update_done'] = true;
        header('Location: setup.php', true, 303);
        exit;
    } catch (DomainException $e) {
        $feedback = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Panel update '.get_class($e).' code '.$e->getCode().' line '.$e->getLine());
        logActivity('maintenance', 'Database update stopped');
        $feedback = 'The update stopped. Check the PHP logs and MySQL permissions before retrying. Some table changes may already be applied.';
    }
}

$updated = !empty($_SESSION['lf_update_done']);
unset($_SESSION['lf_update_done']);
$applied = $GLOBALS['settings']['lf_schema_applied_utc'] ?? '';
if ($applied !== '' && strtotime($applied.' UTC') !== false) {
    $applied = gmdate('j M Y · H:i', strtotime($applied.' UTC'));
}
$providerCount = $db->query("SELECT COUNT(*) FROM smm_providers WHERE is_active=1 AND api_url<>'' AND api_url<>'manual_internal' AND api_key<>''")->fetchColumn();
$methodCount = $db->query("SELECT COUNT(*) FROM payment_methods WHERE is_active=1 AND account_number<>'' AND account_name<>''")->fetchColumn();
$smtp = !empty($GLOBALS['settings']['smtp_host']) && !empty($GLOBALS['settings']['smtp_user']) && !empty($GLOBALS['settings']['smtp_pass']);
$google = ($GLOBALS['settings']['google_login'] ?? '0') === '1' && !empty($GLOBALS['settings']['google_client_id']) && !empty($GLOBALS['settings']['google_client_secret']);
$checks = [
    ['theme_editor.php','spark','Brand & appearance',lfBrand()['site_name'].' · Edit your logo, colors and homepage'],
    ['providers.php','globe','Providers',$providerCount ? "$providerCount enabled with saved API details" : 'Connect your first provider'],
    ['methods.php','wallet','Payments',$methodCount ? "$methodCount active with account details" : 'Add a deposit method'],
    ['settings.php','send','Email delivery',$smtp ? 'SMTP details saved · Send a test email' : 'Set up SMTP for password recovery'],
    ['google_settings.php','user','Google sign-in',$google ? 'Enabled · Check your callback URL' : 'Optional · Connect your Google credentials'],
    ['cron_jobs.php','clock','Scheduled jobs','Review schedules and the latest job logs'],
];
if ($current) {
    $visible = $db->query('SELECT COUNT(*) FROM smm_services s JOIN smm_providers p ON p.id=s.provider_id
        WHERE p.is_active=1 AND s.is_active=1 AND s.manually_deleted=0 AND s.owner_disabled=0')->fetchColumn();
    array_splice($checks, 2, 0, [['smm_services.php','layers','Service catalog',$visible ? "$visible visible in your catalog" : 'Import and enable your services']]);
}

include __DIR__.'/_header.php';
?>
<section class="il-wrap il-work-list" id="owner-setup">
    <div class="il-section-head"><h1 class="il-heading">Setup &amp; updates</h1><?=lfIcon('shield')?></div>
    <?php if ($feedback): ?><p class="il-note-box" role="alert"><?=lfE($feedback)?></p>
    <?php elseif ($updated): ?><p class="il-note-box" role="status">Database updated. The installer remains locked.</p><?php endif; ?>
    <div class="il-panel il-form lf-install-summary">
        <span class="il-kicker"><?=$locked ? 'Installer locked' : 'Check the installation lock'?></span>
        <h2><?=$current ? 'Database up to date' : 'Database update pending'?></h2>
        <dl><dt>Site</dt><dd><?=lfE(SITE_URL)?></dd><dt>PHP</dt><dd><?=lfE(PHP_VERSION)?></dd>
        <?php if ($applied): ?><dt>Updated</dt><dd><?=lfE($applied)?> UTC</dd><?php endif; ?></dl>
        <?php if (!$locked): ?>
            <p>Restore your private access file before updating.</p>
        <?php elseif (!$current): ?>
            <p>The uploaded migration files have changed or no completed update is recorded. This applies database changes from the files already on the server. Keep the installer locked.</p>
            <form method="post" action="setup.php" class="il-form">
                <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
                <input type="hidden" name="revision" value="<?=lfE($revision)?>">
                <label><input type="checkbox" name="backup" value="1" required> I have a verified backup and have paused orders, payments and scheduled jobs.</label>
                <label>Admin password<input type="password" name="password" autocomplete="current-password" required></label>
                <label>Admin access code<input type="password" name="code" autocomplete="off" required></label>
                <button type="submit" class="il-action">Apply database update <?=lfIcon('arrow',18)?></button>
            </form>
        <?php endif; ?>
    </div>
    <div class="il-section-head"><h2>Launch checklist</h2></div>
    <p>Based on saved settings. Test each service before accepting orders.</p>
    <div class="lf-install-links">
    <?php foreach ($checks as [$href,$icon,$title,$text]): ?>
        <a class="il-path" href="<?=lfE($href)?>"><span class="il-badge"><?=lfIcon($icon)?></span>
            <span><b><?=lfE($title)?></b><small><?=lfE($text)?></small></span><?=lfIcon('arrow',18)?></a>
    <?php endforeach; ?>
    </div>
</section>
<?php include __DIR__.'/_footer.php';
