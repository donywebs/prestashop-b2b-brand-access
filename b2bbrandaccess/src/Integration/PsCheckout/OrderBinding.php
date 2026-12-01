<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration\PsCheckout;
use Trep\B2BBrandAccess\Security\{CheckoutAccessVerifier,CartAuthorizationDenied};

/** Browser authorization before provider check/capture; never derives the principal from the payload. */
final class OrderBinding
{
    public function __construct(private readonly \PDO $db,private readonly string $prefix,private readonly CheckoutAccessVerifier $checkout)
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/',$prefix)) {throw new \InvalidArgumentException('Invalid prefix');}
    }
    public function beforeCapture(int $shop,int $customer,int $sessionCart,string $providerOrder): void
    {
        if (!preg_match('/\A[A-Z0-9]{1,64}\z/',$providerOrder) || min($shop,$customer,$sessionCart)<1) { $this->deny(); }
        // Table and fields verified against PsCheckout\Infrastructure\Repository\PayPalOrderRepository.
        $stmt=$this->db->prepare('SELECT id_cart,tags FROM '.$this->prefix.'pscheckout_order WHERE id=? LIMIT 2');
        $stmt->execute([$providerOrder]);$rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)!==1 || (int)$rows[0]['id_cart']!==$sessionCart
            || !is_string($rows[0]['tags']) || str_contains($rows[0]['tags'],'DELETED')) { $this->deny(); }
        $this->checkout->beforePayment($shop,$customer,$sessionCart);
    }
    private function deny(): never {throw new CartAuthorizationDenied('Payment order unavailable');}
}
