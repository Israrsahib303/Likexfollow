<?php
require_once __DIR__.'/includes/db.php';
require_once __DIR__.'/includes/brand.php';
$settings=$db->query('SELECT setting_key,setting_value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
$b=lfBrand();
$icon=['src'=>lfImage('site_favicon'),'sizes'=>'any','type'=>'image/svg+xml'];
if ($b['site_favicon']) {
    $size=@getimagesize(__DIR__.'/assets/img/'.$b['site_favicon']);
    if ($size) {
        $icon['sizes']=$size[0].'x'.$size[1];
        $icon['type']=$size['mime'];
    } else unset($icon['type']);
}
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode(['name'=>$b['pwa_name']?:$b['site_name'],'short_name'=>$b['pwa_short_name']?:mb_substr($b['site_name'],0,16),
    'start_url'=>lfBase(),'scope'=>lfBase(),'display'=>'standalone','theme_color'=>$b['theme_primary'],
    'background_color'=>$b['bg_color'],'icons'=>[$icon]],JSON_UNESCAPED_SLASHES);
