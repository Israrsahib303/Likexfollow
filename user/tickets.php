<?php
require_once __DIR__.'/../includes/helpers.php';
requireLogin();
$canWorkTickets=lfQuery($db,"SELECT role FROM users WHERE id=? AND status='active'",[(int)$_SESSION['user_id']])->fetchColumn()==='staff'
    && (hasPermission('view_tickets') || hasPermission('reply_tickets'));
$staffInbox=$canWorkTickets && ($_GET['desk']??'')==='1';
require __DIR__.'/../includes/ticket_page.php';
