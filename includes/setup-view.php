<?php
if (!isset($screen) || !function_exists('lfSetupRun')) { http_response_code(404); exit; }
extract($screen, EXTR_SKIP);
$steps = $existing ? ['verify'=>'Access','upgrade'=>'Upgrade'] : ['verify'=>'Access','database'=>'Database','admin'=>'Admin'];
$position = array_search($step, array_keys($steps), true);
$titles = [
    'check'=>'Check your hosting', 'verify'=>$existing ? 'Upgrade this panel' : 'Set up your panel',
    'database'=>'Connect MySQL', 'admin'=>'Create your admin account', 'upgrade'=>'Confirm upgrade',
    'complete'=>'Setup complete', 'locked'=>'Setup is locked',
];
$buttons = ['verify'=>'Continue', 'database'=>'Test connection', 'admin'=>'Install panel', 'upgrade'=>'Apply upgrade'];
function lfSetupPassword(string $name, string $label, string $help = '', int $minimum = 1): void
{
    ?>
    <div class="field">
        <label for="<?=$name?>"><?=lfE($label)?></label>
        <div class="secret">
            <input required type="password" id="<?=$name?>" name="<?=$name?>" spellcheck="false" autocapitalize="none"
                autocomplete="<?= $minimum > 1 ? 'new-password' : 'off' ?>"
                <?php if ($minimum > 1): ?> minlength="<?=$minimum?>" maxlength="70"<?php endif; ?>
                <?php if ($help): ?>aria-describedby="<?=$name?>-hint"<?php endif; ?>>
            <button hidden type="button" class="reveal" aria-controls="<?=$name?>" aria-label="Show <?=lfE(strtolower($label))?>" aria-pressed="false"><?=lfIcon('eye',19)?><?=lfIcon('eye-off',19)?></button>
        </div>
        <?php if ($help): ?><small id="<?=$name?>-hint"><?=lfE($help)?></small><?php endif; ?>
    </div>
    <?php
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?=lfE($titles[$step])?> · Likexfollow</title>
    <link rel="stylesheet" href="assets/css/setup.css?v=<?=filemtime(__DIR__.'/../assets/css/setup.css')?>">
    <script defer src="assets/js/setup.js?v=<?=filemtime(__DIR__.'/../assets/js/setup.js')?>"></script>
</head>
<body>
<div class="layout">
    <header>
        <span class="mark"><?=lfIcon('layers',25)?></span>
        <strong>Likexfollow</strong>
        <span class="divider"></span>
        <span>Setup</span>
        <button hidden type="button" class="mode" aria-label="Dark mode" aria-pressed="false"><?=lfIcon('moon',19)?><?=lfIcon('sun',19)?></button>
    </header>
    <main>
        <aside>
            <div class="art" aria-hidden="true"><i></i><i></i><i><?=lfIcon($step === 'complete' ? 'check' : 'shield',60)?></i></div>
            <?php if ($position !== false): ?>
            <ol aria-label="Setup progress">
                <?php foreach (array_values($steps) as $i=>$label): ?>
                <li<?=$i === $position ? ' aria-current="step"' : ($i < $position ? ' class="passed"' : '')?>>
                    <span><?=$i < $position ? lfIcon('check',16) : $i + 1?></span><?=lfE($label)?>
                </li>
                <?php endforeach; ?>
            </ol>
            <?php else: ?><div class="badge"><?=lfIcon($step === 'complete' ? 'check' : 'lock',18)?> Panel setup</div><?php endif; ?>
        </aside>
        <section>
            <?php if ($step === 'locked' || $step === 'complete'): ?>
                <span class="success"><?=lfIcon($step === 'complete' ? 'check' : 'lock',26)?></span>
                <h1><?=$titles[$step]?></h1>
                <?php if ($step === 'complete'): ?>
                    <p>Setup is locked. Sign in with your admin email, password and the access code you just created.</p>
                <?php else: ?>
                    <p>This panel is already configured. Keep your access file in place when updating the site.</p>
                <?php endif; ?>
                <?php if ($step === 'complete'): ?>
                <a class="primary" href="boss_login.php">Open administrator login <?=lfIcon('arrow',18)?></a>
                <?php else: ?>
                <a class="primary" href="./">Open website <?=lfIcon('arrow',18)?></a>
                <?php endif; ?>
                <a class="secondary" href="login.php">Customer sign-in</a>
            <?php else: ?>
                <?php if ($position !== false): ?>
                    <div class="kicker">Step <?=$position+1?> of <?=count($steps)?></div>
                <?php endif; ?>
                <h1><?=$titles[$step]?></h1>
                <?php if ($error !== ''): ?><p role="alert" tabindex="-1" autofocus><?=lfE($error)?></p><?php endif; ?>
                <?php if ($step === 'check'): ?>
                    <?php if ($missing): ?><ul><?php foreach ($missing as $issue): ?><li><?=lfE($issue)?></li><?php endforeach; ?></ul><?php endif; ?>
                    <a class="primary" href="install.php">Check again <?=lfIcon('arrow',18)?></a>
                <?php else: ?>
                <form action="install.php" method="post">
                    <input type="hidden" name="token" value="<?=lfE($_SESSION['token'])?>">
                    <?php if ($step === 'verify'): ?>
                        <div class="note">
                            <?=lfIcon('globe',19)?>
                            <div><b><?=lfE(preg_replace('~^https?://~', '', $site))?></b>
                                <small>Server checks passed · PHP <?=lfE(PHP_VERSION)?></small>
                            </div>
                        </div>
                        <?php if ($existing): ?><p>Existing configuration found. Back up your files and database and pause scheduled jobs before upgrading.</p><?php endif; ?>
                        <p>In hPanel File Manager, open <b>includes/setup-key.php</b>. Copy the code inside the quotes or paste the entire line below.</p>
                        <?php lfSetupPassword('setup','Installation code'); ?>
                    <?php elseif ($step === 'database'): ?>
                        <p>In hPanel, open <b>Databases</b> for this site. Use an empty MySQL database and include the full prefix in both names.</p>
                        <label>Database host<input name="host" required value="<?=lfE($values['host'] ?? 'localhost')?>" autocapitalize="none" spellcheck="false"></label>
                        <label>Database name<input name="database" required maxlength="64" value="<?=lfE($values['database'] ?? '')?>" autocapitalize="none" spellcheck="false"></label>
                        <label>Database username<input name="username" required value="<?=lfE($values['username'] ?? '')?>" autocapitalize="none" spellcheck="false" autocomplete="off"></label>
                        <?php lfSetupPassword('dbpass','Database password'); ?>
                        <details>
                            <summary>Advanced options</summary>
                            <label class="tick"><input type="checkbox" name="create" value="1">Create the database if missing and my MySQL account has permission.</label>
                        </details>
                    <?php else: ?>
                        <?php if ($existing): ?>
                            <p class="note"><?=lfIcon('check',19)?>Database connected. Your existing account and balances will be kept.</p>
                            <label class="tick"><input type="checkbox" name="backup" value="1" required>I have backed up the files and database and paused scheduled jobs.</label>
                        <?php else: ?>
                            <div class="note"><?=lfIcon('check',20)?><div><b>MySQL connected</b><small><?=lfE($values['database'])?> · <?=lfE($site)?></small></div></div>
                            <label>Admin email<input type="email" name="email" required maxlength="254" value="<?=lfE($values['email'] ?? '')?>" autocomplete="username" autocapitalize="none"></label>
                            <?php lfSetupPassword('password','Admin password','Use at least 12 characters (70 bytes maximum).',12); ?>
                        <?php endif; ?>
                        <?php lfSetupPassword('code','Admin access code','At least 10 characters (70 bytes maximum). Keep it separate from your password. Save it for each sign-in.',10); ?>
                    <?php endif; ?>
                    <div class="actions">
                        <button type="submit" class="primary"><span><?=$buttons[$step]?></span><?=lfIcon('arrow',19)?></button>
                        <?php if ($step !== 'verify'): ?><button type="submit" name="back" value="1" class="secondary" formnovalidate>Back</button><?php endif; ?>
                    </div>
                    <div role="status" class="progress"></div>
                </form>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>
    <footer><?=lfIcon('lock',14)?> <?= $position !== false ? 'Setup expires after 20 minutes of inactivity.' : 'Private setup' ?></footer>
</div>
</body>
</html>
