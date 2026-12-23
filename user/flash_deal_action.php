<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/deals.php';
requireLogin();
try {
    if ($_SERVER['REQUEST_METHOD']!=='POST' || !verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh the dashboard and try again.');
    $target=lfBuyDeal($db,(int)$_SESSION['user_id'],$_POST);
    header('Location: '.$target,true,303);
} catch (Throwable $e) {
    $_SESSION['lf_sale_error']=$e instanceof DomainException?$e->getMessage():'Order could not be confirmed. Check your order history.';
    header('Location: index.php#sale',true,303);
}
exit;
