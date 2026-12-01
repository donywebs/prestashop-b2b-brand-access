<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;

use Trep\B2BBrandAccess\BrandAccessResolver;
use Trep\B2BBrandAccess\ProductAccessChecker;

/** Additional ACL only: core still owns stock, prices, CSRF, addresses and payment validation. */
final class CartAccessVerifier
{
    public function __construct(
        private readonly \PDO $db,
        private readonly string $prefix,
        private readonly BrandAccessResolver $resolver,
        private readonly ProductAccessChecker $products,
    ) {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $prefix)) { throw new \InvalidArgumentException('Invalid table prefix'); }
    }

    /** An empty cart is allowed only for a prospective addition. No cached Cart::getProducts(). */
    public function verify(int $shopId, int $customerId, int $cartId, ?int $addingProduct = null): void
    {
        if (min($shopId,$customerId,$cartId)<1 || ($addingProduct !== null && $addingProduct<1)) { $this->deny(); }
        $p=$this->prefix;
        $stmt=$this->query("SELECT id_customer,id_shop FROM `{$p}cart` WHERE id_cart=?",[$cartId]);
        $cart=$stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$cart || (int)$cart['id_customer']!==$customerId || (int)$cart['id_shop']!==$shopId) { $this->deny(); }
        $access=$this->resolver->resolve($shopId,$customerId);
        if (!$access->admitted) { $this->deny(); }
        $stmt=$this->query("SELECT cp.id_product,cp.id_shop,cp.id_product_attribute,cp.quantity,
            pa.id_product AS combination_product,pas.id_shop AS combination_shop
            FROM `{$p}cart_product` cp
            LEFT JOIN `{$p}product_attribute` pa ON pa.id_product_attribute=cp.id_product_attribute
            LEFT JOIN `{$p}product_attribute_shop` pas ON pas.id_product_attribute=pa.id_product_attribute AND pas.id_shop=cp.id_shop
            WHERE cp.id_cart=? LIMIT 501",[$cartId]);
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)>500 || ($rows===[] && $addingProduct===null)) { $this->deny(); }
        $ids=[];
        foreach ($rows as $row) {
            $id=(int)$row['id_product'];
            if ($id<1 || (int)$row['id_shop']!==$shopId || (int)$row['quantity']<1
                || (int)$row['id_product_attribute']<0) { $this->deny(); }
            if ((int)$row['id_product_attribute']>0
                && ((int)$row['combination_product']!==$id || (int)$row['combination_shop']!==$shopId)) { $this->deny(); }
            $ids[$id]=$id;
        }
        if ($addingProduct!==null) { $ids[$addingProduct]=$addingProduct; }
        if (count($ids)>500) { $this->deny(); }
        foreach ($this->products->checkMany($access,array_values($ids)) as $allowed) { if (!$allowed) { $this->deny(); } }
    }

    private function query(string $sql,array $params): \PDOStatement
    {
        $stmt=$this->db->prepare($sql);
        if ($stmt===false || !$stmt->execute($params)) { throw new \RuntimeException('Cart verification unavailable'); }
        return $stmt;
    }

    private function deny(): never { throw new CartAuthorizationDenied('Cart authorization denied'); }
}
