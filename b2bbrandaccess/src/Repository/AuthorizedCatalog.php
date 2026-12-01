<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Repository;
use Trep\B2BBrandAccess\AccessDecision;

/** The same SQL scope protects lists, totals, navigation and direct detail reads. */
final class AuthorizedCatalog
{
    public function __construct(private readonly \PDO $db,private readonly string $prefix,
        private readonly int $languageId,private readonly int $homeId)
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/',$prefix) || $languageId<1 || $homeId<1) {
            throw new \InvalidArgumentException('Invalid catalog scope');
        }
    }

    public function listing(AccessDecision $access,int $brand=0,int $category=0,?array $terms=null,int $page=1,string $sort='name.asc'): array
    {
        if ($brand<0 || $category<0 || $page<1 || $page>10000
            || !in_array($sort,['name.asc','name.desc','date.desc'],true)) { throw new \InvalidArgumentException('Invalid catalog filter'); }
        $params=[];$sql=$this->scope($access,$terms!==null?'search':'catalog');
        if ($brand>0) { $sql.=' AND p.id_manufacturer=?';$params[]=$brand; }
        if ($category>0) {
            $p=$this->prefix;
            $sql.=" AND EXISTS (SELECT 1 FROM `{$p}category_product` fcp
                INNER JOIN `{$p}category` fc ON fc.id_category=fcp.id_category
                INNER JOIN `{$p}category` selected ON selected.id_category=?
                WHERE fcp.id_product=p.id_product AND fc.nleft>=selected.nleft AND fc.nright<=selected.nright
                AND ".$this->categoryAllowed('fc',$access).')';
            $params[]=$category;
        }
        if ($terms!==null) {
            if (count($terms)>8) { throw new \InvalidArgumentException('Too many search terms'); }
            if ($terms===[]) { $sql.=' AND 1=0'; }
            $sql.=' AND ps.indexed=1';$p=$this->prefix;
            foreach (array_unique($terms) as $term) {
                if (!is_string($term) || $term==='' || strlen($term)>128 || !preg_match('//u',$term)
                    || preg_match('/[\x00-\x20\x7f]/',$term)) { throw new \InvalidArgumentException('Invalid search term'); }
                $sql.=" AND EXISTS (SELECT 1 FROM `{$p}search_index` si INNER JOIN `{$p}search_word` sw ON sw.id_word=si.id_word
                    WHERE si.id_product=p.id_product AND sw.id_shop=ps.id_shop AND sw.id_lang=pl.id_lang AND sw.word LIKE ? ESCAPE '!')";
                $params[]=strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            }
        }
        $total=(int)$this->query('SELECT COUNT(*)'.$sql,$params)->fetchColumn();
        $order=match($sort){'name.desc'=>'pl.name DESC,p.id_product DESC','date.desc'=>'p.date_add DESC,p.id_product DESC',default=>'pl.name ASC,p.id_product ASC'};
        $rows=$this->query('SELECT '.$this->fields(false).$sql.' ORDER BY '.$order.' LIMIT 24 OFFSET ?', [...$params,($page-1)*24])->fetchAll(\PDO::FETCH_ASSOC);
        return ['total'=>$total,'page'=>$page,'page_size'=>24,'rows'=>$this->typed($rows)];
    }

    public function product(AccessDecision $access,int $productId): ?array
    {
        if ($productId<1) { return null; }
        $row=$this->query('SELECT '.$this->fields(true).$this->scope($access,'detail').' AND p.id_product=?',[$productId])->fetch(\PDO::FETCH_ASSOC);
        return $row===false?null:$this->typed([$row])[0];
    }

    /** Batch authorization for persisted cart lines, before native hydration. */
    public function many(AccessDecision $access,array $ids): array
    {
        $ids=array_values(array_unique($ids));
        if(count($ids)>200){throw new \InvalidArgumentException('Too many cart products');}
        if($ids===[]){return [];}
        foreach($ids as $id){if(!is_int($id) || $id<1){throw new \InvalidArgumentException('Invalid product ID');}}
        $rows=$this->query('SELECT '.$this->fields(false).$this->scope($access,'detail')
            .' AND p.id_product IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids)->fetchAll(\PDO::FETCH_ASSOC);
        $result=[];foreach($this->typed($rows) as $row){$result[$row['id_product']]=$row;}return $result;
    }

    public function navigation(AccessDecision $access): array
    {
        $p=$this->prefix;$scope=$this->scope($access,'catalog');
        $brands=$this->query('SELECT DISTINCT m.id_manufacturer,m.name'.$scope.' ORDER BY m.name,m.id_manufacturer',[])->fetchAll(\PDO::FETCH_ASSOC);
        // Include an ancestor only when an authorized descendant has visible products.
        $categories=$this->query("SELECT DISTINCT nav.id_category,nl.name,nav.level_depth,nav.nleft
            FROM `{$p}category` nav INNER JOIN `{$p}category_lang` nl ON nl.id_category=nav.id_category
            AND nl.id_shop={$access->shopId} AND nl.id_lang={$this->languageId}
            WHERE nav.id_category<>{$this->homeId} AND ".$this->categoryAllowed('nav',$access)."
            AND EXISTS (SELECT 1".$scope." AND EXISTS (SELECT 1 FROM `{$p}category_product` ncp
                INNER JOIN `{$p}category` nc ON nc.id_category=ncp.id_category
                WHERE ncp.id_product=p.id_product AND nc.nleft>=nav.nleft AND nc.nright<=nav.nright
                AND ".$this->categoryAllowed('nc',$access).')) ORDER BY nav.nleft,nav.id_category',[])->fetchAll(\PDO::FETCH_ASSOC);
        return ['brands'=>$this->typed($brands),'categories'=>$this->typed($categories)];
    }

    /** Scope IDs are strictly typed server-side values. Browser values use bound parameters. */
    private function scope(AccessDecision $access,string $kind): string
    {
        $p=$this->prefix;$shop=$access->shopId;$customer=$access->customerId;
        $brands=$access->admitted && $access->manufacturerIds()!==[]?implode(',',$access->manufacturerIds()):'0';
        $grant=$access->admitted && $access->manufacturerIds()!==[]?'1=1':'1=0';
        $visibility=match($kind){'search'=>"('both','search')",'detail'=>"('both','catalog','search')",default=>"('both','catalog')"};
        return " FROM `{$p}product` p
            INNER JOIN `{$p}product_shop` ps ON ps.id_product=p.id_product AND ps.id_shop=$shop
            INNER JOIN `{$p}product_lang` pl ON pl.id_product=p.id_product AND pl.id_shop=ps.id_shop AND pl.id_lang={$this->languageId}
            INNER JOIN `{$p}manufacturer` m ON m.id_manufacturer=p.id_manufacturer
            INNER JOIN `{$p}manufacturer_shop` ms ON ms.id_manufacturer=m.id_manufacturer AND ms.id_shop=ps.id_shop
            WHERE $grant AND ps.active=1 AND ps.visibility IN $visibility AND m.active=1 AND m.id_manufacturer IN ($brands)
            AND EXISTS (SELECT 1 FROM `{$p}customer` u WHERE u.id_customer=$customer AND u.id_shop=ps.id_shop AND u.active=1 AND u.deleted=0 AND u.is_guest=0)
            AND EXISTS (SELECT 1 FROM `{$p}category_product` cp INNER JOIN `{$p}category` pc ON pc.id_category=cp.id_category
                WHERE cp.id_product=p.id_product AND ".$this->categoryAllowed('pc',$access).')';
    }

    private function categoryAllowed(string $alias,AccessDecision $access): string
    {
        $p=$this->prefix;$shop=$access->shopId;$customer=$access->customerId;
        return "$alias.nleft>0 AND $alias.nright>$alias.nleft
            AND $alias.nleft>=(SELECT nleft FROM `{$p}category` WHERE id_category={$this->homeId})
            AND $alias.nright<=(SELECT nright FROM `{$p}category` WHERE id_category={$this->homeId})
            AND NOT EXISTS (SELECT 1 FROM `{$p}category` ancestor
                WHERE ancestor.nleft<=$alias.nleft AND ancestor.nright>=$alias.nright
                AND ancestor.nleft>=(SELECT nleft FROM `{$p}category` WHERE id_category={$this->homeId})
                AND (ancestor.active<>1
                    OR NOT EXISTS (SELECT 1 FROM `{$p}category_shop` acs WHERE acs.id_category=ancestor.id_category AND acs.id_shop=$shop)
                    OR NOT EXISTS (SELECT 1 FROM `{$p}category_lang` acl WHERE acl.id_category=ancestor.id_category AND acl.id_shop=$shop AND acl.id_lang={$this->languageId})
                    OR NOT EXISTS (SELECT 1 FROM `{$p}category_group` cg INNER JOIN `{$p}customer_group` ug ON ug.id_group=cg.id_group
                        WHERE cg.id_category=ancestor.id_category AND ug.id_customer=$customer)))";
    }

    private function fields(bool $detail): string
    {
        $p=$this->prefix;
        return 'p.id_product,p.id_manufacturer,p.reference,pl.name,pl.link_rewrite,m.name AS brand_name,ps.show_price,ps.cache_default_attribute'
            .($detail?',pl.description,pl.description_short':'')
            .",(SELECT MIN(i.id_image) FROM `{$p}image` i INNER JOIN `{$p}image_shop` ims ON ims.id_image=i.id_image
                AND ims.id_product=i.id_product WHERE i.id_product=p.id_product AND ims.id_shop=ps.id_shop AND ims.cover=1) AS id_image";
    }

    private function typed(array $rows): array
    {
        foreach ($rows as &$row) {
            foreach(['id_product','id_manufacturer','id_category','level_depth','nleft','show_price','cache_default_attribute','id_image'] as $key) {
                if(array_key_exists($key,$row)){$row[$key]=(int)$row[$key];}
            }
        }
        return $rows;
    }
    private function query(string $sql,array $params): \PDOStatement
    {
        $stmt=$this->db->prepare($sql);
        if($stmt===false){throw new \RuntimeException('Catalog query unavailable');}
        foreach($params as $i=>$value){$stmt->bindValue($i+1,$value,is_int($value)?\PDO::PARAM_INT:\PDO::PARAM_STR);}
        if(!$stmt->execute()){throw new \RuntimeException('Catalog query failed');}
        return $stmt;
    }
}
