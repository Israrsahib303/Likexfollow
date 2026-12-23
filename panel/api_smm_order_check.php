<?php
require_once __DIR__.'/_auth_check.php';
require_once __DIR__.'/../includes/fulfilment.php';
$result='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf_token']??'')) throw new DomainException('Refresh the page.');
        $result=lfPoll($db,(int)($_POST['id']??0));
    } catch (Throwable $e) {
        $result=$e instanceof DomainException?$e->getMessage():'Check failed. Please retry later.';
    }
}
include '_header.php';
?>
<section class="lf-card"><h1>Check order status</h1>
<form method="post"><input name="csrf_token" type="hidden" value="<?= generateCsrfToken() ?>">
<label>Panel order ID <input name="id" type="number" min="1" required></label>
<button>Check provider</button></form>
<p role="status"><?= sanitize($result) ?></p></section>
<?php include '_footer.php';
