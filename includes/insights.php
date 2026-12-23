<?php
require_once __DIR__.'/checkout.php';
require_once __DIR__.'/brand.php';

// Sales and refunds are grouped by order day, not by the later settlement day.
function lfActivity(PDO $db,?int $uid,int $width=7): array {
    if (!in_array($width,[7,14,30],true)) $width=7;
    $today=$db->query('SELECT CURDATE()')->fetchColumn();
    $from=(new DateTimeImmutable($today))->modify('-'.($width-1).' days');
    $args=[$from->format('Y-m-d')];
    $mine=$uid===null?'':' AND user_id=?';
    if ($uid!==null) $args[]=$uid;
    $rows=lfQuery($db,"SELECT DATE(created_at) d,COUNT(*) AS n,
            SUM(CASE WHEN status IN ('completed','partial') THEN GREATEST(charge-COALESCE(refund_paid,0),0) ELSE 0 END) net,
            SUM(CASE WHEN status='partial' AND refund_paid IS NULL THEN 1 ELSE 0 END) legacy
            FROM smm_orders WHERE created_at>=? $mine GROUP BY DATE(created_at)",$args)->fetchAll(PDO::FETCH_ASSOC);
    $index=array_column($rows,null,'d');
    $points=[];
    for($i=0;$i<$width;$i++) {
        $day=$from->modify("+$i days");
        $r=$index[$day->format('Y-m-d')]??[];
        $points[]=['label'=>$day->format('j M'),'n'=>(int)($r['n']??0),
            'net'=>(float)($r['net']??0),'value'=>formatCurrency($r['net']??0)];
    }
    return ['points'=>$points,'count'=>array_sum(array_column($points,'n')),
            'total'=>formatCurrency(array_sum(array_column($points,'net'))),
            'legacy'=>(int)array_sum(array_column($rows,'legacy'))];
}
function lfChart(array $series,bool $personal=false): void {
    $width=count($series['points']);
    ?>
    <section class="il-panel il-chart" data-enter>
        <div class="il-section-head"><h2>Order activity</h2>
            <label><select id="il-window" aria-label="Activity date range">
                <?php foreach ([7,14,30] as $days):?><option value="<?=$days?>" <?=$days===$width?'selected':''?>><?=$days?> days</option><?php endforeach;?>
            </select></label>
        </div>
        <div class="il-metrics">
            <button type="button" data-metric="n" aria-pressed="true">Orders <b id="il-count"><?=$series['count']?></b></button>
            <button type="button" data-metric="net" aria-pressed="false"><?=$personal?'Net spend':'Net sales'?> <b id="il-volume"><?=lfE($series['total'])?></b></button>
        </div>
        <div class="il-bars" id="il-bars" aria-label="Daily activity"></div>
        <div class="il-axis"><span id="il-from"><?=lfE($series['points'][0]['label'])?></span><output id="il-day"></output><span>Today</span></div>
        <p class="il-note" id="il-reconcile" <?=$series['legacy']?'':'hidden'?>>Older partial orders may include unreconciled refunds.</p>
        <small class="il-note">Totals include completed and partial orders after recorded refunds, grouped by order date.</small>
        <script type="application/json" id="il-series"><?=json_encode($series,JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
    </section>
    <script defer src="<?=lfE(lfAsset('assets/js/activity.js'))?>"></script>
    <?php
}
function lfBuyerStats(PDO $db,int $uid): array {
    $profile=lfQuery($db,"SELECT name,balance FROM users WHERE id=? AND status='active'",[$uid])->fetch(PDO::FETCH_ASSOC);
    if (!$profile) throw new DomainException('Account unavailable');
    $stats=lfQuery($db,"SELECT COUNT(*) total,COALESCE(SUM(status IN ('in_progress','pending')),0) active,
        COALESCE(SUM(status='completed'),0) complete FROM smm_orders WHERE user_id=?",[$uid])->fetch(PDO::FETCH_ASSOC);
    $rows=lfQuery($db,"SELECT id,COALESCE(NULLIF(service_name,''),'Service order') AS name,charge,quantity,status
        FROM smm_orders WHERE user_id=? ORDER BY id DESC LIMIT 5",[$uid])->fetchAll(PDO::FETCH_ASSOC);
    $orders=[];
    foreach ($rows as $o) {
        $orders[]=['id'=>(int)$o['id'],'name'=>$o['name'],'state'=>ucfirst(str_replace('_',' ',$o['status'])),'amount'=>formatCurrency($o['charge'])];
    }
    return ['balance'=>formatCurrency($profile['balance']),'name'=>$profile['name']?:'Customer',
        'count'=>(int)$stats['total'],'completed'=>(int)$stats['complete'],'active'=>(int)$stats['active'],
        'orders'=>$orders,'time'=>$db->query("SELECT DATE_FORMAT(NOW(),'%H:%i:%s')")->fetchColumn()];
}
function lfBuyerLinks(): array {
    $items=[
        'index.php'=>['home','Overview','Your wallet and recent orders'],
        'smm_order.php'=>['plus','New order','Choose a service and quantity'],
        'smm_history.php'=>['order','Order history','Track orders or request a refill'],
        'add-funds.php'=>['wallet','Add funds','Deposit to your wallet'],
        'wallet.php'=>['chart','Wallet activity','Review credits, debits and refunds'],
        'favorites.php'=>['bookmark','Saved services','Your personal shortlist'],
        'mass_order.php'=>['layers','Mass order','Submit multiple orders'],
        'smm_dashboard.php'=>['chart','Order analytics','Check delivery progress'],
        'sub_dashboard.php'=>['bag','Subscriptions','Explore digital plans'],
        'sub_orders.php'=>['clock','Subscription orders','Track plan details'],
        'downloads.php'=>['down','Digital store','Browse downloads'],
        'my_downloads.php'=>['down','My downloads','Your purchased files'],
        'p2p_trading.php'=>['wallet','P2P trading','View available exchanges'],
        'crypto_history.php'=>['clock','Exchange history','Track crypto requests'],
        'refills.php'=>['layers','Refills','Follow your refill requests'],
        'transfer.php'=>['send','Transfer','Send balance to another account'],
        'tickets.php'=>['support','Support tickets','Ask about an order or payment'],
        'api.php'=>['code','API access','Connect your application'],
        'receipt_maker.php'=>['order','Receipt maker','Prepare a payment receipt'],
        'about.php'=>['user','About','Read the owner profile'],
        'tools.php'=>['grid','Creator tools','Work with links, text and images'],
        'rent_panel.php'=>['home','Rent a panel','Request a branded panel'],
        'tutorials.php'=>['order','Tutorials','Learn how to use the panel'],
        'updates.php'=>['chart','Service updates','Check recent catalog changes'],
        'earn.php'=>['send','Video rewards','Submit a video for review'],
        'profile.php'=>['user','My profile','Edit your account information'],
        '../services.php'=>['layers','Service catalog','Search by name, category or ID'],
        '../faq.php'=>['support','Help center','Frequently asked questions'],
        '../index.php'=>['home','Visit website','Open the public homepage']
    ];
    if (($GLOBALS['settings']['ai_tools_enabled']??'1')==='1') $items['ai_tools.php']=['spark','AI tools','Open the assistant'];
    if (($GLOBALS['settings']['daily_spin_enabled']??'0')==='1') $items['spin_wheel.php']=['spark','Daily spin','Open your reward wheel'];
    return $items;
}
function lfFinder(array $links): void {
    ?>
    <dialog id="il-find" aria-label="Find a page">
      <div class="il-finder-head"><?=lfIcon('search')?><input type="search" aria-label="Search pages" placeholder="Find a page or action" autocomplete="off">
      <form method="dialog"><button aria-label="Close" class="il-light">Esc</button></form></div>
      <div class="il-results">
      <?php foreach ($links as $link=>[$icon,$label,$caption]): ?>
        <a class="il-path" href="<?=lfE($link)?>"><span class="il-badge"><?=lfIcon($icon,19)?></span><span><b><?=lfE($label)?></b><small><?=lfE($caption)?></small></span><?=lfIcon('arrow',17)?></a>
      <?php endforeach;?>
      <p hidden>No matching pages.</p>
      </div>
    </dialog>
    <?php
}

