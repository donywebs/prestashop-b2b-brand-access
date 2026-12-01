<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;
use Trep\B2BBrandAccess\Infrastructure\RuntimeFactory;
/** Invoke only after AuthorizedCatalog has authorized this product. */
final class VariantService
{
    private array $data=[];
    public function __construct(private readonly RuntimeFactory $runtime) {}
    public function read(\Context $ctx,array $product,?int $selected=null): array
    {
        $p=_DB_PREFIX_;$db=$this->runtime->connection();$id=$product['id_product'];$shop=(int)$ctx->shop->id;$lang=(int)$ctx->language->id;
        $key=$shop.':'.$lang.':'.$id;
        if(!isset($this->data[$key])){
        $q=$db->prepare("SELECT p.is_virtual,p.cache_is_pack,ps.customizable,ps.available_for_order,ps.minimal_quantity
            FROM `{$p}product` p INNER JOIN `{$p}product_shop` ps ON ps.id_product=p.id_product AND ps.id_shop=? WHERE p.id_product=?");
        $q->execute([$shop,$id]);$settings=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$settings){throw new \OutOfBoundsException('Product unavailable');}
        $q=$db->prepare("SELECT pa.id_product_attribute,pa.reference,pas.minimal_quantity,pas.default_on,
            agl.public_name AS group_name,al.name AS attribute_name
            FROM `{$p}product_attribute` pa INNER JOIN `{$p}product_attribute_shop` pas
            ON pas.id_product_attribute=pa.id_product_attribute AND pas.id_product=pa.id_product AND pas.id_shop=?
            LEFT JOIN `{$p}product_attribute_combination` pac ON pac.id_product_attribute=pa.id_product_attribute
            LEFT JOIN `{$p}attribute` a ON a.id_attribute=pac.id_attribute
            LEFT JOIN `{$p}attribute_group` ag ON ag.id_attribute_group=a.id_attribute_group
            LEFT JOIN `{$p}attribute_group_lang` agl ON agl.id_attribute_group=ag.id_attribute_group AND agl.id_lang=?
            LEFT JOIN `{$p}attribute_lang` al ON al.id_attribute=a.id_attribute AND al.id_lang=?
            WHERE pa.id_product=? ORDER BY pa.id_product_attribute,ag.position,a.position LIMIT 2001");
        $q->execute([$shop,$lang,$lang,$id]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(count($rows)>2000){throw new CartConflict('Troppe varianti: contatta il referente per questo prodotto.');}
        $variants=[];$default=null;
        foreach($rows as $row){
            $v=(int)$row['id_product_attribute'];
            if(!$row['attribute_name'] || !$row['group_name']){throw new \RuntimeException('Incomplete variant translation');}
            if(!isset($variants[$v])){$variants[$v]=['id'=>$v,'label'=>'','reference'=>(string)($row['reference']!==''?$row['reference']:$product['reference']),'minimum'=>max(1,(int)$row['minimal_quantity'])];}
            $variants[$v]['label'].=($variants[$v]['label']!==''?' · ':'').$row['group_name'].': '.$row['attribute_name'];
            if((int)$row['default_on']===1){$default=$v;}
        }
        if($variants===[] && (int)$product['cache_default_attribute']>0){throw new \RuntimeException('Variant configuration unavailable');}
        if($variants===[]){$variants[0]=['id'=>0,'label'=>'Unica variante','reference'=>$product['reference'],'minimum'=>max(1,(int)$settings['minimal_quantity'])];$default=0;}
        $this->data[$key]=[$settings,$variants,$default];
        }
        [$settings,$variants,$default]=$this->data[$key];
        $selected??=$default??array_key_first($variants);
        if(!isset($variants[$selected])){throw new \OutOfBoundsException('Variant unavailable');}
        $v=$variants[$selected];
        $stock=(int)\Product::getQuantity($id,$selected,null,null);
        $backorder=\Product::isAvailableWhenOutOfStock(\StockAvailable::outOfStock($id,$shop));
        $supported=!(int)$settings['is_virtual'] && !(int)$settings['cache_is_pack'] && !(int)$settings['customizable'];
        $orderable=$supported && (bool)$settings['available_for_order'] && !\Configuration::isCatalogMode()
            && (bool)$product['show_price'] && (bool)\Group::getCurrent()->show_prices;
        return ['options'=>array_values($variants),'selected'=>$selected,'label'=>$v['label'],'reference'=>$v['reference'],
            'minimum'=>$v['minimum'],'stock'=>max(0,$stock),'backorder'=>$backorder,'orderable'=>$orderable,
            'available'=>$orderable && ($backorder || $stock>=$v['minimum']),
            'message'=>!$supported?'Questo tipo di prodotto richiede la gestione del referente.':(!$orderable?'Prodotto disponibile solo in consultazione.':($backorder?'Ordinabile secondo i tempi concordati.':($stock>=$v['minimum']?'Disponibile':'Attualmente non disponibile')))];
    }
}
