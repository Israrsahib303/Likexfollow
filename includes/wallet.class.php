<?php
function lfQuery(PDO $db, string $sql, array $args=[]): PDOStatement {
    $stmt=$db->prepare($sql);
    $stmt->execute($args);
    return $stmt;
}

// Nested operations join their caller's transaction. Only its owner may commit.
function lfAtomic(PDO $db, callable $body) {
    if ($db->inTransaction()) return $body();
    $db->beginTransaction();
    try {
        $result=$body();
        $db->commit();
        return $result;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

final class Wallet {
    public function __construct(private PDO $db) {}
    public function getBalance($user_id) {
        return (float)lfQuery($this->db,'SELECT balance FROM users WHERE id=?',[$user_id])->fetchColumn();
    }
    public function addCredit($user_id,$amount,$ref_type,$ref_id,$note='') {
        return $this->post('credit',$user_id,$amount,$ref_type,$ref_id,$note);
    }
    public function addDebit($user_id,$amount,$ref_type,$ref_id,$note='') {
        return $this->post('debit',$user_id,$amount,$ref_type,$ref_id,$note);
    }
    private function post($kind,$uid,$amount,$ref,$id,$note): bool {
        $db=$this->db;
        if (!is_numeric($amount) || !is_finite((float)$amount) || $amount<0 || $amount>99999999.99) {
            throw new DomainException('Invalid wallet amount.');
        }
        $value=number_format((float)$amount,2,'.','');
        if ($value==='0.00') throw new DomainException('The amount must be at least 0.01 PKR.');
        return lfAtomic($db,function() use($db,$kind,$uid,$value,$ref,$id,$note) {
            $balance=lfQuery($db,'SELECT balance FROM users WHERE id=? FOR UPDATE',[$uid])->fetchColumn();
            if ($balance===false) throw new DomainException('Wallet not found.');
            if ($kind==='debit' && $balance < $value) return false;
            lfQuery($db,'UPDATE users SET balance=balance+? WHERE id=?',[$kind==='debit'?'-'.$value:$value,$uid]);
            lfQuery($db,'INSERT INTO wallet_ledger(user_id,type,amount,ref_type,ref_id,note) VALUES (?,?,?,?,?,?)',
                [$uid,$kind,$value,$ref,$id,mb_substr($note,0,255)]);
            return true;
        });
    }
    public function transfer(int $sender,int $receiver,float $amount): int {
        $db=$this->db;
        if ($sender===$receiver) throw new DomainException('Choose a different recipient.');
        return lfAtomic($db,function() use($db,$sender,$receiver,$amount) {
            foreach ([min($sender,$receiver),max($sender,$receiver)] as $id) {
                if (!lfQuery($db,"SELECT id FROM users WHERE id=? AND status='active' FOR UPDATE",[$id])->fetchColumn()) {
                    throw new DomainException('Account unavailable.');
                }
            }
            lfQuery($db,'INSERT INTO transfers(sender_id,receiver_id,amount) VALUES(?,?,?)',[$sender,$receiver,round($amount,2)]);
            $id=(int)$db->lastInsertId();
            if (!$this->addDebit($sender,$amount,'transfer',$id,'Sent transfer')) throw new DomainException('Insufficient balance.');
            $this->addCredit($receiver,$amount,'transfer',$id,'Received transfer');
            return $id;
        });
    }
}
