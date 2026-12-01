<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use Trep\B2BBrandAccess\Security\CartAccessVerifier;
use Trep\B2BBrandAccess\Security\CartAuthorizationDenied;

final class CartHookBridge
{
    public function __construct(private readonly CartAccessVerifier $verifier) {}

    public function quantity(array $params, \Context $context): void
    {
        $cart=$params['cart']??null;
        $product=$params['product']??null;
        if (!$cart instanceof \Cart || !$product instanceof \Product
            || !$context->customer || !$context->customer->isLogged()) { $this->deny(); }
        $shop=$this->id($context->shop->id??null);
        if ($this->id($cart->id_shop)!==$shop) { $this->deny(); }
        $this->verifier->verify($shop,$this->id($context->customer->id),$this->id($cart->id),$this->id($product->id));
    }

    /** Use the Order object's cart, never the possibly stale Context cart in payment callbacks. */
    public function order(array $params): void
    {
        $order=$params['object']??null;
        if (!$order instanceof \Order) { $this->deny(); }
        $this->verifier->verify($this->id($order->id_shop),$this->id($order->id_customer),$this->id($order->id_cart));
    }

    private function id(mixed $value): int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/\A[1-9][0-9]*\z/',$value))) { $this->deny(); }
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id===false) { $this->deny(); }
        return $id;
    }

    private function deny(): never { throw new CartAuthorizationDenied('Cart authorization denied'); }
}
