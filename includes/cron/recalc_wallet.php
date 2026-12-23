<?php
require_once __DIR__.'/runner.php';
// Audit only. Legacy wallet history may not contain opening balances, transfers or renewals.
lfRunJob($db,'wallet_recalc',function($db) {
    $result=$db->query("SELECT COUNT(*) total,COALESCE(SUM(u.balance<>COALESCE(l.net,0)),0) drift
        FROM users u LEFT JOIN (SELECT user_id,SUM(IF(type='credit',amount,-amount)) net FROM wallet_ledger GROUP BY user_id) l ON u.id=l.user_id")->fetch();
    return [$result['total'],$result['drift']];
});
