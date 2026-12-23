<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header("X-Frame-Options: DENY");
$dir=__DIR__.'/includes';
$setup=$dir.'/setup-key.php';
$config=$dir.'/config.php';
$access=$dir.'/access.php';
$existing=is_file($config);
if (is_file($access)) {
    http_response_code(404);
    exit('Setup is locked.');
}
if (!extension_loaded('pdo_mysql') || !extension_loaded('mbstring') || !extension_loaded('curl') || PHP_VERSION_ID<80200) {
    exit('Enable PHP 8.2 or newer with PDO MySQL, mbstring and cURL.');
}
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off') {
    if (!in_array($_SERVER['SERVER_NAME']??'', ['127.0.0.1','localhost'],true)) exit('Open setup over HTTPS.');
}
$handle=fopen(__FILE__,'r');
if (!$handle || !flock($handle,LOCK_EX) || is_file($access)) exit('Setup unavailable.');
function lfCreateFile(string $path,string $contents): void {
    $f=fopen($path,'xb');
    if (!$f) throw new RuntimeException('File creation failed.');
    chmod($path,0600);
    $ok=fwrite($f,$contents)===strlen($contents);
    fclose($f);
    if (!$ok) { unlink($path); throw new RuntimeException('File write failed.'); }
}
if (!is_file($setup)) lfCreateFile($setup,"<?php return '".bin2hex(random_bytes(16))."';\n");
$error='';
$done=false;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!hash_equals(require $setup,trim((string)($_POST['setup']??'')))) throw new DomainException('Check the installation code.');
        $pin=(string)($_POST['code']??'');
        if (strlen($pin)<10 || strlen($pin)>70) throw new DomainException('Use a separate admin access code of 10 to 70 characters.');
        $hash=password_hash($pin,PASSWORD_DEFAULT);
        if ($existing) {
            require $dir.'/db.php';
        } else {
            $url=rtrim(trim($_POST['url']??''),'/');
            $email=trim($_POST['email']??'');
            $password=(string)($_POST['password']??'');
            if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($password)<12 || strlen($password)>70 || $password===$pin) throw new DomainException('Use a valid email and a separate 12 to 70 character password.');
            if (!filter_var($url,FILTER_VALIDATE_URL) || !in_array(parse_url($url,PHP_URL_SCHEME),['https','http'],true)) throw new DomainException('Enter the full site URL.');
            $host=trim($_POST['host']??'');
            $name=trim($_POST['database']??'');
            if (!preg_match('/^[a-zA-Z0-9._-]+(?::[0-9]{1,5})?$/D',$host) || !preg_match('/^[a-zA-Z0-9_-]+$/D',$name)) throw new DomainException('Check the database host and name.');
            $data=['SITE_URL'=>$url,'DB_HOST'=>$host,'DB_NAME'=>$name,'DB_USER'=>trim($_POST['username']??''),'DB_PASS'=>$_POST['dbpass']??''];
            $dsnHost=str_replace(':',';port=',$host);
            $db=new PDO("mysql:host=$dsnHost;dbname=$name;charset=utf8mb4",$data['DB_USER'],$data['DB_PASS'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            if ($db->query("SHOW TABLES LIKE 'users'")->fetchColumn() && $db->query('SELECT id FROM users LIMIT 1')->fetchColumn()) {
                throw new DomainException('This database already has accounts. Restore your includes/config.php before upgrading.');
            }
        }
        require_once $dir.'/upgrade.php';
        lfUpgrade($db,!$existing);
        foreach (['assets/logs','assets/uploads'] as $sub) if (!is_dir(__DIR__.'/'.$sub)) mkdir(__DIR__.'/'.$sub,0750,true);
        if (!$existing) {
            $content="<?php\n";
            foreach ($data as $k=>$v) $content.="define('$k',".var_export($v,true).");\n";
            $db->beginTransaction();
            $db->prepare("INSERT INTO users(name,email,password_hash,is_admin,role,is_verified) VALUES('Israr Liaqat',?,?,1,'admin',1)")->execute([$email,password_hash($password,PASSWORD_DEFAULT)]);
            lfCreateFile($config,$content);
            $db->commit();
        }
        lfCreateFile($access,"<?php return ".var_export($hash,true).";\n");
        unlink($setup);
        $done=true;
    } catch (Throwable $e) {
        if (isset($db) && $db->inTransaction()) $db->rollBack();
        $error=$e instanceof DomainException?$e->getMessage():'Setup failed. Check the MySQL connection, table structure and file permissions.';
        if (!($e instanceof DomainException)) error_log('Likexfollow setup: '.get_class($e).' '.$e->getCode().' line '.$e->getLine());
    }
}
flock($handle,LOCK_UN);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>LikexFollow setup</title><link href="assets/css/lf.css" rel="stylesheet"></head>
<body class="lf-access"><main class="lf-card">
<?php if ($done): ?><h1>Setup complete</h1><p>Setup is locked. Keep your configuration files private.</p><a href="boss_login.php">Open administrator login</a>
<?php else: ?><small>LIKEXFOLLOW / ISRAR LIAQAT</small>
<h1><?= $existing?'Upgrade this panel':'Set up your panel' ?></h1>
<p>In File Manager, open <b>includes/setup-key.php</b> and copy the value inside the quotes.</p>
<?php if ($error): ?><p role="alert"><?=htmlspecialchars($error)?></p><?php endif; ?>
<form method="post">
<label>Installation code<input type="password" name="setup" required autocomplete="off"></label>
<?php if (!$existing): ?>
<label>Site URL<input name="url" value="https://israrliaqat.com" type="url" required></label>
<label>Database host<input name="host" value="localhost" required></label>
<label>Database name<input name="database" required></label>
<label>Database username<input name="username" required></label>
<label>Database password<input name="dbpass" type="password" required></label>
<label>Admin email<input name="email" type="email" required></label>
<label>Admin password<input name="password" type="password" minlength="12" maxlength="70" required autocomplete="new-password"></label>
<?php else: ?><p>Existing MySQL configuration detected. Back up your files and database, then pause scheduled jobs before continuing. This upgrade adds tables and columns. It does not reset user balances.</p><?php endif; ?>
<label>New admin access code<input type="password" name="code" minlength="10" maxlength="70" required autocomplete="new-password"></label>
<button><?= $existing?'Apply upgrade':'Install' ?></button></form>
<?php endif; ?></main></body></html>
