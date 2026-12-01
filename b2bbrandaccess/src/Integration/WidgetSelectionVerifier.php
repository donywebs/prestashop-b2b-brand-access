<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use Trep\B2BBrandAccess\AccessDecision;
use Trep\B2BBrandAccess\BrandAccessResolver;
use Trep\B2BBrandAccess\ProductAccessChecker;

/** Checks that a selected widget still belongs to the same live principal and policy. */
final class WidgetSelectionVerifier
{
    public function __construct(
        private readonly BrandAccessResolver $resolver,
        private readonly ProductAccessChecker $products,
    ) {}

    /** @param list<int> $ids */
    public function verify(AccessDecision $expected,array $ids): void
    {
        $fresh=$this->resolver->resolve($expected->shopId,$expected->customerId);
        if (!$fresh->admitted || $fresh->customerId!==$expected->customerId
            || $fresh->shopId!==$expected->shopId
            || $fresh->manufacturerIds()!==$expected->manufacturerIds()) {
            throw new \UnexpectedValueException('Widget authorization changed');
        }
        foreach ($this->products->checkMany($fresh,$ids) as $allowed) {
            if (!$allowed) { throw new \UnexpectedValueException('Widget product no longer authorized'); }
        }
    }
}
