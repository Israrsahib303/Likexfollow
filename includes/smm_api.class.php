<?php
require_once __DIR__.'/connections.php';
class SmmApi
{
    public function __construct(private string $api_url, private string $api_key, private ?Closure $transport=null) {}

    private function connect(string $action, array $post_data = []): string
    {
        try {
            lfProviderHost($this->api_url);
            $post_data['key']=lfReveal($this->api_key,'provider:'.$this->api_url);
            if ($post_data['key']==='') throw new DomainException('Provider key missing.');
            $post_data['action']=$action;
            $body=$this->transport ? ($this->transport)($this->api_url,$post_data)
                : lfProviderTransport($this->api_url,$post_data);
            if (strlen($post_data['key'])>=8 && str_contains($body,$post_data['key'])) throw new DomainException('Unexpected provider response.');
            return $body;
        } catch (Throwable $e) {
            return json_encode(['uncertain'=>true,'error'=>'Provider unavailable. Check the address, key and network.']);
        }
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

        if (isset($data['balance']) && is_numeric($data['balance']) && is_finite((float)$data['balance'])) {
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

        if ((is_int($order_id) || is_string($order_id)) && $order_id && strlen((string)$order_id)<=128) {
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