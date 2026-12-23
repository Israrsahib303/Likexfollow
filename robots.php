<?php
require_once __DIR__.'/includes/config.php';
header('Content-Type: text/plain; charset=utf-8');
$base=rtrim(SITE_URL,'/');
$path=(string)parse_url($base,PHP_URL_PATH);
echo "User-agent: *\nAllow: /\n";
foreach (['panel/','user/','includes/','install.php','boss_login.php'] as $route) echo "Disallow: $path/$route\n";
echo "Sitemap: $base/sitemap.xml\n";
