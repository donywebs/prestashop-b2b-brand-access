<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Repository;

use Trep\B2BBrandAccess\AccessDecision;

/** Supplies IDs to replacement homepage widgets; never calls unrestricted core widget queries. */
final class AuthorizedWidgetProducts
{
    public function __construct(private readonly \PDO $db,private readonly string $prefix)
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $prefix)) {
            throw new \InvalidArgumentException('Invalid table prefix');
        }
    }

    /**
     * @return list<int> IDs only; hydrate/present after this query with the native product presenter.
     */
    public function select(
        AccessDecision $access,
        string $kind,
        int $limit = 8,
        ?int $categoryId = null,
        ?\DateTimeImmutable $since = null,
    ): array {
        if (!in_array($kind,['new','featured','best_sellers'],true) || $limit<1 || $limit>48
            || ($kind==='featured' && ($categoryId===null || $categoryId<1))
            || ($kind==='new' && $since===null)) {
            throw new \InvalidArgumentException('Invalid widget selection');
        }
        if (!$access->admitted || $access->shopId<1 || $access->manufacturerIds()===[]) { return []; }
        $p=$this->prefix;
        $joins='';
        $clauses=["ps.id_shop=?",'ps.active=1',"ps.visibility IN ('both','catalog')",
            'm.active=1',"p.id_manufacturer IN (".implode(',',array_fill(0,count($access->manufacturerIds()),'?')).')'];
        $params=[$access->shopId,...$access->manufacturerIds()];
        $order='p.date_add DESC,p.id_product DESC';
        if ($kind==='featured') {
            $joins=" INNER JOIN `{$p}category_product` cp ON cp.id_product=p.id_product";
            $clauses[]='cp.id_category=?'; $params[]=$categoryId;
            $order='cp.position ASC,p.id_product ASC';
        } elseif ($kind==='new') {
            $clauses[]='p.date_add>=?'; $params[]=$since->format('Y-m-d H:i:s');
        } else {
            $joins=" INNER JOIN `{$p}product_sale` sales ON sales.id_product=p.id_product";
            $clauses[]='sales.quantity>0';
            $order='sales.quantity DESC,p.id_product DESC';
        }
        $sql="SELECT p.id_product FROM `{$p}product` p
            INNER JOIN `{$p}product_shop` ps ON ps.id_product=p.id_product
            INNER JOIN `{$p}manufacturer` m ON m.id_manufacturer=p.id_manufacturer
            INNER JOIN `{$p}manufacturer_shop` ms ON ms.id_manufacturer=m.id_manufacturer AND ms.id_shop=ps.id_shop"
            .$joins.' WHERE '.implode(' AND ',$clauses).' ORDER BY '.$order.' LIMIT ?';
        $stmt=$this->db->prepare($sql);
        foreach ([...$params,$limit] as $index=>$value) {
            $stmt->bindValue($index+1,$value,is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $stmt->execute();
        return array_map('intval',$stmt->fetchAll(\PDO::FETCH_COLUMN));
    }
}
