<?php
require_once __DIR__.'/includes/helpers.php';
require_once __DIR__.'/includes/meta.php';
$questions=[
    'How do I place an order?'=>'Choose a service, read its requirements and enter your public link. Check the quantity and total, then confirm once. You can follow progress in Order history.',
    'How is the total calculated?'=>'Most prices are shown per 1,000 units. A package is priced as a single purchase. Drip-feed orders include all runs in the total. Your wallet is charged in PKR.',
    'How do I add funds?'=>'Sign in, open Add funds and choose an available payment method. Use the transaction reference from your receipt. Manual payments require approval before they appear in your wallet.',
    'What if my order is only partly delivered?'=>'When the provider confirms a partial delivery with a remaining quantity, the undelivered share is credited to your wallet. Ask support for help if the count is unclear.',
    'Can I request a refill?'=>'Check whether the service offers refills. Eligible orders can request a refill from Order history after the waiting period of at least 24 hours. Provider terms also apply.',
    'Where can I find my digital purchases?'=>'Sign in to see your subscriptions and downloads. For a problem with a purchase, include the order number in a support ticket.',
    'Can I connect an application?'=>'The API documentation describes the available actions. Keep your private key on your server and never send it to support.'
];
$entities=[];
foreach ($questions as $q=>$a) $entities[]=['@type'=>'Question','name'=>$q,'acceptedAnswer'=>['@type'=>'Answer','text'=>$a]];
lfStart($db,['schema'=>['@type'=>'FAQPage','mainEntity'=>$entities]]);
?>
<main class="il-page il-wrap il-single"><small class="il-kicker">Help center</small><h1 class="il-heading">Frequently asked questions</h1>
<?php foreach ($questions as $q=>$a):?><details class="il-panel"><summary><?=lfE($q)?></summary><p><?=lfE($a)?></p></details><?php endforeach;?>
<div class="il-buttons"><a class="il-action" href="contact.php">Contact me <?=lfIcon('arrow',17)?></a><a href="api-docs.php" class="il-light">API documentation</a></div>
</main><?php lfFinish();
