<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: application/json');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD']!=='POST') {header('Allow: POST');http_response_code(405);exit('{"error":"POST required"}');}
if (strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json') {
    http_response_code(415);exit('{"error":"JSON required"}');
}
try {
    require_once __DIR__.'/includes/payment_events.php';
    require_once __DIR__.'/includes/db.php';
    $result=lfPaymentEvent($db,(int)($_GET['method']??0),file_get_contents('php://input',false,null,0,8193),
        $_SERVER['HTTP_X_LF_TIMESTAMP']??'',$_SERVER['HTTP_X_LF_SIGNATURE']??'');
    echo json_encode(['result'=>$result]);
} catch (DomainException $e) {
    http_response_code(in_array($e->getCode(),[401,409,422],true)?$e->getCode():409);
    echo '{"error":"Confirmation declined"}';
} catch (Throwable $e) {
    http_response_code(503);
    error_log('Merchant callback unavailable: '.get_class($e).' '.$e->getCode());
    echo '{"error":"Unable to confirm settlement"}';
}
