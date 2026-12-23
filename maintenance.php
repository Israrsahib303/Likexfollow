<?php
require_once __DIR__.'/includes/helpers.php';
http_response_code(503);
header('Retry-After: 1800');
?><!doctype html><html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Maintenance · <?=lfE(lfBrand()['site_name'])?></title><?php lfDesignHead('auth');?></head>
<body style="display:grid;place-items:center;min-height:100dvh;padding:18px;box-sizing:border-box">
<main class="il-panel" style="max-width:470px"><?=lfLogo()?><h1 class="il-heading">Back soon</h1>
<p class="il-copy">The site is undergoing maintenance. Please check back in a little while.</p>
<a class="il-light" href="<?=lfE(lfBase())?>">Check again <?=lfIcon('arrow')?></a></main></body></html>
