<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;

/** Browser-only native checkout policy. Payment webhooks must use their provider's authenticator. */
final class CheckoutRequestPolicy
{
    public function __construct(private readonly LoginCsrfToken $tokens) {}

    public function validate(string $method, array $query, array $post, mixed $headerToken,
        mixed $storedToken, mixed $issued, mixed $storedCustomer, mixed $storedCart,
        int $customer, int $cart, int $now): void
    {
        if (!in_array($method, ['GET', 'HEAD', 'POST'], true) || $customer < 1 || $cart < 1) {
            $this->deny();
        }
        // A browser checkout route cannot become an arbitrary core action or a payment callback.
        foreach (['submitReorder','submitCreate','submitLogin','submitAccount','submitGuestAccount',
            'mylogout','logout','add','delete','update','submitDiscount','deleteDiscount','free_order',
            'recover_cart','token_cart','id_cart','id_customer','id_shop','id_shop_group'] as $key) {
            if (array_key_exists($key, $query) || array_key_exists($key, $post)) { $this->deny(); }
        }
        foreach (['action', 'ajax'] as $key) {
            if (isset($query[$key], $post[$key]) && $query[$key] !== $post[$key]) { $this->deny(); }
        }
        $action = $post['action'] ?? $query['action'] ?? null;
        if ($action !== null && !in_array($action, ['addressForm','selectDeliveryOption','checkCartStillOrderable'], true)) {
            $this->deny();
        }
        $ajax = $post['ajax'] ?? $query['ajax'] ?? null;
        if ($ajax !== null && !in_array($ajax, ['1',1,true], true)) { $this->deny(); }
        if ($action !== null && $ajax === null) { $this->deny(); }
        // Do not let GET parameters mutate a cart through Tools::getAllValues().
        foreach (['saveAddress','submitAddress','confirm-addresses','confirmDeliveryOption','deleteAddress',
            'delivery_option','delivery_message','recyclable','gift','gift_message'] as $key) {
            if (array_key_exists($key, $query)) { $this->deny(); }
            if ($method !== 'POST' && array_key_exists($key, $post)) { $this->deny(); }
        }
        if ($action === 'selectDeliveryOption' && $method !== 'POST') { $this->deny(); }
        if ($method !== 'POST' && $post !== []) { $this->deny(); }
        // CSRF credentials are never accepted from or reflected into URLs.
        if (array_key_exists('b2b_checkout_csrf', $query)) { $this->deny(); }
        if ($method !== 'POST') { return; }
        $submitted = $post['b2b_checkout_csrf'] ?? $headerToken;
        if (isset($post['b2b_checkout_csrf']) && $headerToken !== null
            && $post['b2b_checkout_csrf'] !== $headerToken) { $this->deny(); }
        if (!$this->sameId($storedCustomer, $customer) || !$this->sameId($storedCart, $cart)
            || !$this->tokens->valid($submitted, $storedToken, $issued, $now)) { $this->deny(); }
    }

    private function sameId(mixed $stored, int $expected): bool
    {
        if (!is_int($stored) && !(is_string($stored) && preg_match('/\A[1-9][0-9]*\z/', $stored))) { return false; }
        return filter_var($stored, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) === $expected;
    }

    private function deny(): never
    {
        throw new CartAuthorizationDenied('Checkout request denied');
    }
}
