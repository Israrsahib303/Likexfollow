<?php
require_once __DIR__.'/runner.php';
require_once dirname(__DIR__).'/deals.php';
lfRunJob($db,'rotate_flash',function(PDO $db) {
    $cfg=lfDealConfig($db);
    if (!$cfg['lf_rotate']) return [0,0];
    try {
        $id=lfStartDeal($db,'random',0,(int)$cfg['lf_discount'],(int)$cfg['flash_deal_cycle'],(int)$cfg['lf_quantity'],true);
        return [$id?1:0,0];
    } catch (DomainException $e) { return [0,1]; }
});

