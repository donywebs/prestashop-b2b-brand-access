<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;

use Trep\B2BBrandAccess\{BrandAccessResolver, ProductAccessChecker};

/** Confirmation/read boundary. Never uses the current session cart as proof of order ownership. */
final class OrderAccessVerifier
{
    public function __construct(private readonly \PDO $db, private readonly string $prefix,
        private readonly BrandAccessResolver $resolver, private readonly ProductAccessChecker $products)
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $prefix)) { throw new \InvalidArgumentException('Invalid table prefix'); }
    }

    /** @return list<int> Every order associated with the requested cart, including split orders. */
    public function confirmation(int $shop, int $customer, int $cart, mixed $key): array
    {
        if (min($shop,$customer,$cart)<1 || !is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/i',$key)) { $this->deny(); }
        $access=$this->resolver->resolve($shop,$customer);
        if (!$access->admitted) { $this->deny(); }
        $p=$this->prefix;
        $orders=$this->query("SELECT id_order,id_customer,id_shop,secure_key FROM `{$p}orders`
            WHERE id_cart=? ORDER BY id_order LIMIT 101",[$cart])->fetchAll(\PDO::FETCH_ASSOC);
        if (!$orders || count($orders)>100) { $this->deny(); }
        $ids=[];
        foreach ($orders as $order) {
            if ((int)$order['id_customer']!==$customer || (int)$order['id_shop']!==$shop
                || !is_string($order['secure_key']) || !hash_equals($order['secure_key'],$key)
                || (int)$order['id_order']<1) { $this->deny(); }
            $ids[(int)$order['id_order']]=0;
        }
        $rows=$this->query("SELECT od.id_order,od.product_id,od.product_quantity FROM `{$p}order_detail` od
            JOIN `{$p}orders` o ON o.id_order=od.id_order WHERE o.id_cart=? LIMIT 501",[$cart])->fetchAll(\PDO::FETCH_ASSOC);
        if (!$rows || count($rows)>500) { $this->deny(); }
        $products=[];
        foreach ($rows as $row) {
            $order=(int)$row['id_order'];$product=(int)$row['product_id'];
            if (!array_key_exists($order,$ids) || $product<1 || (int)$row['product_quantity']<1) { $this->deny(); }
            ++$ids[$order];$products[$product]=$product;
        }
        if (in_array(0,$ids,true)) { $this->deny(); }
        $decisions=$this->products->checkMany($access,array_values($products));
        if (count($decisions)!==count($products)) { $this->deny(); }
        foreach ($decisions as $allowed) { if (!$allowed) { $this->deny(); } }
        return array_keys($ids);
    }

    private function query(string $sql,array $parameters): \PDOStatement
    {
        $query=$this->db->prepare($sql);
        if (!$query || !$query->execute($parameters)) { throw new \RuntimeException('Order verification unavailable'); }
        return $query;
    }
    private function deny(): never { throw new CartAuthorizationDenied('Order unavailable'); }
}
