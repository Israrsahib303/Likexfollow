<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Cache-Control: no-store, private');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
if (PHP_VERSION_ID < 80200) exit('In hPanel select PHP 8.2 or later and reopen install.php.');
require_once __DIR__.'/includes/installer.php';
require_once __DIR__.'/includes/brand.php';

function lfSetupNext(string $step): never
{
    $_SESSION['step'] = $step;
    $_SESSION['token'] = bin2hex(random_bytes(32));
    $_SESSION['expires'] = time() + 1200;
    if (!session_write_close()) throw new RuntimeException('Session storage unavailable.');
    header('Location: install.php', true, 303);
    exit;
}

function lfSetupRun(): array
{
    $keyPath = __DIR__.'/includes/setup-key.php';
    $access = __DIR__.'/includes/access.php';
    $config = __DIR__.'/includes/config.php';
    $locked = is_file($access);
    $existing = is_file($config);
    $step = 'check';
    $error = '';
    $missing = [];
    $values = [];
    $site = '';
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    try {
        $site = lfSetupUrl($_SERVER);
        if (!$locked) $missing = lfSetupRequirements(__DIR__);
        if (!$missing && extension_loaded('session')) {
            session_name('lfSetup'.substr(hash('sha256', __DIR__), 0, 12));
            if (!session_start(['use_strict_mode'=>1, 'use_only_cookies'=>1, 'cookie_httponly'=>1,
                'cookie_secure'=>str_starts_with($site, 'https://'), 'cookie_samesite'=>'Lax',
                'cookie_path'=>parse_url($site, PHP_URL_PATH).'/install.php'])) {
                throw new DomainException('PHP could not start a session. Check the session storage permissions.');
            }
            if ($locked) {
                $step = !$post && ($_SESSION['complete'] ?? 0) > time() ? 'complete' : 'locked';
                $_SESSION = [];
                session_destroy();
                if ($step === 'locked') http_response_code(404);
                return compact('step','existing','site','missing','error','values');
            }
            if (!is_file($keyPath)) lfSetupWrite($keyPath, "<?php return '".bin2hex(random_bytes(16))."';\n");
            $secret = lfSetupCode((string)file_get_contents($keyPath));
            if ($secret === '') throw new DomainException('Check includes/setup-key.php in File Manager. It must contain the original installation code.');
            $context = hash('sha256', $site.'|'.$secret.'|'.($existing ? hash_file('sha256', $config) : 'fresh'));
            $expired = ($_SESSION['expires'] ?? 0) < time() || ($_SESSION['context'] ?? null) !== $context;
            if ($expired) {
                $returning = isset($_SESSION['context']);
                $_SESSION = ['step'=>'verify', 'token'=>bin2hex(random_bytes(32)), 'context'=>$context, 'expires'=>time()+1200];
                if ($post || $returning) $error = 'Setup expired or the configuration changed. Allow cookies and enter the installation code again.';
            }
            $step = $_SESSION['step'];
            $values = $_SESSION['values'] ?? [];
            if ($post && !$expired) {
                if (!hash_equals($_SESSION['token'], lfSetupField('token'))) {
                    throw new DomainException('This form is out of date. Use the current step below.');
                }
                $_SESSION['expires'] = time() + 1200;
                if (lfSetupField('back') === '1') {
                    unset($_SESSION['connection']);
                    if ($step === 'admin') lfSetupNext('database');
                    unset($_SESSION['values']);
                    lfSetupNext('verify');
                }
                if ($step === 'verify') {
                    if (!hash_equals($secret, lfSetupCode(lfSetupField('setup')))) {
                        throw new DomainException('The installation code does not match. Copy it again from includes/setup-key.php.');
                    }
                    if (!session_regenerate_id(true)) throw new RuntimeException('Could not rotate the session.');
                    if ($existing) lfSetupExisting();
                    lfSetupNext($existing ? 'upgrade' : 'database');
                }
                if ($step === 'database' && !$existing) {
                    $values = ['host'=>lfSetupField('host'), 'database'=>lfSetupField('database'), 'username'=>lfSetupField('username')];
                    $data = ['SITE_URL'=>$site, 'DB_HOST'=>$values['host'], 'DB_NAME'=>$values['database'],
                        'DB_USER'=>$values['username'], 'DB_PASS'=>lfSetupField('dbpass', false)];
                    $db = lfSetupConnection($data, lfSetupField('create') === '1');
                    lfSetupCheckEmpty($db, $secret);
                    $_SESSION['connection'] = lfSetupSeal($data, $secret, $context);
                    $_SESSION['values'] = $values;
                    lfSetupNext('admin');
                }
                if ($step !== ($existing ? 'upgrade' : 'admin')) throw new DomainException('Restart setup from the first step.');
                $pin = lfSetupField('code', false);
                $values['email'] = lfSetupField('email');
                if (mb_strlen($pin) < 10 || strlen($pin) > 70 || trim($pin) !== $pin || $pin === $secret) {
                    throw new DomainException('Choose a new access code with at least 10 characters (up to 70 bytes), with no spaces at the ends. Keep it separate from the installation code.');
                }
                $pinHash = password_hash($pin, PASSWORD_DEFAULT);
                require_once __DIR__.'/includes/upgrade.php';
                if ($existing) {
                    if (lfSetupField('backup') !== '1') throw new DomainException('Confirm your backup before applying the upgrade.');
                    $db = lfSetupExisting($pin);
                    lfUpgrade($db);
                } else {
                    $email = $values['email'];
                    $password = lfSetupField('password', false);
                    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) throw new DomainException('Enter a valid administrator email address.');
                    if (mb_strlen($password) < 12 || strlen($password) > 70 || trim($password) !== $password || $password === $pin || $password === $secret) {
                        throw new DomainException('Use at least 12 characters (up to 70 bytes), different from both codes, with no spaces at the ends.');
                    }
                    $data = lfSetupOpen($_SESSION['connection'], $secret, $context);
                    $db = lfSetupConnection($data);
                    lfSetupInstall($db, $secret, $data, $email, $password);
                }
                lfSetupWrite($access, '<?php return '.var_export($pinHash, true).";\n");
                if (!@unlink($keyPath)) error_log('Remove the unused includes/setup-key.php in File Manager.');
                $_SESSION = ['complete'=>time()+60];
                lfSetupNext('complete');
            }
        }
    } catch (Throwable $exception) {
        if ($exception instanceof DomainException) {
            $error = $exception->getMessage();
        } else {
            error_log('Likexfollow installer '.get_class($exception).' code '.$exception->getCode().' in '.basename($exception->getFile()).' line '.$exception->getLine());
            $error = $exception instanceof PDOException ? lfSetupDbHelp($exception, $existing)
                : 'Setup stopped. Check the PHP error log and permissions in includes, then retry.';
        }
        if (!$existing && is_file($config)) {
            $step = 'check';
            $error = 'The account configuration was saved. Reload to finish the upgrade with your original installation code.';
        }
    }
    return compact('step','existing','site','missing','error','values');
}

// Serialize browser setup on this host, including lock re-check and key creation.
$handle = @fopen(__FILE__, 'rb');
if (!$handle || !flock($handle, LOCK_EX)) {
    http_response_code(503);
    exit('Setup is unavailable. Check file locking on this server and reload.');
}
clearstatcache();
$screen = lfSetupRun();
flock($handle, LOCK_UN);
fclose($handle);
require __DIR__.'/includes/setup-view.php';
