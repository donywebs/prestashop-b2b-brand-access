<?php
declare(strict_types=1);

namespace Trep\B2BBrandAccess;

final class BrandAccessResolver
{
    public function __construct(private readonly AccessRepository $repository) {}

    /** Caller obtains customerId from authenticated session, NEVER request data. */
    public function resolve(int $shopId, ?int $authenticatedCustomerId): AccessDecision
    {
        $customerId = $authenticatedCustomerId ?? 0;
        if ($shopId < 1 || $customerId < 1) {
            return AccessDecision::deny($shopId, $customerId, 'anonymous_or_invalid_shop');
        }
        // Do not catch repository failures here: the HTTP boundary must turn them
        // into a generic 503 and must not continue rendering the catalog.
        $snapshot = $this->repository->snapshot($shopId, $customerId);
        if ($snapshot === null) {
            return AccessDecision::deny($shopId, $customerId, 'inactive_guest_or_missing');
        }
        foreach (['groups', 'eligibleGroups', 'brandsByGroup'] as $key) {
            if (!isset($snapshot[$key]) || !is_array($snapshot[$key])) {
                throw new \UnexpectedValueException('Invalid access snapshot');
            }
        }
        foreach (['groups', 'eligibleGroups'] as $key) {
            foreach ($snapshot[$key] as $id) {
                if (!is_int($id) || $id < 1) {
                    throw new \UnexpectedValueException('Invalid group ID');
                }
            }
        }
        $brands = [];
        $admitted = false;
        foreach ($snapshot['groups'] as $groupId) {
            if (!in_array($groupId, $snapshot['eligibleGroups'], true)) {
                continue;
            }
            $admitted = true;
            $mapping = $snapshot['brandsByGroup'][$groupId] ?? [];
            if (!is_array($mapping)) {
                throw new \UnexpectedValueException('Invalid brand mapping');
            }
            array_push($brands, ...$mapping);
        }
        return $admitted
            ? AccessDecision::admit($shopId, $customerId, $brands)
            : AccessDecision::deny($shopId, $customerId, 'pending_approval');
    }
}
