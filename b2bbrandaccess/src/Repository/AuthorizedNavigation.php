<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Repository;

use Trep\B2BBrandAccess\AccessDecision;

/** Read model for replacement navigation. Never pass browser-supplied principals. */
final class AuthorizedNavigation
{
    public function __construct(private readonly \PDO $db, private readonly string $prefix)
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $prefix)) {
            throw new \InvalidArgumentException('Invalid table prefix');
        }
    }

    /** Active authorized brands with at least one catalog-visible product; no global counts. */
    public function manufacturers(AccessDecision $access): array
    {
        if (!$access->admitted || $access->manufacturerIds() === []) { return []; }
        [$from, $where, $params] = $this->products($access);
        return $this->read('SELECT m.id_manufacturer, m.name, COUNT(DISTINCT p.id_product) AS product_count '
            .$from.' WHERE '.$where.' GROUP BY m.id_manufacturer,m.name ORDER BY m.name,m.id_manufacturer', $params);
    }

    /**
     * Immediate children only. Counts cover direct product associations, not descendants.
     * An empty category is omitted; ancestors must never be injected without authorization.
     */
    public function categories(AccessDecision $access, int $parentId, int $languageId): array
    {
        if ($parentId < 1 || $languageId < 1) { throw new \InvalidArgumentException('Invalid navigation scope'); }
        if (!$access->admitted || $access->manufacturerIds() === []) { return []; }
        [$from, $where, $params] = $this->products($access);
        $p = $this->prefix;
        $from .= " INNER JOIN `{$p}category_product` cp ON cp.id_product=p.id_product
            INNER JOIN `{$p}category` c ON c.id_category=cp.id_category
            INNER JOIN `{$p}category_shop` cs ON cs.id_category=c.id_category AND cs.id_shop=ps.id_shop
            INNER JOIN `{$p}category_lang` cl ON cl.id_category=c.id_category AND cl.id_shop=ps.id_shop";
        $where .= " AND c.active=1 AND c.id_parent=? AND cl.id_lang=?
            AND EXISTS (SELECT 1 FROM `{$p}category_group` cg
                INNER JOIN `{$p}customer_group` ug ON ug.id_group=cg.id_group
                WHERE cg.id_category=c.id_category AND ug.id_customer=?)";
        return $this->read('SELECT c.id_category,c.id_parent,cl.name,cl.link_rewrite,cs.position,
            COUNT(DISTINCT p.id_product) AS product_count '.$from.' WHERE '.$where
            .' GROUP BY c.id_category,c.id_parent,cl.name,cl.link_rewrite,cs.position ORDER BY cs.position,c.id_category',
            [...$params, $parentId, $languageId, $access->customerId]);
    }

    /**
     * Immediate children, with distinct products from their authorized subtree.
     * Every ancestor between the requested parent and the product category must
     * be active, translated, assigned to this shop and accessible to native groups.
     * No caching: caller must resolve the customer's brand policy on each request.
     */
    public function categoriesWithDescendants(AccessDecision $access, int $parentId, int $languageId): array
    {
        if ($parentId<1 || $languageId<1) { throw new \InvalidArgumentException('Invalid navigation scope'); }
        if (!$access->admitted || $access->manufacturerIds()===[]) { return []; }
        [$from,$where,$params]=$this->products($access);
        $p=$this->prefix;
        $from.=" INNER JOIN `{$p}category_product` cp ON cp.id_product=p.id_product
            INNER JOIN `{$p}category` d ON d.id_category=cp.id_category
            INNER JOIN `{$p}category` c ON d.nleft>=c.nleft AND d.nright<=c.nright
            INNER JOIN `{$p}category` parent ON parent.id_category=c.id_parent
            INNER JOIN `{$p}category_shop` cs ON cs.id_category=c.id_category AND cs.id_shop=ps.id_shop
            INNER JOIN `{$p}category_lang` cl ON cl.id_category=c.id_category AND cl.id_shop=ps.id_shop";
        $where.=" AND c.id_parent=? AND cl.id_lang=?
            AND parent.nleft>0 AND parent.nleft<c.nleft AND parent.nright>c.nright
            AND c.nleft>0 AND c.nright>c.nleft AND d.nright>d.nleft
            AND NOT EXISTS (SELECT 1 FROM `{$p}category` ancestor
                WHERE ancestor.nleft>=parent.nleft AND ancestor.nright<=parent.nright
                AND ancestor.nleft<=d.nleft AND ancestor.nright>=d.nright
                AND (ancestor.active<>1
                    OR NOT EXISTS (SELECT 1 FROM `{$p}category_shop` acs
                        WHERE acs.id_category=ancestor.id_category AND acs.id_shop=ps.id_shop)
                    OR NOT EXISTS (SELECT 1 FROM `{$p}category_lang` acl
                        WHERE acl.id_category=ancestor.id_category AND acl.id_shop=ps.id_shop AND acl.id_lang=cl.id_lang)
                    OR NOT EXISTS (SELECT 1 FROM `{$p}category_group` cg
                        INNER JOIN `{$p}customer_group` ug ON ug.id_group=cg.id_group
                        WHERE cg.id_category=ancestor.id_category AND ug.id_customer=?)))";
        return $this->read('SELECT c.id_category,c.id_parent,cl.name,cl.link_rewrite,cs.position,
            COUNT(DISTINCT p.id_product) AS product_count '.$from.' WHERE '.$where
            .' GROUP BY c.id_category,c.id_parent,cl.name,cl.link_rewrite,cs.position ORDER BY cs.position,c.id_category',
            [...$params,$parentId,$languageId,$access->customerId]);
    }

    private function products(AccessDecision $access): array
    {
        $p = $this->prefix;
        $marks = implode(',', array_fill(0, count($access->manufacturerIds()), '?'));
        return [
            "FROM `{$p}product` p
            INNER JOIN `{$p}product_shop` ps ON ps.id_product=p.id_product
            INNER JOIN `{$p}manufacturer` m ON m.id_manufacturer=p.id_manufacturer
            INNER JOIN `{$p}manufacturer_shop` ms ON ms.id_manufacturer=m.id_manufacturer AND ms.id_shop=ps.id_shop",
            "ps.id_shop=? AND ps.active=1 AND ps.visibility IN ('both','catalog')
            AND m.active=1 AND m.id_manufacturer IN ($marks)
            AND EXISTS (SELECT 1 FROM `{$p}customer` u WHERE u.id_customer=? AND u.id_shop=ps.id_shop
                AND u.active=1 AND u.deleted=0 AND u.is_guest=0)",
            [$access->shopId, ...$access->manufacturerIds(), $access->customerId],
        ];
    }

    private function read(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false) { throw new \RuntimeException('Navigation query unavailable'); }
        foreach ($params as $index => $value) { $statement->bindValue($index + 1, $value, \PDO::PARAM_INT); }
        if (!$statement->execute()) { throw new \RuntimeException('Navigation query failed'); }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            foreach (['id_manufacturer','id_category','id_parent','position','product_count'] as $key) {
                if (array_key_exists($key, $row)) { $row[$key] = (int) $row[$key]; }
            }
        }
        return $rows;
    }
}
