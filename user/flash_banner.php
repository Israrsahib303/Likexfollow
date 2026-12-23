<?php
if (!isset($db,$uid) || !isset($_SESSION['user_id'])) return;
require_once __DIR__.'/../includes/deals.php';
if (isset($_SESSION['lf_sale_error'])) {
    echo '<p class="il-panel" role="alert">'.lfE($_SESSION['lf_sale_error']).'</p>';
    unset($_SESSION['lf_sale_error']);
}
$deal=lfLiveDeal($db,$uid);
if (!$deal) return;
$qty=max($deal['min'],min($deal['max'],$deal['per_thousand']?1000:1));
$total=round($deal['price']*($deal['per_thousand']?$qty/1000:1),2);
?>
<section class="il-panel il-sale" id="sale">
    <div class="il-section-head"><span class="il-kicker"><?=lfIcon('spark',17)?> Flash deal</span><time id="il-clock" datetime="<?=lfE($deal['end'])?>"><?=lfE($deal['end'])?></time></div>
    <h2><?=lfE($deal['name'])?></h2>
    <p><del><?=lfE(formatCurrency($deal['regular']))?></del> <strong><?=lfE(formatCurrency($deal['price']))?></strong><?=$deal['per_thousand']?' per 1,000':''?> · <?=$deal['left']?> left</p>
    <details><summary>Review offer</summary>
    <form class="il-form" method="post" action="flash_deal_action.php">
        <input type="hidden" name="csrf_token" value="<?=generateCsrfToken()?>">
        <input type="hidden" name="deal_id" value="<?=$deal['id']?>">
        <input type="hidden" name="expected_amount" value="<?=$total?>">
        <?php if ($deal['type']==='smm'):?><label>Target link<input type="url" name="link" placeholder="https://…" required maxlength="1000"></label><?php endif;?>
        <?php if ($deal['per_thousand']):?>
        <label>Quantity · <?=$deal['min']?> to <?=$deal['max']?><input type="number" required name="quantity" min="<?=$deal['min']?>" max="<?=$deal['max']?>" value="<?=$qty?>"></label>
        <?php endif;?>
        <small class="il-note">One per customer. The amount below will be deducted from your wallet.</small>
        <button class="il-action">Pay PKR <span id="il-amount"><?=number_format($total,2)?></span> and order</button>
    </form>
    </details>
</section>
<script>
(()=>{
    const box=document.getElementById('sale'),form=box.querySelector('form'),qty=form.elements.quantity;
    if(qty)qty.addEventListener('input',()=>{
        const cents=Math.round((Number(qty.value)*<?=json_encode($deal['price'])?>/1000+Number.EPSILON)*100);
        form.elements.expected_amount.value=(cents/100).toFixed(2);
        document.getElementById('il-amount').textContent=form.elements.expected_amount.value;
        form.querySelector('button').disabled=!(cents>0);
    });
    const end=Date.now()+<?=$deal['seconds']?>*1000;
    const clock=document.getElementById('il-clock');
    const tick=()=>{
        const n=Math.max(0,Math.floor((end-Date.now())/1000));
        if(!n){box.remove();clearInterval(timer);return;}
        clock.textContent=[Math.floor(n/3600),Math.floor(n/60)%60,n%60].map(x=>String(x).padStart(2,'0')).join(':');
    };
    const timer=setInterval(tick,1000);tick();
    form.addEventListener('submit',()=>form.querySelector('button').disabled=true);
})();
</script>
