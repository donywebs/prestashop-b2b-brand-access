<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;
use PrestaShop\PrestaShop\Adapter\Product\PriceFormatter;

/** Only preauthorized rows enter native pricing; expose a fixed set of fields. */
final class CatalogPresenter
{
    public function present(\Context $context,array $rows): array
    {
        $group=\Group::getCurrent();
        $tax=(int)\Group::getPriceDisplayMethod((int)$group->id)===0;
        $formatter=new PriceFormatter();$result=[];
        foreach($rows as $row){
            $price=null;
            if((bool)$group->show_prices && (bool)$row['show_price']){
                $amount=\Product::getPriceStatic(id_product:$row['id_product'],usetax:$tax,
                    id_product_attribute:$row['cache_default_attribute']>0?$row['cache_default_attribute']:null,
                    id_customer:(int)$context->customer->id,context:$context);
                if(!is_numeric($amount) || !is_finite((float)$amount) || (float)$amount<0){throw new \UnexpectedValueException('Invalid native price');}
                $price=$formatter->format((float)$amount,$context->currency);
            }
            $image=null;
            if($row['id_image']>0){
                $image=$context->link->getImageLink($row['link_rewrite'],$row['id_product'].'-'.$row['id_image'],'home_default');
                if(!is_string($image) || $image==='' || preg_match('/[\x00-\x20]/',$image)){throw new \UnexpectedValueException('Invalid product image URL');}
                if(str_starts_with($image,'//')){$image='https:'.$image;}
                if(str_starts_with($image,'http://')){$image='https://'.substr($image,7);}
                if(!str_starts_with($image,'https://') && !(str_starts_with($image,'/') && !str_starts_with($image,'//'))){throw new \UnexpectedValueException('Invalid image scheme');}
            }
            $description=$row['description']??$row['description_short']??'';
            $description=preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is','',(string)$description);
            $description=preg_replace('~</?(p|div|br|li|h[1-6])\b[^>]*>~i',"\n",$description??'');
            $result[]=['id_product'=>$row['id_product'],'id_manufacturer'=>$row['id_manufacturer'],
                'name'=>(string)$row['name'],'brand'=>(string)$row['brand_name'],'reference'=>(string)$row['reference'],
                'url'=>$context->link->getModuleLink('b2bbrandaccess','item',['id_product'=>$row['id_product']],true),
                'image'=>$image,'price'=>$price,'tax_label'=>$tax?'IVA inclusa':'IVA esclusa',
                'default_variant'=>$row['cache_default_attribute']>0,
                'description'=>trim(html_entity_decode(strip_tags($description??''),ENT_QUOTES|ENT_HTML5,'UTF-8'))];
        }
        return $result;
    }
}
