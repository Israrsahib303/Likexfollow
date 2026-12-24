<?php
declare(strict_types=1);

// Store the key independently from the database. Keep its backup with the private configuration.
function lfConnectionKey(bool $create): string {
    $file = __DIR__.'/integration-key.php';
    if (!is_readable($file) && $create) {
        require_once __DIR__.'/installer.php';
        $lock = fopen(__FILE__, 'rb');
        if (!$lock || !flock($lock, LOCK_EX)) throw new DomainException('Unable to lock connection settings.');
        try {
            clearstatcache(true, $file);
            if (!is_file($file)) lfSetupWrite($file, "<?php return '".bin2hex(random_bytes(32))."';\n");
        } finally { fclose($lock); }
    }
    if (!is_readable($file)) throw new DomainException('Restore includes/integration-key.php from your matching backup.');
    $hex = require $file;
    if (!is_string($hex) || !preg_match('/^[a-f0-9]{64}$/D', $hex)) throw new DomainException('Check the integration key file.');
    return hex2bin($hex);
}

function lfProtect(string $secret, string $purpose): string {
    if ($secret === '') return '';
    if (strlen($secret)>47000 || str_contains($secret,"\0")) throw new DomainException('Check the credential length.');
    $nonce = random_bytes(12);
    $cipher = openssl_encrypt($secret,'aes-256-gcm',lfConnectionKey(true),OPENSSL_RAW_DATA,$nonce,$tag,$purpose);
    if ($cipher === false) throw new DomainException('Unable to encrypt connection settings.');
    return 'lf1:'.base64_encode($nonce.$tag.$cipher);
}

function lfReveal(string $value, string $purpose): string {
    if ($value === '') return '';
    if (str_starts_with($value, 'lf1:')) {
        $data = base64_decode(substr($value, 4),true);
        if (is_string($data) && strlen($data)>28) {
            $plain = openssl_decrypt(substr($data,28),'aes-256-gcm',lfConnectionKey(false),OPENSSL_RAW_DATA,
                substr($data,0,12),substr($data,12,16),$purpose);
            if ($plain !== false) return $plain;
        }
    }
    throw new DomainException('Check the integration key file or enter the credential again.');
}

function lfMailPurpose(array $s): string {
    return 'smtp:'.strtolower(trim($s['smtp_host']??'')).'|'.trim($s['smtp_user']??'');
}
function lfInboxPurpose(array $s): string {
    return 'imap:'.strtolower(trim($s['auto_mail_server']??'')).'|'.trim($s['auto_email_user']??'');
}

function lfProtectLegacy(PDO $db): void {
    $pairs = $db->query("SELECT setting_key,setting_value FROM settings WHERE setting_key IN
        ('smtp_user','smtp_host','smtp_pass','google_client_id','google_client_secret')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $write=$db->prepare('UPDATE settings SET setting_value=? WHERE setting_key=? AND BINARY setting_value=?');
    foreach (['smtp_pass'=>lfMailPurpose($pairs),'google_client_secret'=>'google:'.($pairs['google_client_id']??'')] as $key=>$purpose) {
        $old=$pairs[$key]??'';
        if ($old!=='' && !str_starts_with($old,'lf1:')) $write->execute([lfProtect($old,$purpose),$key,$old]);
    }
    $vault=$db->prepare('UPDATE admin_vault SET secret_value=? WHERE id=? AND BINARY secret_value=?');
    foreach ($db->query("SELECT id,secret_value FROM admin_vault WHERE secret_value<>'' AND secret_value NOT LIKE 'lf1:%'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $vault->execute([lfProtect($row['secret_value'],'vault:'.$row['id']),$row['id'],$row['secret_value']]);
    }
    foreach (['smm_providers'=>'api_key','payment_methods'=>'auto_email_pass'] as $table=>$field) {
        $write=$db->prepare("UPDATE $table SET $field=? WHERE id=? AND BINARY $field=?");
        foreach ($db->query("SELECT * FROM $table WHERE $field<>'' AND $field NOT LIKE 'lf1:%'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($table==='smm_providers' && $row['api_url']==='manual_internal') continue;
            $purpose=$table==='smm_providers'?'provider:'.$row['api_url']:lfInboxPurpose($row);
            $write->execute([lfProtect($row[$field],$purpose),$row['id'],$row[$field]]);
        }
    }
}

// Only a regular public hostname is allowed. Pin a checked IPv4 address for the whole request.
function lfNetworkHost(string $host): bool {
    return strlen($host)<=253 && str_contains($host,'.') && !str_ends_with($host,'.')
        && filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
        && preg_match('/\.[a-z]{2,63}$/iD',$host);
}
function lfProviderHost(string $url): string {
    $urlParts=parse_url($url);
    if (!filter_var($url,FILTER_VALIDATE_URL) || strlen($url)>255 || ($urlParts['scheme']??'')!=='https'
        || !lfNetworkHost($urlParts['host']??'') || ($urlParts['port']??443)!==443
        || array_intersect(['user','pass','query','fragment'],array_keys($urlParts)) || str_contains($url,'\\')) {
        throw new DomainException('Use a public HTTPS API address without a query string or embedded credentials.');
    }
    return $urlParts['host'];
}
function lfProviderTransport(string $url,array $fields): string {
    $host=lfProviderHost($url);
    $ips=gethostbynamel($host);
    if (!$ips) throw new DomainException('Provider hostname unavailable.');
    foreach ($ips as $ip) {
        if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE)) {
            throw new DomainException('Provider host is unavailable.');
        }
    }
    $response='';
    $ch=curl_init($url);
    curl_setopt_array($ch,[
        CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($fields), CURLOPT_USERAGENT=>'Likexfollow/2',
        CURLOPT_CONNECTTIMEOUT=>6, CURLOPT_TIMEOUT=>18, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS, CURLOPT_PROXY=>'',
        CURLOPT_FOLLOWLOCATION=>false, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_RESOLVE=>["$host:443:".$ips[0]], CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,
        CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$response) {
            if (strlen($response)+strlen($chunk)>16777216) return 0;
            $response.=$chunk;
            return strlen($chunk);
        }
    ]);
    if (!curl_exec($ch) || (int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE)!==200) {
        throw new DomainException('Provider connection failed. Check the API address and availability.');
    }
    return $response;
}
