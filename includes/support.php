<?php
require_once __DIR__.'/wallet.class.php';

final class SupportInbox {
    public const TOPICS=['Order issue','Refill request','Payment issue','Account help','Other'];
    public const STATES=['all'=>'All tickets','pending'=>'Awaiting support','answered'=>'Answered','closed'=>'Closed'];
    public readonly bool $canReply;
    public readonly bool $canSeeOrders;
    public function __construct(private PDO $db,private int $uid,private bool $staff=false) {
        $actor=lfQuery($db,"SELECT role,permissions,is_admin FROM users WHERE id=? AND status='active'",[$uid])->fetch();
        if (!$actor) throw new DomainException('Account unavailable.');
        $permissions=json_decode($actor['permissions']??'[]',true);
        if (!is_array($permissions)) $permissions=[];
        $admin=$actor['role']==='admin';
        if ($staff && !$admin && (!$actor['is_admin'] || $actor['role']!=='staff' ||
              !array_intersect(['view_tickets','reply_tickets'],$permissions))) throw new DomainException('Access denied.');
        $this->canReply=!$staff || $admin || in_array('reply_tickets',$permissions,true);
        $this->canSeeOrders=!$staff || $admin || in_array('view_orders',$permissions,true);
    }
    public function order(int $id): array {
        $o=lfQuery($this->db,"SELECT id,status,service_name FROM smm_orders WHERE id=? AND user_id=?",[$id,$this->uid])->fetch();
        if (!$o) throw new DomainException('Order unavailable.');
        return $o;
    }
    public function thread(int $id,bool $lock=false): array {
        $row=lfQuery($this->db,"SELECT t.*,u.email FROM tickets t JOIN users u ON u.id=t.user_id WHERE t.id=?".
            ($this->staff?'':' AND t.user_id=?').($lock?' FOR UPDATE':''),$this->staff?[$id]:[$id,$this->uid])->fetch();
        if (!$row) throw new DomainException('Ticket unavailable.');
        return $row;
    }
    public function messages(int $id,int $before=0): array {
        $this->thread($id);
        $rows=lfQuery($this->db,"SELECT id,sender,message,created_at FROM ticket_messages WHERE ticket_id=?".
            ($before>0?' AND id<?':'').' ORDER BY id DESC LIMIT 51',$before>0?[$id,$before]:[$id])->fetchAll();
        $older=count($rows)>50;
        if ($older) array_pop($rows);
        return [array_reverse($rows),$older];
    }
    public function listing(string $state,string $q,int $page): array {
        $from=' FROM tickets t JOIN users u ON u.id=t.user_id WHERE 1=1';
        $args=[];
        if (!$this->staff) { $from.=' AND t.user_id=?'; $args[]=$this->uid; }
        if (isset(self::STATES[$state]) && $state!=='all') { $from.=' AND t.status=?'; $args[]=$state; }
        if ($q!=='') {
            $like='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $id=ltrim($q,'#');
            $id=ctype_digit($id)?(int)$id:0;
            $from.=" AND (t.id=? OR t.smm_order_id=? OR t.subject LIKE ? ESCAPE '!'";
            array_push($args,$id,$id,$like);
            if ($this->staff) { $from.=" OR u.email LIKE ? ESCAPE '!'"; $args[]=$like; }
            $from.=')';
        }
        $total=(int)lfQuery($this->db,'SELECT COUNT(*)'.$from,$args)->fetchColumn();
        $pages=max(1,(int)ceil($total/15));
        $page=max(1,min($pages,$page));
        $offset=($page-1)*15;
        $rows=lfQuery($this->db,"SELECT t.*,u.email".$from." ORDER BY t.updated_at DESC,t.id DESC LIMIT 15 OFFSET $offset",$args)->fetchAll();
        return [$rows,$page,$pages,$total];
    }
    public function submit(string $action,int $id,string $body,string $topic='',int $order=0): int {
        $body=trim($body);
        if (!$this->canReply) throw new DomainException('Read-only access.');
        if ($action!=='close' && ($body==='' || mb_strlen($body)>5000)) throw new DomainException('Write a message of up to 5,000 characters.');
        return lfAtomic($this->db,function() use ($action,$id,$body,$topic,$order) {
            if ($action==='new' && !$this->staff) {
                if (!in_array($topic,self::TOPICS,true)) throw new DomainException('Choose a subject.');
                if ($order) $this->order($order);
                lfQuery($this->db,"INSERT INTO tickets(user_id,subject,smm_order_id,status) VALUES(?,?,?,'pending')",[$this->uid,$topic,$order?:null]);
                $id=(int)$this->db->lastInsertId();
            } else {
                $row=$this->thread($id,true);
                if ($row['status']==='closed') throw new DomainException('This ticket is closed.');
                if ($action==='close' && $this->staff) {
                    lfQuery($this->db,"UPDATE tickets SET status='closed',updated_at=NOW() WHERE id=?",[$id]);
                    return $id;
                }
                if ($action!=='reply') throw new DomainException('Unknown request.');
                lfQuery($this->db,'UPDATE tickets SET status=?,updated_at=NOW() WHERE id=?',[$this->staff?'answered':'pending',$id]);
            }
            lfQuery($this->db,'INSERT INTO ticket_messages(ticket_id,sender,message) VALUES(?,?,?)',[$id,$this->staff?'admin':'user',$body]);
            return $id;
        });
    }
}
