<?php
declare(strict_types=1);

// Deliberately independent of helpers.php, which opens the application database.
function lfSetupField(string $key, bool $trim = true): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value) || str_contains($value, "\0")) {
        throw new DomainException('Invalid form data. Please enter the field again.');
    }
    return $trim ? trim($value) : $value;
}

function lfSetupCode(string $input): string
{
    $value = trim($input);
    // File Manager on mobile may select the whole line. Only accept this literal shape.
    if (preg_match("~^(?:<\?php\s+return\s+)?['\"]([a-f0-9]{32})['\"];?$~D", $value, $match)) {
        return $match[1];
    }
    return preg_match('/^[a-f0-9]{32}$/D', $value) ? $value : '';
}

function lfSetupUrl(array $server): string
{
    $tls = !empty($server['HTTPS']) && strtolower($server['HTTPS']) !== 'off';
    $host = strtolower($server['HTTP_HOST'] ?? '');
    $local = in_array($server['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(?::\d{1,5})?$/D', $host);
    if (!$tls && !$local) throw new DomainException('Enable SSL for the domain and open install.php over HTTPS.');
    $path = rtrim(dirname($server['SCRIPT_NAME'] ?? '/install.php'), '/');
    $base = ($tls ? 'https://' : 'http://') . $host . $path;
    if ((!$local && !preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/D', $host))
        || !preg_match('~^(?:/[a-zA-Z0-9_-][a-zA-Z0-9_.-]*)*$~D', $path)
        || !filter_var($base, FILTER_VALIDATE_URL)) {
        throw new DomainException('Open install.php on your domain in a folder without spaces or special characters.');
    }
    return $base;
}

function lfSetupRequirements(string $root): array
{
    $missing = [];
    if (PHP_VERSION_ID < 80200) $missing[] = 'Select PHP 8.2 or later in hPanel.';
    foreach (['pdo_mysql','mbstring','curl','fileinfo','openssl','session'] as $ext) {
        if (!extension_loaded($ext)) $missing[] = "Enable the PHP extension $ext.";
    }
    if (!function_exists('openssl_encrypt') || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
        $missing[] = 'Enable AES-256-GCM in PHP OpenSSL.';
    }
    foreach (['includes', 'assets/uploads', 'assets/img', 'assets/logs'] as $path) {
        $target = "$root/$path";
        if ($path === 'assets/logs' && !is_dir($target)) @mkdir($target, 0750);
        if (!is_dir($target) || !is_writable($target)) $missing[] = "Allow PHP to write to $path.";
    }
    foreach (['.htaccess','includes/.htaccess','assets/uploads/.htaccess','includes/schema.php','includes/upgrade.php'] as $path) {
        if (!is_readable("$root/$path")) $missing[] = "Restore $path from the ZIP, including hidden files.";
    }
    return $missing;
}

// The session contains ciphertext only. The installation secret stays on disk.
function lfSetupSeal(array $data, string $secret, string $context): array
{
    $iv = random_bytes(12);
    $cipher = openssl_encrypt(json_encode($data, JSON_THROW_ON_ERROR), 'aes-256-gcm',
        hash_hkdf('sha256', $secret, 32, 'lf-setup-db'), OPENSSL_RAW_DATA, $iv, $tag, $context);
    if ($cipher === false) throw new RuntimeException('Cannot protect temporary settings.');
    return [$iv, $tag, $cipher];
}

function lfSetupOpen(array $sealed, string $secret, string $context): array
{
    [$iv, $tag, $cipher] = $sealed;
    $plain = strlen($tag) === 16 ? openssl_decrypt($cipher, 'aes-256-gcm',
        hash_hkdf('sha256', $secret, 32, 'lf-setup-db'), OPENSSL_RAW_DATA, $iv, $tag, $context) : false;
    if ($plain === false) throw new DomainException('Go back and check the database connection again.');
    return json_decode($plain, true, 8, JSON_THROW_ON_ERROR);
}

function lfSetupConnection(array $data, bool $create = false): PDO
{
    $host = $data['DB_HOST'];
    $name = $data['DB_NAME'];
    if (!preg_match('/^[a-zA-Z0-9._-]+(?::([0-9]{1,5}))?$/D', $host, $parts)
        || (isset($parts[1]) && ((int)$parts[1] < 1 || (int)$parts[1] > 65535))) {
        throw new DomainException('Use a MySQL host such as localhost, optionally followed by a port.');
    }
    if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $name)) throw new DomainException('Enter the full database name, including the hPanel prefix.');
    if ($data['DB_USER'] === '' || $data['DB_PASS'] === '') throw new DomainException('Enter the MySQL username and database password.');
    $dsn = 'mysql:host='.str_replace(':', ';port=', $host).';charset=utf8mb4';
    $connect = static fn(string $suffix) => new PDO($dsn.$suffix, $data['DB_USER'], $data['DB_PASS'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 7, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    try {
        $db = $connect(";dbname=$name");
    } catch (PDOException $e) {
        if (!$create || ($e->errorInfo[1] ?? 0) !== 1049) throw $e;
        $server = $connect('');
        $server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $db = $connect(";dbname=$name");
    }
    $db->exec("SET time_zone = '+05:00'");
    return $db;
}

function lfSetupDbHelp(PDOException $error, bool $existing): string
{
    $message = match ((int)($error->errorInfo[1] ?? $error->getCode())) {
        1045, 1698 => 'MySQL rejected the login. Check the full database username and password.',
        1044, 1049 => 'Check the database name and user permissions. In hPanel, create the database and assign its user first.',
        2002, 2003, 2005 => 'Cannot reach MySQL. Verify the host and port. Try localhost on shared hosting.',
        1142, 1143, 1227 => 'The MySQL user needs permission to create and update tables and indexes.',
        1205, 1213 => 'The database is busy. Wait a moment and retry.',
        default => 'MySQL could not complete setup. Check the database permissions and PHP error log.',
    };
    return $message.($existing ? ' Check includes/config.php before retrying.' : '');
}

function lfSetupExisting(?string $pin = null): PDO
{
    require_once __DIR__.'/config.php';
    foreach (['DB_HOST','DB_NAME','DB_USER','DB_PASS','SITE_URL'] as $key) {
        if (!defined($key) || !is_string(constant($key))) throw new DomainException("Restore $key in includes/config.php.");
        $data[$key] = constant($key);
    }
    $db = lfSetupConnection($data);
    $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('users', $tables, true) || !in_array('settings', $tables, true)) {
        throw new DomainException('The configured database is missing the panel tables. Check includes/config.php and restore your backup first.');
    }
    $columns = $db->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    if (array_diff(['id','email','password_hash','is_admin'], $columns)) {
        throw new DomainException('This users table does not match Likexfollow. Verify your backup and database configuration.');
    }
    $owner = in_array('role', $columns, true) ? "role = 'admin'" : 'is_admin = 1';
    if (in_array('status', $columns, true)) $owner .= " AND status = 'active'";
    $admins = $db->query("SELECT email,password_hash FROM users WHERE $owner");
    $valid = false;
    foreach ($admins as $row) {
        $passwordHash = (string)$row['password_hash'];
        if (!filter_var($row['email'], FILTER_VALIDATE_EMAIL) || password_get_info($passwordHash)['algo'] === null) continue;
        if ($pin !== null && password_verify($pin, $passwordHash)) {
            throw new DomainException('Choose an access code different from the administrator password.');
        }
        $valid = true;
    }
    if ($valid) return $db;
    throw new DomainException('No active administrator with a sign-in password was found. Check your original database before upgrading.');
}

// A fresh setup may resume its own interrupted DDL, never claim a populated database.
function lfSetupCheckEmpty(PDO $db, string $secret, bool $start = false): void
{
    $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $marker = hash_hmac('sha256', (string)$db->query('SELECT DATABASE()')->fetchColumn(), $secret);
    if (!$tables) {
        if ($start) {
            $db->exec('CREATE TABLE lf_install_state (id TINYINT PRIMARY KEY, token CHAR(64) NULL) ENGINE=InnoDB');
            $db->prepare('INSERT INTO lf_install_state VALUES (1, ?)')->execute([$marker]);
        }
        return;
    }
    if (in_array('lf_install_state', $tables, true)
        && hash_equals($marker, (string)$db->query('SELECT token FROM lf_install_state WHERE id=1')->fetchColumn())
        && (!in_array('users', $tables, true) || !$db->query('SELECT 1 FROM users LIMIT 1')->fetchColumn())) return;
    throw new DomainException('This database already contains tables. Select an empty database or restore the original includes/config.php to upgrade.');
}

function lfSetupWrite(string $file, string $contents): void
{
    // Stage private files in the same directory. Only publish complete PHP files.
    $tmp = __DIR__.'/setup-'.bin2hex(random_bytes(12)).'.php';
    $handle = @fopen($tmp, 'xb');
    if (!$handle) throw new DomainException('Allow PHP to create files in includes, then try again.');
    try {
        if (!@chmod($tmp, 0600) || fwrite($handle, $contents) !== strlen($contents) || !fflush($handle)) {
            throw new DomainException('Check disk space and file permissions in includes.');
        }
        clearstatcache(true, $file);
        if (file_exists($file) || !@rename($tmp, $file)) throw new DomainException('Configuration changed during setup. Reload and try again.');
    } finally {
        fclose($handle);
        if (is_file($tmp)) @unlink($tmp);
    }
}

function lfSetupInstall(PDO $db, string $secret, array $data, string $email, string $password): void
{
    $config = __DIR__.'/config.php';
    $contents = "<?php\n";
    foreach (['SITE_URL','DB_HOST','DB_NAME','DB_USER','DB_PASS'] as $key) {
        $contents .= "define('$key',".var_export($data[$key], true).");\n";
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if (!$db->query("SELECT GET_LOCK(CONCAT('lf-setup-',MD5(DATABASE())),5)")->fetchColumn()) {
        throw new DomainException('Another installation is running. Wait a moment before retrying.');
    }
    $wrote = false;
    try {
        lfSetupCheckEmpty($db, $secret, true);
        lfUpgrade($db, true);
        $db->beginTransaction();
        $db->prepare("INSERT INTO users(name,email,password_hash,is_admin,role,is_verified) VALUES('Israr Liaqat',?,?,1,'admin',1)")->execute([$email, $hash]);
        $db->exec('UPDATE lf_install_state SET token=NULL WHERE id=1');
        lfSetupWrite($config, $contents);
        $wrote = true;
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction() && $db->rollBack() && $wrote) @unlink($config);
        throw $e;
    } finally {
        $db->query("SELECT RELEASE_LOCK(CONCAT('lf-setup-',MD5(DATABASE())))");
    }
}
