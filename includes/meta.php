<?php
// Metadata only. Public articles and site settings stay in the owner's database.
$lfSite=rtrim(SITE_URL,'/');
$lfTitle=$seo_title??$meta_title??($GLOBALS['settings']['site_name']??'LikexFollow');
$lfDesc=$seo_desc??$meta_desc??'';
$lfKws=$seo_kws??'';
$lfPath=basename($_SERVER['SCRIPT_NAME']);
$lfCanonical=$lfSite.'/'.($lfPath==='index.php'?'':$lfPath);
$beast_seo_injection='<title>'.sanitize($lfTitle).'</title>'
    .'<meta name="description" content="'.sanitize($lfDesc).'">'
    .'<meta name="keywords" content="'.sanitize($lfKws).'">';
if (str_contains($_SERVER['SCRIPT_NAME'],'/user/')) {
    $beast_seo_injection.='<meta name="robots" content="noindex,nofollow">';
} elseif (!in_array($lfPath,['blog_post.php','blog_view.php','product_details.php','service.php'],true)) {
    $beast_seo_injection.='<link rel="canonical" href="'.sanitize($lfCanonical).'">';
}
