<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use Trep\B2BBrandAccess\{AccessDecision,BrandAccessResolver};
use Trep\B2BBrandAccess\Security\LoginAdmissionDenied;

/** Called after native password verification; never reads a customer ID from input. */
final class LoginAuthenticationGuard
{
    public function __construct(private readonly BrandAccessResolver $resolver) {}

    public function verify(\Context $context, array $payload, bool $validatedRequest): AccessDecision
    {
        $customer = $context->customer;
        if (!$validatedRequest || !$customer instanceof \Customer
            || ($payload['customer'] ?? null) !== $customer
            || !$customer->isLogged() || (bool) $customer->is_guest
            || !(bool) $customer->active || (bool) $customer->deleted) {
            throw new LoginAdmissionDenied('Authentication context denied');
        }
        $customerId = (int) $customer->id;
        $shopId = (int) $context->shop->id;
        if ($customerId < 1 || $shopId < 1 || (int) $customer->id_shop !== $shopId
            || (int) $context->cookie->id_customer !== $customerId
            || !(bool) $context->cookie->logged) {
            throw new LoginAdmissionDenied('Authentication principal mismatch');
        }
        // Fresh database policy: membership alone and the default group never suffice.
        $decision = $this->resolver->resolve($shopId, $customerId);
        if (!$decision->admitted) { throw new LoginAdmissionDenied('B2B admission denied'); }
        // An admitted group with no brands may log in, but sees no catalog products.
        return $decision;
    }
}
