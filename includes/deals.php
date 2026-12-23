<?php
require_once __DIR__.'/checkout.php';

function lfDealItem(PDO $db,string $type,int $id,bool $lock=false): array {
    $q=match ($type) {
        'smm'=>"SELECT s.*,s.service_rate AS retail,s.base_price AS cost FROM smm_services s JOIN smm_providers p ON s.provider_id=p.id
            WHERE s.id=? AND s.is_active=1 AND s.owner_disabled=0 AND s.manually_deleted=0 AND p.is_active=1 AND s.service_type IN ('Default','Package')",
        'download'=>"SELECT id,name,price AS retail,cost_price AS cost FROM products WHERE id=? AND is_active=1 AND is_digital=1 AND COALESCE(download_link,'')<>''",
        'digital'=>"SELECT p.id,CONCAT(p.name,' · ',v.type,' · ',v.duration_months,' mo') AS name,v.price AS retail,p.cost_price AS cost,v.duration_months
            FROM product_variations v JOIN products p ON p.id=v.product_id WHERE v.id=? AND v.is_active=1 AND v.duration_months>0 AND p.is_active=1 AND p.is_digital=0",
        default=>throw new DomainException('Choose an available item.')
    };
    $s=lfQuery($db,$q.($lock?' FOR UPDATE':''),[$id])->fetch(PDO::FETCH_ASSOC);
    if (!$s || $s['retail']<=0) throw new DomainException('This item is no longer available for a sale.');
    return $s;
}

function lfDealConfig(PDO $db): array {
    return $db->query("SELECT setting_key,setting_value FROM settings WHERE setting_key IN ('flash_deal_cycle','lf_rotate','lf_discount','lf_quantity')")->fetchAll(PDO::FETCH_KEY_PAIR)
        +['flash_deal_cycle'=>24,'lf_rotate'=>0,'lf_discount'=>10,'lf_quantity'=>25];
}

