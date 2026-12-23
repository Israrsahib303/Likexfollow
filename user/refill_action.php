<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/fulfilment.php';
requireLogin();
header('Content-Type: application/json');
try {
    if (!verifyCsrfToken($_POST['csrf_token']??'')) throw new DomainException('Refresh the form.');
    $result=lfAfterSale($db,$_SESSION['user_id'],(int)($_POST['order_id']??0),'refill');
    $response=['status'=>'success']+$result;
} catch (Throwable $e) {
    $response=['status'=>'error','message'=>$e instanceof DomainException?$e->getMessage():'Unable to confirm the refill. Check your history.'];
}
echo json_encode($response+['csrf'=>generateCsrfToken()]);
