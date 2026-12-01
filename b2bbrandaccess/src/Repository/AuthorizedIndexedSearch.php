<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Repository;

use Trep\B2BBrandAccess\AccessDecision;

/** Restricted read model over the native index. Not yet wired to storefront search. */
final class AuthorizedIndexedSearch
{
    public function __construct(private readonly \PDO $db,private readonly string $prefix)
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/',$prefix)) { throw new \InvalidArgumentException('Invalid table prefix'); }
    }

    /**
     * Terms must come from native language-aware normalization in the adapter.
     * Prefix matching, AND between terms; no global fuzzy word suggestions.
     * Returns IDs only. Native pricing/presentation and a fresh final ACL remain required.
     * @return array{total:int,ids:list<int>}
     */
    public function find(AccessDecision $access,int $languageId,array $terms,int $page=1,int $pageSize=24): array
    {
        if ($languageId<1 || $page<1 || $page>10000 || $pageSize<1 || $pageSize>100 || count($terms)>8) {
            throw new \InvalidArgumentException('Invalid search scope');
        }
        foreach ($terms as $term) {
            if (!is_string($term) || $term==='' || strlen($term)>128 || !preg_match('//u',$term)
                || preg_match('/[\x00-\x20\x7f]/',$term)) { throw new \InvalidArgumentException('Invalid normalized term'); }
        }
        $terms=array_values(array_unique($terms));
        if (!$access->admitted || $terms===[] || $access->manufacturerIds()===[]) { return ['total'=>0,'ids'=>[]]; }
        $p=$this->prefix;
        $marks=implode(',',array_fill(0,count($access->manufacturerIds()),'?'));
        $from=" FROM `{$p}product` p
            INNER JOIN `{$p}product_shop` ps ON ps.id_product=p.id_product
            INNER JOIN `{$p}manufacturer` m ON m.id_manufacturer=p.id_manufacturer
            INNER JOIN `{$p}manufacturer_shop` ms ON ms.id_manufacturer=m.id_manufacturer AND ms.id_shop=ps.id_shop
            INNER JOIN `{$p}product_lang` pl ON pl.id_product=p.id_product AND pl.id_shop=ps.id_shop
            WHERE ps.id_shop=? AND pl.id_lang=? AND ps.active=1 AND ps.indexed=1
            AND ps.visibility IN ('both','search') AND m.active=1 AND m.id_manufacturer IN ($marks)
            AND EXISTS (SELECT 1 FROM `{$p}customer` u WHERE u.id_customer=? AND u.id_shop=ps.id_shop
                AND u.active=1 AND u.deleted=0 AND u.is_guest=0)
            AND EXISTS (SELECT 1 FROM `{$p}category_product` cp
                INNER JOIN `{$p}category` c ON c.id_category=cp.id_category AND c.active=1
                INNER JOIN `{$p}category_shop` cs ON cs.id_category=c.id_category AND cs.id_shop=ps.id_shop
                INNER JOIN `{$p}category_group` cg ON cg.id_category=c.id_category
                INNER JOIN `{$p}customer_group` ug ON ug.id_group=cg.id_group
                WHERE cp.id_product=p.id_product AND ug.id_customer=?)";
        $params=[$access->shopId,$languageId,...$access->manufacturerIds(),$access->customerId,$access->customerId];
        foreach ($terms as $term) {
            $from.=" AND EXISTS (SELECT 1 FROM `{$p}search_index` si
                INNER JOIN `{$p}search_word` sw ON sw.id_word=si.id_word
                WHERE si.id_product=p.id_product AND sw.id_shop=ps.id_shop AND sw.id_lang=pl.id_lang
                AND sw.word LIKE ? ESCAPE '!')";
            // User wildcards are literal; only our suffix is a wildcard.
            $params[]=strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        }
        $total=$this->query('SELECT COUNT(DISTINCT p.id_product)'.$from,$params)->fetchColumn();
        if ($total===false) { throw new \RuntimeException('Search count unavailable'); }
        $ids=$this->query('SELECT DISTINCT p.id_product,pl.name'.$from.' ORDER BY pl.name ASC,p.id_product ASC LIMIT ? OFFSET ?',
            [...$params,$pageSize,($page-1)*$pageSize])->fetchAll(\PDO::FETCH_COLUMN);
        return ['total'=>(int)$total,'ids'=>array_map('intval',$ids)];
    }

    private function query(string $sql,array $params): \PDOStatement
    {
        $stmt=$this->db->prepare($sql);
        if ($stmt===false) { throw new \RuntimeException('Search unavailable'); }
        foreach ($params as $i=>$value) { $stmt->bindValue($i+1,$value,is_int($value)?\PDO::PARAM_INT:\PDO::PARAM_STR); }
        if (!$stmt->execute()) { throw new \RuntimeException('Search failed'); }
        return $stmt;
    }
}
