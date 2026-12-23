<?php
require_once __DIR__.'/../includes/helpers.php';
require_once __DIR__.'/../includes/iron_core.php';
requireAdmin();
activateIronCore();
$staffInbox=true;
$panelInbox=true;
require __DIR__.'/../includes/ticket_page.php';
