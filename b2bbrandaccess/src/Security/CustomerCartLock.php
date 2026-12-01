<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;
/** Held on the primary PDO connection through native init and module cart writes. */
final class CustomerCartLock
{
    private bool $held=false;
    private string $key;
    public function __construct(private readonly \PDO $db,string $prefix,int $shop,int $customer)
    {
        if(min($shop,$customer)<1){throw new \InvalidArgumentException('Invalid lock principal');}
        $this->key='b2b:'.substr(hash('sha256',$prefix.':'.$shop.':'.$customer),0,48);
        $q=$db->prepare('SELECT GET_LOCK(?, 5)');
        if(!$q || !$q->execute([$this->key]) || (int)$q->fetchColumn()!==1){throw new \RuntimeException('Cart busy');}
        $this->held=true;
        register_shutdown_function([$this,'release']);
    }
    public function release(): void
    {
        if(!$this->held){return;}$this->held=false;
        try{$q=$this->db->prepare('SELECT RELEASE_LOCK(?)');if($q){$q->execute([$this->key]);}}
        catch(\Throwable $error){error_log('b2bbrandaccess: cart lock release failed');}
    }
}
