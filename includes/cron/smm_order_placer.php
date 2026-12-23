<?php
require_once __DIR__.'/runner.php';
lfRunJob($db,'smm_order_placer',fn($db)=>lfProcessOrders($db,true));
