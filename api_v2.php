<?php
// --- SubHub v7.0 - API v2 Engine ---
header('Content-Type: application/json');

// Helpers, DB, aur Classes ko include karein
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/wallet.class.php';
require_once __DIR__ . '/includes/order.class.php';
require_once __DIR__ . '/includes/fulfilment.php';

$response = [];
$action = $_POST['action'] ?? '';
$api_key = $_POST['key'] ?? '';

try {
    // 1. API Key ko check karein
    if (empty($api_key)) {
        throw new DomainException('API key is missing.');
    }

    $stmt_user = $db->prepare("SELECT * FROM users WHERE status='active' AND api_key = ?");
    $stmt_user->execute([$api_key]);
    $user = $stmt_user->fetch();

    if (!$user) {
        throw new DomainException('Invalid API key.');
    }
    
    $user_id = $user['id'];
    $wallet = new Wallet($db);

    // 2. Action ke hisab se kaam karein
    switch ($action) {
        
        // --- Action: Balance Check ---
        case 'balance':
            $balance = $wallet->getBalance($user_id);
            $response = [
                'balance' => $balance,
                'currency' => 'PKR'
            ];
            break;

        // --- Action: Services List (Yeh 1000x better hai) ---
        case 'services':
            $services_list = [];
            $rates=new RateBook($db,(int)$user_id);
            
            // 1. Subscription Services
            $stmt_subs = $db->query("SELECT v.*, p.name FROM product_variations v JOIN products p ON v.product_id = p.id WHERE v.is_active = 1 AND p.is_active = 1");
            while ($sub = $stmt_subs->fetch()) {
                $services_list[] = [
                    'service' => 'SUB-' . $sub['id'], // 'SUB-' prefix taake ID conflict na ho
                    'name' => "[SUB] " . $sub['name'] . " - " . $sub['type'] . " (" . $sub['duration_months'] . "M)",
                    'category' => 'Digital Subscriptions',
                    'rate' => $rates->subscription($sub['price']),
                    'min' => 1,
                    'max' => 1
                ];
            }
            
            // 2. SMM Services
            $stmt_smm = $db->query("SELECT s.* FROM smm_services s JOIN smm_providers p ON p.id=s.provider_id WHERE p.is_active=1 AND s.is_active=1 AND s.owner_disabled=0 AND s.manually_deleted=0");
            while ($smm = $stmt_smm->fetch()) {
                $services_list[] = [
                    'service' => $smm['id'], // Yeh normal ID hai
                    'name' => $smm['name'],
                    'category' => $smm['category'],
                    'rate'=>$rates->rate($smm),'type'=>$smm['service_type'],'refill'=>(bool)$smm['has_refill'],
                    'cancel'=>(bool)$smm['has_cancel'],'dripfeed'=>(bool)$smm['dripfeed'],
                    'min' => $smm['min'],
                    'max' => $smm['max']
                ];
            }
            $response = $services_list;
            break;

        // --- Action: Place Order (Yeh bhi 1000x better hai) ---
        case 'add':
            $service_id_input = $_POST['service'] ?? '';
            $link = sanitize($_POST['link'] ?? '');
            $quantity = (int)($_POST['quantity'] ?? 0);
            
            if (empty($service_id_input)) {
                throw new DomainException('Service ID is missing.');
            }

            // Check karein ke yeh Subscription hai ya SMM
            if (strpos($service_id_input, 'SUB-') === 0) {
                // YEH SUBSCRIPTION ORDER HAI
                $variation_id = (int)str_replace('SUB-', '', $service_id_input);
                
                $order_class = new Order($db, $wallet);
                $result = $order_class->createOrderFromVariation($user_id, $variation_id);
                
                if ($result['success']) {
                    $response = ['order'=>'SUB-'.$result['order']['id']]; // Order ID wapis bhejein
                } else {
                    throw new DomainException($result['error']);
                }
                
            } else {
                // YEH SMM ORDER HAI
                if (!ctype_digit((string)$service_id_input)) throw new DomainException('Invalid service.');
                $input=$_POST;
                $input['service_id']=$service_id_input;
                $input['request_id']=$_SERVER['HTTP_IDEMPOTENCY_KEY']??($_POST['request_id']??'');
                $receipt=(new Checkout($db,$user_id))->add($input);
                $response=['order'=>$receipt['id'],'charge'=>$receipt['charge']];
            }
            break;
        case 'status':
            $reference=(string)($_POST['order']??'');
            if (!preg_match('/^(SUB-)?([1-9][0-9]*)$/D',$reference,$parts)) throw new DomainException('Invalid order reference.');
            $subscription=$parts[1]!=='';
            $sql=$subscription?'SELECT status,start_at,end_at FROM orders':'SELECT status,start_count,remains,charge,refund_paid FROM smm_orders';
            $row=lfQuery($db,$sql.' WHERE id=? AND user_id=?',[$parts[2],$user_id])->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('Order not found. Use SUB- for subscription orders.');
            $row['status']=ucwords(str_replace('_',' ',$row['status']));
            $response=$row+['currency'=>'PKR','kind'=>$subscription?'subscription':'smm'];
            break;
        case 'refill':
        case 'cancel':
            if (!ctype_digit((string)($_POST['order']??''))) throw new DomainException('Use an SMM order number.');
            $response=lfAfterSale($db,$user_id,(int)$_POST['order'],$action);
            break;
        default:
            throw new DomainException('Invalid action.');
    }
} catch (Throwable $e) {
    $response=['error'=>$e instanceof DomainException?$e->getMessage():'Request could not be completed.'];
}
echo json_encode($response);
