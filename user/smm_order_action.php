<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/checkout.php';
requireLogin();
header('Content-Type: application/json');
try {
    if ($_SERVER['REQUEST_METHOD']!=='POST' || empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'],(string)($_POST['csrf_token']??'')) || empty($_POST['request_id'])) {
        throw new DomainException('Refresh the order form and try again.');
    }
    $receipt=(new Checkout($db,(int)$_SESSION['user_id']))->add($_POST);
    echo json_encode(['ok'=>true,'order'=>$receipt['id'],'charge'=>$receipt['charge']]);
} catch (Throwable $e) {
    http_response_code($e instanceof DomainException?422:500);
    echo json_encode(['ok'=>false,'error'=>$e instanceof DomainException?$e->getMessage():'Cannot confirm this order. Check history before retrying.']);
}
