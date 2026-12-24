<?php
require_once __DIR__.'/runner.php';
require_once dirname(__DIR__).'/payment_events.php';

function lfInboxText($mail,int $uid,object $part,string $section='',int $depth=0): string {
    if ($depth>4 || strtolower($part->disposition??'')==='attachment') return '';
    if (!empty($part->parts) && $part->type===1) {
        foreach (array_slice($part->parts,0,12) as $i=>$nested) {
            $text=lfInboxText($mail,$uid,$nested,($section===''?'':$section.'.').($i+1),$depth+1);
            if (trim($text)!=='') return $text;
        }
        return '';
    }
    if ($part->type!==0 || !in_array(strtoupper($part->subtype??''),['PLAIN','HTML'],true) || ($part->bytes??0)>300000) return '';
    $text=imap_fetchbody($mail,$uid,$section?:'1',FT_UID|FT_PEEK);
    if (!$text || strlen($text)>300000) return '';
    return match($part->encoding??0) {
        3=>base64_decode($text,true)?:'',4=>quoted_printable_decode($text),default=>$text
    };
}

lfRunJob($db,'check_email',static function(PDO $db) {
    $methods=$db->query("SELECT * FROM payment_methods WHERE is_auto=1 AND is_active=1 AND REPLACE(name,' ','') LIKE '%NayaPay%'")->fetchAll();
    $checked=$errors=0;
    foreach ($methods as $m) {
        $mail=null;
        try {
            if (!function_exists('imap_open') || !lfNetworkHost($m['auto_mail_server']??'') || !lfNetworkHost($m['mail_auth_host']??'')
                || !filter_var($m['mail_sender']??'',FILTER_VALIDATE_EMAIL)) {++$errors;continue;}
            imap_timeout(IMAP_OPENTIMEOUT,12);
            imap_timeout(IMAP_READTIMEOUT,15);
            $pass=lfReveal($m['auto_email_pass'],lfInboxPurpose($m));
            $mail=@imap_open('{'.$m['auto_mail_server'].':993/imap/ssl/validate-cert}INBOX',$m['auto_email_user'],$pass,0,1);
            if (!$mail) {++$errors;continue;}
            $uids=imap_search($mail,'UNSEEN',SE_UID)?:[];
            foreach (array_slice(array_reverse($uids),0,80) as $uid) {
                ++$checked;
                $headers=imap_fetchheader($mail,$uid,FT_UID);
                $structure=imap_fetchstructure($mail,$uid,FT_UID);
                if (!$headers || !$structure) {++$errors;continue;}
                $receipt=lfInboxReceipt($headers,lfInboxText($mail,$uid,$structure),$m['mail_sender'],$m['mail_auth_host']);
                if (!$receipt) {++$errors;continue;}
                [$txn,$amount]=$receipt;
                try {
                    lfQuery($db,"INSERT INTO email_payments(txn_id,amount,status,verified_method_id) VALUES(?,?,'pending',?)",[$txn,$amount,$m['id']]);
                } catch (PDOException $e) {
                    if (($e->errorInfo[1]??null)!==1062 || !lfQuery($db,'SELECT 1 FROM email_payments WHERE txn_id=? AND amount=? AND verified_method_id=?',[$txn,$amount,$m['id']])->fetchColumn()) {
                        ++$errors;continue;
                    }
                }
                imap_setflag_full($mail,(string)$uid,'\\Seen',ST_UID);
            }
        } catch (Throwable $e) { ++$errors; }
        finally {
            if ($mail) imap_close($mail);
            if (function_exists('imap_errors')) {imap_errors();imap_alerts();}
        }
    }
    return [$checked,$errors];
});
