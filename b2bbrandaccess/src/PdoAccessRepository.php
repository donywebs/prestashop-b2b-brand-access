<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess;

/** Primary connection only. Strict single-shop customer ownership in this release. */
final class PdoAccessRepository implements AccessRepository
{
    public function __construct(
        private readonly \PDO $connection,
        private readonly string $prefix,
        private readonly array $automaticGroupIds,
    ) {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $prefix)) {
            throw new \InvalidArgumentException('Invalid table prefix');
        }
        if (count($automaticGroupIds) !== 3) {
            throw new \InvalidArgumentException('Visitor, guest and customer groups required');
        }
        foreach ($automaticGroupIds as $id) {
            if (!is_int($id) || $id < 1) {
                throw new \InvalidArgumentException('Invalid automatic group ID');
            }
        }
    }

    public function snapshot(int $shopId, int $customerId): ?array
    {
        if ($shopId < 1 || $customerId < 1) {
            return null;
        }
        $p = $this->prefix;
        // One statement gives one consistent snapshot, including accounts with no groups.
        // Deleted/orphaned/inactive brands cannot grant access.
        $sql = "SELECT g.id_group, gp.enabled, m.id_manufacturer
            FROM `{$p}customer` c
            INNER JOIN `{$p}shop` s ON s.id_shop = c.id_shop AND s.active = 1 AND s.deleted = 0
            LEFT JOIN `{$p}customer_group` cg ON cg.id_customer = c.id_customer
            LEFT JOIN `{$p}group` g ON g.id_group = cg.id_group
            LEFT JOIN `{$p}group_shop` gs ON gs.id_group = g.id_group AND gs.id_shop = c.id_shop
            LEFT JOIN `{$p}b2b_group_policy` gp ON gp.id_shop = gs.id_shop
                AND gp.id_group = g.id_group AND gp.enabled = 1
            LEFT JOIN `{$p}b2b_group_manufacturer` gm ON gm.id_shop = gp.id_shop
                AND gm.id_group = gp.id_group
            LEFT JOIN `{$p}manufacturer_shop` ms ON ms.id_shop = c.id_shop
                AND ms.id_manufacturer = gm.id_manufacturer
            LEFT JOIN `{$p}manufacturer` m ON m.id_manufacturer = ms.id_manufacturer AND m.active = 1
            WHERE c.id_customer = :customer AND c.id_shop = :shop
                AND c.active = 1 AND c.is_guest = 0 AND c.deleted = 0";
        $stmt = $this->connection->prepare($sql);
        if ($stmt === false || !$stmt->execute(['customer' => $customerId, 'shop' => $shopId])) {
            throw new \RuntimeException('Authorization query failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) {
            return null;
        }
        $groups = $eligible = $brands = [];
        foreach ($rows as $row) {
            $group = (int) ($row['id_group'] ?? 0);
            if ($group < 1) { continue; }
            $groups[$group] = $group;
            if ((int) $row['enabled'] !== 1 || in_array($group, $this->automaticGroupIds, true)) {
                continue;
            }
            $eligible[$group] = $group;
            $brand = (int) ($row['id_manufacturer'] ?? 0);
            if ($brand > 0) { $brands[$group][$brand] = $brand; }
        }
        return [
            'groups' => array_values($groups),
            'eligibleGroups' => array_values($eligible),
            'brandsByGroup' => array_map('array_values', $brands),
        ];
    }
}
