<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;

/** B2B boundary only. Core remains responsible for prices, taxes, stock and delivery eligibility. */
final class CheckoutAccessVerifier
{
    public function __construct(
        private readonly \PDO $db,
        private readonly string $prefix,
        private readonly CartAccessVerifier $cartAccess,
    ) {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $prefix)) {
            throw new \InvalidArgumentException('Invalid table prefix');
        }
    }

    /** Missing addresses are permitted while entering the native address step, never foreign ones. */
    public function enter(int $shopId, int $customerId, int $cartId): void
    {
        $this->check($shopId, $customerId, $cartId, false);
    }

    /** Read all identities from persisted records, not POST fields or callback Context. */
    public function beforePayment(int $shopId, int $customerId, int $cartId): void
    {
        $this->check($shopId, $customerId, $cartId, true);
    }

    private function check(int $shopId, int $customerId, int $cartId, bool $final): void
    {
        $this->cartAccess->verify($shopId, $customerId, $cartId);
        $p = $this->prefix;
        $cart = $this->query("SELECT id_customer,id_shop,id_address_invoice,id_address_delivery
            FROM `{$p}cart` WHERE id_cart=?", [$cartId])->fetch(\PDO::FETCH_ASSOC);
        if (!$cart || (int) $cart['id_customer'] !== $customerId || (int) $cart['id_shop'] !== $shopId) {
            $this->deny();
        }
        if ($this->query("SELECT id_order FROM `{$p}orders` WHERE id_cart=? LIMIT 1", [$cartId])->fetchColumn() !== false) {
            $this->deny();
        }
        $physical = $this->query("SELECT 1 FROM `{$p}cart_product` cp
            JOIN `{$p}product` p ON p.id_product=cp.id_product
            WHERE cp.id_cart=? AND (p.is_virtual IS NULL OR p.is_virtual<>1) LIMIT 1", [$cartId])->fetchColumn() !== false;
        $ids = [];
        foreach (['id_address_invoice', 'id_address_delivery'] as $field) {
            $id = filter_var($cart[$field], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($id === false || ($final && $id === 0 && ($field === 'id_address_invoice' || $physical))) {
                $this->deny();
            }
            if ($id > 0) { $ids[$id] = $id; }
        }
        if ($ids === []) { return; }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $found = $this->query("SELECT id_address FROM `{$p}address`
            WHERE id_customer=? AND deleted=0 AND id_address IN ($placeholders)",
            array_merge([$customerId], array_values($ids)))->fetchAll(\PDO::FETCH_COLUMN);
        if (count($found) !== count($ids)) { $this->deny(); }
    }

    private function query(string $sql, array $params): \PDOStatement
    {
        $statement = $this->db->prepare($sql);
        if (!$statement || !$statement->execute($params)) {
            throw new \RuntimeException('Checkout verification unavailable');
        }
        return $statement;
    }

    private function deny(): never
    {
        throw new CartAuthorizationDenied('Checkout authorization denied');
    }
}
