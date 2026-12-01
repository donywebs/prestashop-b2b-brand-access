<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Repository;
use Trep\B2BBrandAccess\AccessDecision;
use Trep\B2BBrandAccess\Security\CartAuthorizationDenied;

/** Raw primary reads before invoking native cart presenters or native init side effects. */
final class CartState
{
    public function __construct(private readonly \PDO $db,private readonly string $prefix,private readonly AuthorizedCatalog $catalog)
    {if(!preg_match('/\A[a-zA-Z0-9_]+\z/',$prefix)){throw new \InvalidArgumentException('Invalid prefix');}}
    public function rows(AccessDecision $access,int $cart): array
    {
        $p=$this->prefix;
        $owner=$this->query("SELECT id_customer,id_shop FROM `{$p}cart` WHERE id_cart=?",[$cart])->fetch(\PDO::FETCH_ASSOC);
        if(!$access->admitted || !$owner || (int)$owner['id_customer']!==$access->customerId || (int)$owner['id_shop']!==$access->shopId
            || $this->query("SELECT 1 FROM `{$p}orders` WHERE id_cart=? LIMIT 1",[$cart])->fetchColumn()){$this->deny();}
        $rows=$this->query("SELECT cp.id_product,cp.id_product_attribute,cp.id_shop,cp.quantity,cp.id_customization,
            pa.id_product AS variant_product,pas.id_shop AS variant_shop,p.is_virtual,p.cache_is_pack,ps.customizable,
            EXISTS(SELECT 1 FROM `{$p}product_attribute` allpa INNER JOIN `{$p}product_attribute_shop` allpas
                ON allpas.id_product_attribute=allpa.id_product_attribute AND allpas.id_shop=cp.id_shop
                WHERE allpa.id_product=cp.id_product) AS has_variants
            FROM `{$p}cart_product` cp
            LEFT JOIN `{$p}product` p ON p.id_product=cp.id_product
            LEFT JOIN `{$p}product_shop` ps ON ps.id_product=cp.id_product AND ps.id_shop=cp.id_shop
            LEFT JOIN `{$p}product_attribute` pa ON pa.id_product_attribute=cp.id_product_attribute
            LEFT JOIN `{$p}product_attribute_shop` pas ON pas.id_product_attribute=pa.id_product_attribute AND pas.id_shop=cp.id_shop
            WHERE cp.id_cart=? ORDER BY cp.id_product,cp.id_product_attribute LIMIT 201",[$cart])->fetchAll(\PDO::FETCH_ASSOC);
        if(count($rows)>200){$this->deny();}
        $products=$this->catalog->many($access,array_map('intval',array_column($rows,'id_product')));
        $seen=[];
        foreach($rows as &$row){
            $id=(int)$row['id_product'];$variant=(int)$row['id_product_attribute'];$key=$id.':'.$variant;
            if(!isset($products[$id]) || isset($seen[$key]) || (int)$row['id_shop']!==$access->shopId
                || (int)$row['is_virtual']!==0 || (int)$row['cache_is_pack']!==0 || (int)$row['customizable']!==0
                || ($variant===0 && (int)$row['has_variants']!==0)
                || (int)$row['quantity']<1 || (int)$row['quantity']>9999 || (int)$row['id_customization']!==0 || $variant<0
                || ($variant>0 && ((int)$row['variant_product']!==$id || (int)$row['variant_shop']!==$access->shopId))){$this->deny();}
            $seen[$key]=true;
            $row=['id_product'=>$id,'id_product_attribute'=>$variant,'quantity'=>(int)$row['quantity'],'product'=>$products[$id]];
        }
        return $rows;
    }
    public function hasRules(int $cart): bool
    {return (bool)$this->query("SELECT 1 FROM `{$this->prefix}cart_cart_rule` WHERE id_cart=? LIMIT 1",[$cart])->fetchColumn();}
    private function query(string $sql,array $params): \PDOStatement
    {$q=$this->db->prepare($sql);if(!$q || !$q->execute($params)){throw new \RuntimeException('Cart read failed');}return $q;}
    private function deny(): never {throw new CartAuthorizationDenied('Cart unavailable');}
}
