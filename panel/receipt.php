<?php
require_once __DIR__.'/_auth_check.php';
$name=(string)lfQuery($db,'SELECT screenshot_path FROM payments WHERE id=?',[(int)($_GET['id']??0)])->fetchColumn();
if (!preg_match('/^[A-Za-z0-9_-]+\.(png|jpe?g|webp|gif)$/iD',$name)) {http_response_code(404);exit;}
$path=__DIR__.'/../assets/uploads/'.$name;
if (!is_file($path) || is_link($path)) {http_response_code(404);exit;}
$type=mime_content_type($path);
if (!in_array($type,['image/jpeg','image/png','image/webp','image/gif'],true)) {http_response_code(404);exit;}
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Content-Type: '.$type);
header('X-Content-Type-Options: nosniff');
readfile($path);
