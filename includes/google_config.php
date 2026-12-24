<?php
require_once __DIR__.'/connections.php';
require_once __DIR__.'/google_identity.php';
define('GOOGLE_CLIENT_ID',$GLOBALS['settings']['google_client_id']??'');
define('GOOGLE_REDIRECT_URL',rtrim(SITE_URL,'/').'/google_callback.php');
define('GOOGLE_ENABLED',($GLOBALS['settings']['google_login']??'0')==='1' && GOOGLE_CLIENT_ID!=='' && !empty($GLOBALS['settings']['google_client_secret']));
function getGoogleLoginUrl() {
    return GOOGLE_ENABLED ? lfGoogleStart(GOOGLE_CLIENT_ID,GOOGLE_REDIRECT_URL) : false;
}
