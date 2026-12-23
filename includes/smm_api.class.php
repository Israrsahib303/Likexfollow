<?php
/**
 * SMM API Helper Class (Final Fixed v3)
 * Supports 'order', 'id', and 'order_id' keys from providers
 */
class SmmApi
{
    private $api_url;
    private $api_key;

    public function __construct($api_url, $api_key)
    {
        $this->api_url = rtrim($api_url, '/');
        $this->api_key = $api_key;
    }

    private function connect($action, $post_data = [])
    {
        $post_data['key'] = $this->api_key;
        $post_data['action'] = $action;

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
        curl_setopt($ch, CURLOPT_USERAGENT, 'SubHub-SMM-Script');
        curl_setopt($ch, CURLOPT_TIMEOUT, 18); 
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true); 
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        
        if (curl_errno($ch)) {
            $error_msg = curl_error($ch);
            curl_close($ch);
            return json_encode(['uncertain'=>true,'error' => 'cURL Error: ' . $error_msg]);
        }
        
        curl_close($ch);

        if ($http_code != 200) {
             return json_encode(['uncertain'=>true,'error' => 'API returned HTTP code ' . $http_code]);
        }
        
        return $response;
    }

    public function getServices()
    {
        $response = $this->connect('services');
        $data = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return ['success' => false, 'error' => 'Failed to decode API response.', 'response' => $response];
        }
        
        if (!$data || !array_is_list($data)) return ['success'=>false,'error'=>'No complete catalog returned.'];
        foreach ($data as $service) {
            if (!is_array($service) || !isset($service['service'],$service['name'],$service['category'],$service['min'],$service['max'],$service['rate']) ||
                !is_numeric($service['rate']) || (int)$service['service']<=0) return ['success'=>false,'error'=>'Incomplete catalog.'];
        }
        return ['success' => true, 'services' => $data];
    }
    
    // Fix: Balance check wrapper
    public function balance()
    {
        return $this->getBalance();
    }

    public function getBalance()
    {
        $response = $this->connect('balance');
        $data = json_decode($response, true);

        if (isset($data['balance'])) {
             return ['success' => true, 'balance' => $data['balance'], 'currency' => $data['currency'] ?? 'USD'];
        }
        
        return ['success' => false, 'error' => $data['error'] ?? 'Invalid balance response'];
    }

    public function placeOrder($service_id, $link, $quantity, $drip_feed_data = null, $comments = null)
    {
        $post_data = [
            'service' => $service_id,
            'link' => $link,
            'quantity' => $quantity
        ];
        
        if ($drip_feed_data) {
            $post_data['dripfeed'] = 'yes';
            $post_data['runs'] = $drip_feed_data['runs'];
            $post_data['interval'] = $drip_feed_data['interval'];
        }

        if ($comments) {
            $post_data['comments'] = $comments;
        }

        $response = $this->connect('add', $post_data);
        $data = json_decode($response, true);

        // 🔥 FINAL FIX: Check ALL possible ID keys
        // Providers return: 'order', 'id', or 'order_id'
        $order_id = $data['order'] ?? $data['id'] ?? $data['order_id'] ?? null;

        if ($order_id) {
            // Return 'order' key specifically for consistency
            return ['success' => true, 'order' => $order_id, 'provider_order_id' => $order_id];
        }
        
        $reason=(string)($data['error']??'');
        $definite=empty($data['uncertain']) && preg_match('/^(invalid (service|link|quantity)|service not found|incorrect service|insufficient funds|not enough funds|quantity less than minimum)/i',$reason);
        return ['success'=>false,'rejected'=>(bool)$definite,'error'=>$reason?:'Unknown submission result'];
    }

    public function getOrderStatus($provider_order_id)
    {
        $response = $this->connect('status', ['order' => $provider_order_id]);
        $data = json_decode($response, true);
        
        if (isset($data['status'])) {
            return ['success' => true, 'status_data' => $data];
        }
        
        return ['success' => false, 'error' => $data['error'] ?? 'Failed to get status'];
    }

    public function refillOrder($provider_order_id)
    {
        $response = $this->connect('refill', ['order' => $provider_order_id]);
        $data = json_decode($response, true);

        if (isset($data['refill']) || isset($data['refill_id']) || (isset($data['status']) && $data['status'] == 'Success')) {
            return ['success' => true, 'refill_id' => $data['refill'] ?? $data['refill_id'] ?? 'OK'];
        }
        
        return ['success' => false, 'error' => $data['error'] ?? 'Refill failed'];
    }
    
    public function refillStatus($remote) {
        $result=json_decode($this->connect('refill_status',['refill'=>$remote]),true);
        return match(strtolower($result['status']??'')) {
            'completed','complete'=>'Completed',
            'rejected','cancelled','canceled','error'=>'Rejected',
            'pending','in progress','refilling'=>'Refilling',
            default=>null
        };
    }
    public function cancelOrder($provider_order_id)
    {
        $response = $this->connect('cancel', ['order' => $provider_order_id]);
        $data = json_decode($response, true);

        if (isset($data['order']) || (isset($data['status']) && $data['status'] == 'Success') ) {
            return ['success' => true];
        }
        
        return ['success' => false, 'error' => $data['error'] ?? 'Cancel failed'];
    }
}
?>