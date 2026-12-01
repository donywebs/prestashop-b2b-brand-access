<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use Trep\B2BBrandAccess\Security\{CheckoutRequestPolicy, LoginCsrfToken};

/** Store scoped anti-CSRF state in the native encrypted cookie; never invent a valid POST session. */
final class NativeCheckoutSession
{
    public function __construct(private readonly LoginCsrfToken $tokens) {}

    public function prepare(\Cookie $cookie, int $customer, int $cart, string $method,
        array $query, array $post, mixed $headerToken, int $now): string
    {
        $stored = $cookie->b2b_checkout_csrf;
        $issued = $cookie->b2b_checkout_issued;
        (new CheckoutRequestPolicy($this->tokens))->validate($method, $query, $post, $headerToken,
            $stored, $issued, $cookie->b2b_checkout_customer, $cookie->b2b_checkout_cart,
            $customer, $cart, $now);
        if ((string)$cookie->b2b_checkout_customer !== (string)$customer
            || (string)$cookie->b2b_checkout_cart !== (string)$cart
            || !$this->tokens->valid($stored, $stored, $issued, $now)) {
            $state = $this->tokens->issue($now);
            $stored = $state['token'];
            $cookie->b2b_checkout_csrf = $stored;
            $cookie->b2b_checkout_issued = (string)$state['issued'];
            $cookie->b2b_checkout_customer = (string)$customer;
            $cookie->b2b_checkout_cart = (string)$cart;
        }
        return $stored;
    }

    public function invalidate(\Cookie $cookie): void
    {
        unset($cookie->b2b_checkout_csrf, $cookie->b2b_checkout_issued,
            $cookie->b2b_checkout_customer, $cookie->b2b_checkout_cart);
    }
}
