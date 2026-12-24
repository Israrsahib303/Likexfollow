<?php
declare(strict_types=1);
function lfZipAvailable(): bool {
    return class_exists('ZipArchive') && method_exists('ZipArchive','isEncryptionMethodSupported')
        && ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256)
        && ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256,false);
}
function lfDumpDatabase(PDO $db,string $dest): void {
    $file=fopen($dest,'xb');
    if (!$file) throw new RuntimeException('Backup storage unavailable.');
    $write=static function(string $chunk) use ($file) {
        if (fwrite($file,$chunk)!==strlen($chunk)) throw new RuntimeException('Backup storage exhausted.');
    };
    try {
        $write("-- Likexfollow export ".gmdate('c')."\nSET NAMES utf8mb4;\nSET time_zone='+05:00';\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET FOREIGN_KEY_CHECKS=0;\n");
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->beginTransaction();
        $tables=$db->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
        foreach ($tables as $name) {
            $table=chr(96).str_replace(chr(96),str_repeat(chr(96),2),$name).chr(96);
            $schema=$db->query("SHOW CREATE TABLE $table")->fetchAll(PDO::FETCH_NUM)[0][1];
            $write($schema.";\n");
            $rows=$db->query("SELECT * FROM $table");
            while ($values=$rows->fetch(PDO::FETCH_NUM)) {
                $quoted=array_map(static fn($v)=>$v===null?'NULL':$db->quote((string)$v),$values);
                $write("INSERT INTO $table VALUES (".implode(',',$quoted).");\n");
            }
            $rows->closeCursor();
        }
        $db->commit();
        $write("SET FOREIGN_KEY_CHECKS=1;\n-- End of export\n");
        if (!fflush($file)) throw new RuntimeException('Incomplete export.');
    } finally {
        if (isset($rows)) $rows->closeCursor();
        if ($db->inTransaction()) $db->rollBack();
        $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,true);
        fclose($file);
    }
}
function lfBackupDirectory(): string {
    $base=realpath(sys_get_temp_dir());
    $root=realpath(__DIR__.'/..');
    if (!$base || !$root || str_starts_with($base.'/',$root.'/')) throw new DomainException('Configure a private PHP temporary directory outside the website.');
    $path=$base.'/lf-'.bin2hex(random_bytes(16));
    if (!mkdir($path,0700)) throw new RuntimeException('Check the temporary directory.');
    return $path;
}
function lfDiscardBackup(string $dir): void {
    foreach (['database.sql','backup.zip'] as $file) {
        if (is_file("$dir/$file")) @unlink("$dir/$file");
    }
    if (is_dir($dir)) @rmdir($dir);
}
function lfBackupArchive(PDO $db,string $temp,string $password,bool $full): string {
    if (!lfZipAvailable()) throw new DomainException('Enable PHP Zip with AES-256 support to export backups.');
    if (mb_strlen($password)<14 || strlen($password)>128 || str_contains($password,"\0"))
        throw new DomainException('Use a backup password of at least 14 characters and at most 128 bytes.');
    $sql="$temp/database.sql";
    $dest="$temp/backup.zip";
    lfDumpDatabase($db,$sql);
    $zip=new ZipArchive();
    if ($zip->open($dest,ZipArchive::CREATE|ZipArchive::EXCL)!==true || !$zip->setPassword($password))
        throw new RuntimeException('Archive initialization failed.');
    $hashes=[];
    $add=static function(string $source,string $name) use ($zip,&$hashes) {
        if (str_contains($name,"\n") || str_contains($name,"\r") || str_contains($name,'\\')) throw new RuntimeException('Unsupported file name.');
        $hashes[$name]=hash_file('sha256',$source);
        if (!$hashes[$name] || !$zip->addFile($source,$name) || !$zip->setEncryptionName($name,ZipArchive::EM_AES_256))
            throw new RuntimeException('Unable to protect an archive entry.');
    };
    $add($sql,'database.sql');
    if ($full) {
        $root=realpath(__DIR__.'/..');
        $files=new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),
            static function(SplFileInfo $entry) {
                if ($entry->isLink()) return false;
                if ($entry->isDir()) return !in_array($entry->getFilename(),['.git','logs','node_modules','backups','.cache'],true);
                return $entry->isFile() && !preg_match('/^(?:setup-key\.php|Full_Backup_.*\.zip|error_log)$|\.(log|sql|bak)$/iD',$entry->getFilename());
            }));
        foreach ($files as $file) {
            $path=$file->getRealPath();
            if (!$path || !str_starts_with($path,$root.'/') || $file->isLink()) throw new RuntimeException('Source path changed.');
            $add($path,'public_html/'.substr($path,strlen($root)+1));
        }
    }
    $manifest=json_encode($hashes,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $hashes['SHA256.json']=hash('sha256',$manifest);
    if (!$zip->addFromString('SHA256.json',$manifest) || !$zip->setEncryptionName('SHA256.json',ZipArchive::EM_AES_256) || !$zip->close())
        throw new RuntimeException('Could not close the archive.');
    unset($zip);
    $check=new ZipArchive();
    if ($check->open($dest,ZipArchive::CHECKCONS)!==true || !$check->setPassword($password) || $check->numFiles!==count($hashes))
        throw new RuntimeException('Archive incomplete.');
    foreach ($hashes as $name=>$digest) {
        if (($check->statName($name)['encryption_method']??0)!==ZipArchive::EM_AES_256) throw new RuntimeException('Unencrypted entry.');
        $stream=$check->getStream($name);
        if (!$stream) throw new RuntimeException('Archive unreadable.');
        $state=hash_init('sha256');
        hash_update_stream($state,$stream);
        fclose($stream);
        if (!hash_equals($digest,hash_final($state))) throw new RuntimeException('Backup integrity check failed.');
    }
    $check->close();
    return $dest;
}
