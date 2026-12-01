<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use Trep\B2BBrandAccess\Security\{CheckoutAccessVerifier, CartAuthorizationDenied};

/** Browser checkout boundary; this is deliberately not a webhook authenticator. */
final class CheckoutHookBridge
{
    public function __construct(private readonly CheckoutAccessVerifier $verifier) {}

    public function verify(\Context $context, bool $beforePayment): void
    {
        if (!$context->customer instanceof \Customer || !$context->customer->isLogged()
            || !$context->cart instanceof \Cart) {
            throw new CartAuthorizationDenied('Checkout session denied');
        }
        $shop = (int) $context->shop->id;
        $customer = (int) $context->customer->id;
        $cart = (int) $context->cart->id;
        if ($beforePayment) { $this->verifier->beforePayment($shop, $customer, $cart); }
        else { $this->verifier->enter($shop, $customer, $cart); }
    }
}
