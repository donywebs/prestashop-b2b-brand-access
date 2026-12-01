<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;
final class CatalogInput
{
    /** Prevent native FrontController side effects before it initializes private module pages. */
    public static function rejectCoreActions(array $query,array $post): void
    {
        foreach (['logout','mylogout','recover_cart','token_cart','id_customer','id_cart','id_currency','SubmitCurrency','submitCurrency'] as $key) {
            if (array_key_exists($key,$query) || array_key_exists($key,$post)) {
                throw new \InvalidArgumentException('Unsupported native action');
            }
        }
    }
    public static function id(array $input,string $key,int $default=0): int
    {
        if(!array_key_exists($key,$input)){return $default;}
        $value=$input[$key];
        if(!is_string($value) || !preg_match('/\A[0-9]+\z/',$value)) {throw new \InvalidArgumentException('Invalid numeric input');}
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if($id===false){throw new \InvalidArgumentException('Invalid numeric input');}
        return $id;
    }
    public static function filters(array $input): array
    {
        $search=$input['s']??'';$sort=$input['sort']??'name.asc';$page=self::id($input,'page',1);
        if(!is_string($search) || strlen($search)>256 || !preg_match('//u',$search) || preg_match('/[\x00-\x1f\x7f]/',$search)
            || !is_string($sort) || !in_array($sort,['name.asc','name.desc','date.desc'],true) || $page<1 || $page>10000){
            throw new \InvalidArgumentException('Invalid catalog request');
        }
        return ['id_manufacturer'=>self::id($input,'id_manufacturer'),'id_category'=>self::id($input,'id_category'),
            's'=>trim($search),'sort'=>$sort,'page'=>$page];
    }
}
