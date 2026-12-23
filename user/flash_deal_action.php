<?php
require_once __DIR__.'/../includes/checkout.php';
// user/flash_deal_action.php
// Beast9 - Final v25.0: Natural Flow (Pending -> Cron Processing)

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/wallet.class.php';
// API Class removed intentionally as Cron will handle it

header('Content-Type: application/json');

// 1. Auth Check
if (!isset($_SESSION['user_id'])) { 
    echo json_encode(['status'=>'error', 'msg'=>'Login required']); 
    exit; 
}

$user_id = (int)$_SESSION['user_id'];
$deal_id = (int)$_POST['deal_id'];
$link = trim($_POST['link'] ?? '');
// Get QTY (Default 1000 if missing)
$quantity = (int)($_POST['quantity'] ?? 1000); 



// 2. Fetch Deal Data
$stmt = $db->prepare("SELECT * FROM flash_sales WHERE id = ? AND status='active' AND end_time > NOW()");
$stmt->execute([$deal_id]);
$deal = $stmt->fetch();

if (!$deal) { 
    echo json_encode(['status'=>'error', 'msg'=>'Deal expired or invalid!']); 
    exit; 
}

// 3. Price & Quantity Logic
$total_charge = 0;

if ($deal['type'] == 'smm') {
    // SMM: Validate Limits
    $svc = $db->prepare("SELECT * FROM smm_services WHERE is_active=1 AND id = ?");
    $svc->execute([$deal['item_id']]);
    $limits = $svc->fetch();

    if ($limits && strcasecmp($limits['service_type'],'Package')!==0) {
        if ($quantity < $limits['min']) {
            echo json_encode(['status'=>'error', 'msg'=>"Minimum Quantity is {$limits['min']}"]); 
            exit;
        }
        if ($quantity > $limits['max']) {
            echo json_encode(['status'=>'error', 'msg'=>"Maximum Quantity is {$limits['max']}"]); 
            exit;
        }
    }
    
    // Calculate Price (Rate per 1000)
    if (!$limits) { echo json_encode(['status'=>'error','msg'=>'Service unavailable.']); exit; }
    $total_charge=round((strcasecmp($limits['service_type'],'Package')===0?1:$quantity/1000)*$deal['discounted_price'],2);

} else {
    // Other Types
    $quantity = 1; 
    $total_charge = $deal['discounted_price'];
}

// 4. Check Duplicate Claim
$chk = $db->prepare("SELECT id FROM flash_orders WHERE user_id = ? AND flash_id = ?");
$chk->execute([$user_id, $deal_id]);
if ($chk->fetch()) { 
    echo json_encode(['status'=>'error', 'msg'=>'You have already claimed this deal!']); 
    exit; 
}

// 5. Balance Check
$wallet = new Wallet($db);
$bal = $wallet->getBalance($user_id);
if ($bal < $total_charge) { 
    echo json_encode(['status'=>'error', 'msg'=>'Insufficient Balance. Please deposit funds.']); 
    exit; 
}

// 6. Process Transaction
$db->beginTransaction();
try {
    if ($deal['type']==='smm') {
        $order=(new Checkout($db,$user_id))->add(['service_id'=>$deal['item_id'],'link'=>$link,'quantity'=>$quantity],(float)$deal['discounted_price']);
        $total_charge=$order['charge'];
    } elseif (in_array($deal['type'],['digital','download'],true)) {
        if (!$wallet->addDebit($user_id,$total_charge,'flash_deal',$deal['id'],'Flash sale')) throw new DomainException('Insufficient balance.');
        $code='FL-'.($deal['type']==='digital'?'DG':'DL').'-'.strtoupper(bin2hex(random_bytes(6)));
        lfQuery($db,'INSERT INTO orders(code,user_id,product_id,total_price,unit_price,duration_months,status) VALUES(?,?,?,?,?,0,?)',
            [$code,$user_id,$deal['item_id'],$total_charge,$total_charge,$deal['type']==='digital'?'pending':'completed']);
    } else throw new DomainException('Unknown deal type.');
    lfQuery($db,'INSERT INTO flash_orders(user_id,flash_id,amount_paid) VALUES(?,?,?)',[$user_id,$deal_id,$total_charge]);
    $db->commit();
    echo json_encode(['status'=>'success']);

} catch (Exception $e) {
    $db->rollBack();
    echo json_encode(['status'=>'error', 'msg'=>'Order Failed: ' . $e->getMessage()]);
}
?>