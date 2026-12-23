<?php
require_once __DIR__.'/runner.php';
lfRunJob($db,'smm_status_sync',fn($db)=>lfProcessOrders($db,false));
