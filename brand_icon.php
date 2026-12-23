<?php
require __DIR__.'/includes/db.php';
require __DIR__.'/includes/brand.php';
$settings=$db->query("SELECT setting_key,setting_value FROM settings WHERE setting_key IN ('site_name','theme_primary','clr_primary')")->fetchAll(PDO::FETCH_KEY_PAIR);
$b=lfBrand();
$words=preg_split('/\s+/u',$b['site_name']);
$initials=mb_strtoupper(mb_substr($words[0],0,1).mb_substr($words[1]??'',0,1));
header('Content-Type: image/svg+xml; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
header('Cache-Control: public,max-age=86400');
?>
<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128">
<defs><linearGradient id="shine" x2=".8" y2="1"><stop stop-color="white" stop-opacity=".34"/><stop offset=".68" stop-color="white" stop-opacity="0"/><stop offset="1" stop-opacity=".2"/></linearGradient></defs>
<rect width="128" height="128" rx="38" fill="<?=$b['theme_primary']?>"/><rect width="128" height="128" rx="38" fill="url(#shine)"/>
<text x="61" y="88" text-anchor="middle" font-size="66" font-family="Arial,sans-serif" font-weight="bold" letter-spacing="-3" fill="white"><?=lfE($initials)?></text>
<path d="M101 17Q102 30 115 31Q102 32 101 45Q100 32 87 31Q100 30 101 17" fill="white"/></svg>
