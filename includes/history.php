<?php
require_once __DIR__.'/wallet.class.php';

final class OrderHistory {
    public const STATES=[
        'all'=>'All statuses','active'=>'Active','pending'=>'Pending','processing'=>'Processing',
        'in_progress'=>'In progress','completed'=>'Completed','partial'=>'Partial',
        'cancelled'=>'Cancelled','refunded'=>'Refunded','refill'=>'Refill available'
    ];
    public readonly string $status;
    public readonly string $term;
    private string $from=' FROM smm_orders o LEFT JOIN smm_services s ON s.id=o.service_id
        LEFT JOIN smm_providers p ON p.id=s.provider_id WHERE o.user_id=?';
    private array $args;
    public function __construct(private PDO $db,private int $uid,array $query) {
        $this->args=[$uid];
        $this->term=is_string($query['search']??null)?mb_substr(trim($query['search']),0,120):'';
        $status=$query['status']??(($query['filter']??'')==='refill'?'refill':'all');
        $this->status=is_string($status) && isset(self::STATES[$status])?$status:'all';
        if ($this->status==='active') {
            $this->from.=" AND o.status IN ('pending','processing','in_progress')";
        } elseif ($this->status==='refill') {
            $this->from.=" AND o.status='completed' AND s.has_refill=1 AND COALESCE(o.provider_order_id,'') NOT IN ('','0')
                AND COALESCE(o.last_refill_request_at,o.completed_at,o.updated_at)<=NOW()-INTERVAL 24 HOUR
                AND NOT EXISTS (SELECT 1 FROM refill_requests r WHERE r.user_id=o.user_id AND r.order_id=o.id
                    AND r.status IN ('Pending','Refilling'))";
        } elseif ($this->status!=='all') {
            $this->from.=' AND o.status=?';
            $this->args[]=$this->status;
        }
        if ($this->term!=='') {
            $q='%'.strtr($this->term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $this->from.=" AND (o.id=? OR o.link LIKE ? ESCAPE '!' OR s.name LIKE ? ESCAPE '!' OR o.service_name LIKE ? ESCAPE '!')";
            $id=ltrim($this->term,'#');
            array_push($this->args,ctype_digit($id)?(int)$id:0,$q,$q,$q);
        }
    }
    public function url(int $page=1): string {
        return 'smm_history.php?'.http_build_query(['status'=>$this->status,'search'=>$this->term,'page'=>$page]);
    }
    public function totals(): array {
        return lfQuery($this->db,"SELECT COALESCE(SUM(charge-COALESCE(refund_paid,0)),0) AS spent,
            COUNT(CASE WHEN status IN ('pending','processing','in_progress') THEN 1 END) AS active,
            COUNT(CASE WHEN status='completed' THEN 1 END) AS completed
            FROM smm_orders WHERE user_id=?",[$this->uid])->fetch();
    }
    public function count(): int {
        return (int)lfQuery($this->db,'SELECT COUNT(*)'.$this->from,$this->args)->fetchColumn();
    }
    public function orders(int $page): array {
        $offset=max(0,$page-1)*20;
        $sql="SELECT o.*,COALESCE(NULLIF(o.service_name,''),s.name,CONCAT('Service #',o.service_id)) AS title,
            s.has_refill,s.has_cancel,
            (s.is_active=1 AND s.owner_disabled=0 AND s.manually_deleted=0 AND p.is_active=1
                AND COALESCE(s.service_type,'Default') <> 'Custom Comments' AND o.runs=1 AND
                ((COALESCE(s.service_type,'Default')='Package' AND o.quantity=1) OR
                 (COALESCE(s.service_type,'Default')<>'Package' AND o.quantity BETWEEN s.min AND s.max))) AS can_repeat,
            TIMESTAMPDIFF(SECOND,NOW(),DATE_ADD(COALESCE(o.last_refill_request_at,o.completed_at,o.updated_at),INTERVAL 24 HOUR)) AS wait_seconds,
            EXISTS (SELECT 1 FROM refill_requests r WHERE r.user_id=o.user_id AND r.order_id=o.id AND r.status IN ('Pending','Refilling')) AS refilling";
        return lfQuery($this->db,$sql.$this->from." ORDER BY o.id DESC LIMIT 20 OFFSET $offset",$this->args)->fetchAll();
    }
    public function export(): never {
        $rows=lfQuery($this->db,"SELECT o.id,o.created_at,COALESCE(NULLIF(o.service_name,''),s.name),o.quantity,
            o.runs,o.status,o.charge,o.refund_paid".$this->from.' ORDER BY o.id DESC LIMIT 10000',$this->args);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="orders-'.date('Y-m-d').'.csv"');
        $f=fopen('php://output','wb');
        fputcsv($f,['ID','Date','Service','Units per run','Runs','Status','Charged PKR','Recorded refund PKR'],',','"','');
        while ($row=$rows->fetch(PDO::FETCH_NUM)) {
            if (preg_match('/^\s*[=+@-]/u',(string)$row[2])) $row[2]="'".$row[2];
            fputcsv($f,$row,',','"','');
        }
        fclose($f);
        exit;
    }
    // Zero is also the legacy default before a provider sends any counts.
    public static function progress(array $o): array {
        $qty=max(0,(int)$o['quantity'])*max(1,(int)($o['runs']??1));
        $left=(int)$o['remains'];
        $state=$o['status'];
        $left=match($state) {
            'pending','cancelled'=>$qty,
            'completed'=>0,
            'in_progress','partial','processing'=>$left>0 && $left<=$qty?$left:null,
            default=>null
        };
        $done=$left===null?null:$qty-$left;
        $pct=$qty && $done!==null?(int)round(100*$done/$qty):null;
        return [$done,$left,$pct];
    }
}

