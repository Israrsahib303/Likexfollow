<?php
require_once __DIR__.'/wallet.class.php';

final class RateBook {
    private array $rules=[];
    private float $default;
    public function __construct(PDO $db,int $uid) {
        $this->default=(float)lfQuery($db,'SELECT custom_rate FROM users WHERE id=?',[$uid])->fetchColumn();
        foreach (lfQuery($db,'SELECT target_type,target_id,custom_rate FROM user_custom_rates WHERE user_id=?',[$uid]) as $r) {
            $this->rules[$r['target_type']][(string)$r['target_id']]=(float)$r['custom_rate'];
        }
    }
    public function subscription(float $amount): float {
        return max(0,round($amount*(1+$this->default/100),2));
    }
    public function rate(array $s): float {
        $adjustment=$this->rules['service'][$s['id']] ?? $this->rules['category'][$s['category']]
            ?? $this->rules['provider'][$s['provider_id']] ?? $this->default;
        $price=(float)$s['service_rate'];
        $cost=(float)$s['base_price'];
        return round($cost + max(0,$price-$cost)*max(0,1+$adjustment/100),4);
    }
}

final class Checkout {
    private RateBook $rates;
    public function __construct(private PDO $db,private int $uid) {
        $this->rates=new RateBook($db,$uid);
    }
    public static function quote(array $s,float $rate,int $qty,int $runs=1): array {
        $package=strcasecmp(trim($s['service_type']??''),'Package')===0;
        if ($package && $qty!==1) throw new DomainException('Select one package.');
        if (!$package && ($qty<1 || $qty<(int)$s['min'] || $qty>(int)$s['max'])) throw new DomainException('Quantity outside service limits.');
        if ($runs<1 || $runs>1000 || ($runs>1 && (empty($s['dripfeed']) || $package))) throw new DomainException('Invalid drip-feed settings.');
        $units=$package?1:$qty*$runs/1000;
        $amount=round($rate*$units,2);
        if ($amount<0.01 || $amount>99999999.99) throw new DomainException('Invalid order total.');
        return [$amount,round($s['base_price']*$units,4)];
    }
    public function add(array $in, ?float $saleRate=null): array {
        $uid=$this->uid;
        $db=$this->db;
        $sid=(int)($in['service_id']??$in['service']??0);
        $link=trim((string)($in['link']??''));
        if (strlen($link)>1000 || !filter_var($link,FILTER_VALIDATE_URL) || !in_array(strtolower(parse_url($link,PHP_URL_SCHEME)),['https','http'],true)) {
            throw new DomainException('Enter a valid http or https link.');
        }
        $lines=preg_split('/\R/',trim((string)($in['comments']??'')));
        $comments=implode("\n",array_filter(array_map('trim',$lines),'strlen'));
        $qty=$comments!==''?substr_count($comments,"\n")+1:filter_var($in['quantity']??0,FILTER_VALIDATE_INT);
        $runs=(int)($in['runs']??1);
        $interval=$runs>1?(int)($in['interval']??0):null;
        if ($runs>1 && ($interval<1 || $interval>43200 || $comments!=='')) throw new DomainException('Invalid drip interval or service.');
        $key=trim((string)($in['request_id']??''));
        $digest=hash('sha256',json_encode([$sid,$link,$qty,$comments,$runs,$interval,$saleRate],JSON_THROW_ON_ERROR));
        $key=$key!==''?hash('sha256',$key):null;
        return lfAtomic($db,function() use($db,$uid,$sid,$link,$qty,$comments,$runs,$interval,$key,$digest,$saleRate,$in) {
            if (!lfQuery($db,"SELECT id FROM users WHERE id=? AND status='active' FOR UPDATE",[$uid])->fetchColumn()) throw new DomainException('Account unavailable.');
            if ($key) {
                $existing=lfQuery($db,'SELECT id,charge,request_digest FROM smm_orders WHERE user_id=? AND request_key=? FOR UPDATE',[$uid,$key])->fetch();
                if ($existing) {
                    if ($existing['request_digest']!==$digest) throw new DomainException('Request ID already used with different order details.');
                    return ['id'=>(int)$existing['id'],'charge'=>(float)$existing['charge']];
                }
            }
            $s=lfQuery($db,'SELECT s.* FROM smm_services s JOIN smm_providers p ON p.id=s.provider_id
                WHERE s.id=? AND s.is_active=1 AND s.manually_deleted=0 AND s.owner_disabled=0 AND p.is_active=1 FOR UPDATE',[$sid])->fetch();
            if (!$s) throw new DomainException('Service is unavailable.');
            if (strcasecmp($s['service_type']??'','Custom Comments')===0 && $comments==='') throw new DomainException('Enter one comment per line.');
            if (strlen($comments)>64000) throw new DomainException('Comments are too long.');
            [$charge,$cost]=self::quote($s,$saleRate??$this->rates->rate($s),(int)$qty,$runs);
            if (isset($in['expected_amount']) && abs((float)$in['expected_amount']-$charge)>0.001) throw new DomainException('Price changed. Refresh and confirm the updated price.');
            lfQuery($db,"INSERT INTO smm_orders(user_id,service_id,service_name,link,quantity,comments,charge,cost,cost_locked,status,
                    provider_id,remote_service,request_key,request_digest,runs,interval_minutes,refund_paid)
                    VALUES(?,?,?,?,?,?,?,?,1,'pending',?,?,?,?,?,?,0)",
                [$uid,$sid,$s['name'],$link,$qty,$comments?:null,$charge,$cost,$s['provider_id'],$s['service_id'],$key,$digest,$runs,$interval]);
            $id=(int)$db->lastInsertId();
            if (!(new Wallet($db))->addDebit($uid,$charge,'order',$id,"SMM order #$id")) throw new DomainException('Insufficient balance.');
            return ['id'=>$id,'charge'=>$charge];
        });
    }
}
