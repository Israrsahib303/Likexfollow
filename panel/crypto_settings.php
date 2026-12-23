<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/iron_core.php';
requireAdmin();
activateIronCore();
if (!hasPermission('access_settings')) { http_response_code(403);exit; }
$problem='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!verifyCsrfToken((string)($_POST['csrf_token']??''))) throw new DomainException('Refresh the page and try again.');
        $sell=trim((string)($_POST['sell_rate']??''));
        $cost=trim((string)($_POST['cost_rate']??''));
        $open=isset($_POST['status'])?'1':'0';
        foreach ([$sell,$cost] as $value) {
            if ($open==='0' && $value==='') continue;
            if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$value) || (float)$value<=0) throw new DomainException('Enter a positive PKR amount with at most two decimals.');
        }
        lfAtomic($db,function() use ($db,$sell,$cost,$open) {
            foreach (['usdt_sell_rate'=>$sell,'usdt_cost_rate'=>$cost,'usdt_status'=>$open] as $key=>$value) {
                lfQuery($db,"INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)",[$key,$value]);
            }
        });
        $_SESSION['lf_rates_saved']=true;
        header('Location: crypto_settings.php',true,303);exit;
    } catch (DomainException $e) { $problem=$e->getMessage(); }
    catch (Throwable $e) { $problem='The rates could not be saved.'; }
}
$sell=$GLOBALS['settings']['usdt_sell_rate']??'';
$cost=$GLOBALS['settings']['usdt_cost_rate']??'';
$open=($GLOBALS['settings']['usdt_status']??'0')==='1';
include '_header.php';
?>
<main class="il-dash" style="max-width:700px">
    <span class="il-kicker">Exchange desk</span><h1 class="il-heading">USDT rates</h1>
    <?php if ($problem):?><p class="il-panel" role="alert"><?=lfE($problem)?></p><?php endif;?>
    <?php if (isset($_SESSION['lf_rates_saved'])):unset($_SESSION['lf_rates_saved']);?><p role="status">Rates saved.</p><?php endif;?>
    <form class="il-form il-panel" method="post">
        <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
        <label>Selling rate in PKR<input type="number" step=".01" min=".01" name="sell_rate" value="<?=lfE($sell)?>"></label>
        <label>Cost per USDT in PKR<input type="number" step=".01" min=".01" name="cost_rate" value="<?=lfE($cost)?>"></label>
        <output class="il-kicker" id="il-margin"></output>
        <label><input type="checkbox" name="status" value="1" <?=$open?'checked':''?>> Accept new orders</label>
        <p class="il-note">Customers see the rate you set here. Fulfil orders manually, then record a transaction reference. Configure at least one recipient method under Exchanges.</p>
        <button class="il-action">Save rates</button>
    </form>
    <div class="il-actions"><a class="il-light" href="crypto_exchanges.php">Exchanges</a><a class="il-light" href="crypto_orders.php">Orders</a></div>
</main>
<script>
const formRates=document.querySelector('[name=sell_rate]').form;
function updateRate(){
    const sell=formRates.elements.sell_rate.value,cost=formRates.elements.cost_rate.value;
    document.querySelector('#il-margin').textContent=sell && cost?'Gross margin per USDT · PKR '+(sell-cost).toFixed(2):'No quote yet';
}
formRates.addEventListener('input',updateRate);
updateRate();
</script>
<?php include '_footer.php';

