<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;
use Trep\B2BBrandAccess\{AccessDecision,ManufacturerAccessChecker};
use Trep\B2BBrandAccess\Infrastructure\RuntimeFactory;
use Trep\B2BBrandAccess\Repository\AuthorizedCatalog;
use Trep\B2BBrandAccess\Security\CatalogInput;

final class CatalogService
{
    public function __construct(private readonly RuntimeFactory $runtime) {}

    public function access(\Context $context): AccessDecision
    {
        return (new LoginAuthenticationGuard($this->runtime->resolver((int)$context->shop->id)))
            ->verify($context,['customer'=>$context->customer],true);
    }
    private function repository(\Context $context): AuthorizedCatalog
    {
        return new AuthorizedCatalog($this->runtime->connection(),_DB_PREFIX_,(int)$context->language->id,
            (int)\Configuration::get('PS_HOME_CATEGORY',null,null,(int)$context->shop->id));
    }

    /** Throws OutOfBoundsException before returning any restricted metadata. */
    public function read(\Context $context,string $kind,array $query): array
    {
        $access=$this->access($context);$repo=$this->repository($context);
        if($kind==='item'){
            $id=CatalogInput::id($query,'id_product');$row=$repo->product($access,$id);
            if($row===null){throw new \OutOfBoundsException('Product not available');}
            $variants=(new VariantService($this->runtime))->read($context,$row,
                array_key_exists('id_product_attribute',$query)?CatalogInput::id($query,'id_product_attribute'):null);
            $row['cache_default_attribute']=$variants['selected'];
            $row['reference']=$variants['reference'];
            $view=['variants'=>$variants,'kind'=>'item','total'=>1,'page'=>1,'page_size'=>24,'rows'=>[$row],
                'navigation'=>['brands'=>[],'categories'=>[]],'filters'=>[]];
        } else {
            $filters=CatalogInput::filters($query);$nav=$repo->navigation($access);
            if($filters['id_manufacturer']>0 && !(new ManufacturerAccessChecker($this->runtime->connection(),_DB_PREFIX_))
                ->allows($access,$filters['id_manufacturer'])){throw new \OutOfBoundsException('Brand not available');}
            if($filters['id_category']>0 && !in_array($filters['id_category'],array_column($nav['categories'],'id_category'),true)){
                throw new \OutOfBoundsException('Category not available');
            }
            $terms=null;
            if($filters['s']!==''){
                $minimum=filter_var(\Configuration::get('PS_SEARCH_MINWORDLEN',null,null,$access->shopId),FILTER_VALIDATE_INT);
                if($minimum===false || $minimum<1 || $minimum>128){throw new \RuntimeException('Search configuration unavailable');}
                $words=\Search::extractKeyWords($filters['s'],(int)$context->language->id,false,$context->language->iso_code);
                if(!is_array($words)){throw new \UnexpectedValueException('Invalid tokenizer result');}
                $terms=[];
                foreach($words as $word){
                    if(!is_string($word)){throw new \UnexpectedValueException('Invalid tokenizer word');}
                    if(strlen($word)>=$minimum){$terms[]=$word;}
                }
            }
            $view=$repo->listing($access,$filters['id_manufacturer'],$filters['id_category'],$terms,$filters['page'],$filters['sort']);
            $view['kind']='catalog';$view['navigation']=$nav;$view['filters']=$filters;
        }
        $view['products']=(new CatalogPresenter())->present($context,$view['rows']);
        unset($view['rows']);
        if($kind==='item'){$view['products'][0]['default_variant']=false;}
        // Recheck grants after native price/image operations; no permission cache shared between users.
        $fresh=$this->access($context);
        if($fresh->manufacturerIds()!==$access->manufacturerIds()) {throw new \RuntimeException('Catalog permissions changed');}
        return $view;
    }

    /** Check a native resource URL before redirecting; unauthorized product URLs return 404 directly. */
    public function nativeTarget(\Context $context,string $route,array $query): array
    {
        $access=$this->access($context);$repo=$this->repository($context);
        if($route==='product'){
            $id=CatalogInput::id($query,'id_product');
            if($repo->product($access,$id)===null){throw new \OutOfBoundsException('Product not available');}
            return ['item',['id_product'=>$id]];
        }
        $filters=CatalogInput::filters($query);
        if($route==='manufacturer' && $filters['id_manufacturer']>0
            && !(new ManufacturerAccessChecker($this->runtime->connection(),_DB_PREFIX_))->allows($access,$filters['id_manufacturer'])){
            throw new \OutOfBoundsException('Brand not available');
        }
        if($route==='category'){
            if($filters['id_category']<1 || !in_array($filters['id_category'],array_column($repo->navigation($access)['categories'],'id_category'),true)){
                // The shop home category is an alias for the complete authorized catalog.
                if($filters['id_category']!==(int)\Configuration::get('PS_HOME_CATEGORY',null,null,$access->shopId)){
                    throw new \OutOfBoundsException('Category not available');
                }
                $filters['id_category']=0;
            }
        }
        return ['catalog',$filters];
    }
}
