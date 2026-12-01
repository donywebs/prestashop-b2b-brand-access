<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;
final class CartRequest
{
    public static function parse(array $post): array
    {
        if(array_diff(array_keys($post),['action','id_product','id_product_attribute','quantity','b2b_cart_csrf'])!==[]){throw new \InvalidArgumentException('Unknown cart field');}
        $action=$post['action']??null;
        $id=CatalogInput::id($post,'id_product');$variant=CatalogInput::id($post,'id_product_attribute');
        $qty=CatalogInput::id($post,'quantity');
        if(!in_array($action,['set','remove'],true) || $id<1 || ($action==='set' && ($qty<1 || $qty>9999))){throw new \InvalidArgumentException('Invalid cart request');}
        return ['action'=>$action,'id_product'=>$id,'id_product_attribute'=>$variant,'quantity'=>$action==='remove'?0:$qty];
    }
}