function lfStartDeal(PDO $db,string $type,int $id,int $discount,int $hours,int $limit,bool $rotate=false): int {
    if ($discount<1 || $discount>90 || $hours<1 || $hours>720 || $limit<1 || $limit>100000) throw new DomainException('Check the discount, duration and order limit.');
    return lfAtomic($db,function() use ($db,$type,$id,$discount,$hours,$limit,$rotate) {
        // One transaction serializes staff actions and scheduled rotation.
        $db->query("SELECT id FROM settings WHERE setting_key='site_name' FOR UPDATE")->fetch();
        if ($rotate && $db->query("SELECT id FROM flash_sales WHERE status='active' AND end_time>NOW() AND claimed_count<max_claims LIMIT 1 FOR UPDATE")->fetchColumn()) return 0;
        if ($type==='random') {
            $candidates=lfQuery($db,"SELECT s.id FROM smm_services s JOIN smm_providers p ON p.id=s.provider_id
                WHERE p.is_active=1 AND s.is_active=1 AND s.manually_deleted=0 AND s.owner_disabled=0
                  AND s.service_type IN ('Default','Package') AND s.service_rate*?>s.base_price*1.05
                ORDER BY s.id",[(100-$discount)/100])->fetchAll(PDO::FETCH_COLUMN);
            if (!$candidates) throw new DomainException('No eligible services meet the selected margin.');
            $id=$candidates[random_int(0,count($candidates)-1)];$type='smm';
        }
        $s=lfDealItem($db,$type,$id,true);
        $sale=round($s['retail']*(100-$discount)/100,$type==='smm'?4:2);
        if ($sale<$s['cost']*1.05 || $sale<=0 || $sale>=$s['retail']) throw new DomainException('Choose a smaller discount. Sale prices must cover the recorded cost plus 5%.');
        $db->exec("UPDATE flash_sales SET status='expired' WHERE status='active'");
        lfQuery($db,"INSERT INTO flash_sales(type,item_id,item_name,original_price,discounted_price,start_time,end_time,status,max_claims,claimed_count)
            VALUES(?,?,?,?,?,NOW(),DATE_ADD(NOW(),INTERVAL $hours HOUR),'active',?,0)",
            [$type,$s['id'],mb_substr($s['name'],0,255),$s['retail'],$sale,$limit]);
        $deal=(int)$db->lastInsertId();
        if ($type==='digital') lfQuery($db,'INSERT INTO lf_flash_plans(flash_id,variation_id) VALUES (?,?)',[$deal,$id]);
        return $deal;
    });
}
function lfLiveDeal(PDO $db,int $uid=0,int $id=0,bool $lock=false): ?array {
    $deal=lfQuery($db,"SELECT f.*,TIMESTAMPDIFF(SECOND,NOW(),f.end_time) AS seconds_left FROM flash_sales f
        WHERE f.status='active' AND f.start_time<=NOW() AND f.end_time>NOW() AND f.claimed_count<f.max_claims".
        ($id?' AND f.id=?':'').' ORDER BY f.id DESC LIMIT 1'.($lock?' FOR UPDATE':''),$id?[$id]:[])->fetch(PDO::FETCH_ASSOC);
    if (!$deal) return null;
    if ($uid && lfQuery($db,'SELECT id FROM flash_orders WHERE user_id=? AND flash_id=? LIMIT 1',[$uid,$deal['id']])->fetchColumn()) return null;
    $key=(int)$deal['item_id'];
    if ($deal['type']==='digital') {
        $variation=lfQuery($db,'SELECT variation_id FROM lf_flash_plans WHERE flash_id=?',[$deal['id']])->fetchColumn();
        if ($variation) $key=(int)$variation;
        else $deal['type']='download'; // Legacy digital sales have no subscription plan.
    }
    try { $s=lfDealItem($db,$deal['type'],$key,$lock); }
    catch (DomainException $e) { return null; }
    $smm=$deal['type']==='smm';
    $package=$smm && strcasecmp($s['service_type'],'Package')===0;
    $price=(float)$deal['discounted_price'];
    if ($price<=0 || $price<$s['cost'] || $price>=$s['retail']) return null;
    $regular=(float)$s['retail'];
    if ($uid && $smm) $regular=(new RateBook($db,$uid))->rate($s);
    if ($uid && $deal['type']==='digital') $regular=(new RateBook($db,$uid))->subscription($regular);
    if ($regular<=$price) return null;
    return ['id'=>(int)$deal['id'],'type'=>$deal['type'],'item'=>(int)$s['id'],'name'=>$s['name'],'price'=>$price,
        'regular'=>$regular,'limit'=>(int)$deal['max_claims'],'left'=>$deal['max_claims']-$deal['claimed_count'],
        'seconds'=>(int)$deal['seconds_left'],'end'=>$deal['end_time'],'per_thousand'=>$smm&&!$package,
        'min'=>$smm&&!$package?(int)$s['min']:1,'max'=>$smm&&!$package?(int)$s['max']:1,'months'=>(int)($s['duration_months']??0)];
}
function lfBuyDeal(PDO $db,int $uid,array $input): string {
    return lfAtomic($db,function() use ($db,$uid,$input) {
        $id=(int)($input['deal_id']??0);
        if ($id<1 || !lfQuery($db,"SELECT id FROM users WHERE id=? AND status='active' FOR UPDATE",[$uid])->fetchColumn()) throw new DomainException('Account or sale unavailable.');
        $deal=lfLiveDeal($db,$uid,$id,true);
        if (!$deal) throw new DomainException('This deal is no longer available or has already been claimed. Check your orders.');
        $qty=filter_var($input['quantity']??1,FILTER_VALIDATE_INT);
        if (!$qty || $qty<$deal['min'] || $qty>$deal['max']) throw new DomainException('Quantity outside the displayed limits.');
        $amount=round($deal['price']*($deal['per_thousand']?$qty/1000:1),2);
        if (!is_numeric($input['expected_amount']??'') || (float)$input['expected_amount']!==$amount) throw new DomainException('Review the updated price and try again.');
        if ($deal['type']==='smm') {
            $o=(new Checkout($db,$uid))->add(['service'=>$deal['item'],'quantity'=>$qty,'link'=>$input['link']??'',
                'expected_amount'=>$amount,'request_id'=>'flash-'.$id],$deal['price']);
            $target='smm_history.php?search='.$o['id'];
        } else {
            $download=$deal['type']==='download';
            $code='FL-'.strtoupper(bin2hex(random_bytes(8)));
            lfQuery($db,'INSERT INTO orders(code,user_id,product_id,total_price,unit_price,duration_months,status) VALUES(?,?,?,?,?,?,?)',
                [$code,$uid,$deal['item'],$amount,$amount,$deal['months'],$download?'completed':'pending']);
            $oid=(int)$db->lastInsertId();
            if (!(new Wallet($db))->addDebit($uid,$amount,'flash_deal',$oid,'Flash order '.$code)) throw new DomainException('Insufficient balance.');
            $target=$download?'my_downloads.php':'sub_orders.php';
        }
        if (lfQuery($db,"UPDATE flash_sales SET claimed_count=claimed_count+1 WHERE id=? AND status='active' AND end_time>NOW() AND claimed_count<max_claims",[$id])->rowCount()!==1) throw new DomainException('No claims left.');
        lfQuery($db,'INSERT INTO flash_orders(user_id,flash_id,amount_paid) VALUES(?,?,?)',[$uid,$id,$amount]);
        return $target;
    });
}
