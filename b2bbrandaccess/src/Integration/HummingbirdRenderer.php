<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;
use Trep\B2BBrandAccess\Infrastructure\RuntimeFactory;
use Trep\B2BBrandAccess\Repository\AuthorizedCatalog;

/** Real active-theme templates; isolated Smarty adapters never dispatch arbitrary module widgets. */
final class HummingbirdRenderer
{
    public function render(\Context $ctx,array $view,string $logoutToken,string $cartToken): string
    {
        $root=(new HummingbirdTheme())->verify(_PS_THEME_DIR_);
        $moduleRoot=dirname(__DIR__,2);$templates=$moduleRoot.'/views/templates/front/hummingbird';
        $runtime=new RuntimeFactory();$public=$view['kind']==='login';
        $access=$public?null:(new CatalogService($runtime))->access($ctx);
        $navigation=$public?['brands'=>[],'categories'=>[]]:($view['navigation']??(new AuthorizedCatalog($runtime->connection(),_DB_PREFIX_,(int)$ctx->language->id,
            (int)\Configuration::get('PS_HOME_CATEGORY',null,null,(int)$ctx->shop->id)))->navigation($access));
        $route=static fn(string $name,array $params=[]):string=>$ctx->link->getModuleLink('b2bbrandaccess',$public?'login':$name,$public?[]:$params,true);
        foreach($navigation['brands'] as &$brand){$brand['url']=$route('catalog',['id_manufacturer'=>$brand['id_manufacturer']]);}unset($brand);
        foreach($navigation['categories'] as &$category){$category['url']=$route('catalog',['id_category'=>$category['id_category']]);}unset($category);
        $cartCount=0;
        if(!$public && (int)($ctx->cart->id??0)>0){
            foreach((new NativeCartService($runtime))->state($ctx)->rows($access,(int)$ctx->cart->id) as $line){$cartCount+=$line['quantity'];}
        }
        $base=self::url($ctx->link->getBaseLink((int)$ctx->shop->id,true));
        $themeUri=self::url($ctx->link->getMediaLink(_THEME_DIR_.'assets/css/theme.css'));
        $moduleUri=$base.'modules/b2bbrandaccess/';
        $shopName=(string)\Configuration::get('PS_SHOP_NAME',null,null,(int)$ctx->shop->id);
        if($shopName===''){$shopName='the shop';}
        $logo=false;$logoFile=(string)\Configuration::get('PS_LOGO',null,null,(int)$ctx->shop->id);
        if($logoFile!=='' && basename($logoFile)===$logoFile && preg_match('/\.(png|jpe?g|gif|webp)$/i',$logoFile)){
            $dimensions=@getimagesize(_PS_IMG_DIR_.$logoFile);
            if($dimensions){$logo=['src'=>$base.'img/'.rawurlencode($logoFile),'width'=>(int)$dimensions[0],'height'=>(int)$dimensions[1]];}
        }
        $products=[];
        foreach($view['products'] as $p){
            $p['id']=$p['id_product'];$p['id_product_attribute']=$p['id_product_attribute']??($view['variants']['selected']??0);
            $p['show_price']=$p['price']!==null;$p['flags']=[];$p['main_variants']=[];$p['has_discount']=false;
            $p['add_to_cart_url']=null;$p['cover']=$p['image']?['legend'=>$p['name'],'bySize'=>$this->sizes(self::url($p['image']))]:false;
            $p['labels']=['tax_long'=>$p['tax_label']];$p['ecotax']=['amount'=>0];$p['is_customizable']=false;
            $p['attachments']=[];$p['extraContent']=[];$p['description_short']='';
            if($view['kind']==='cart'){$p['url']=$route('item',['id_product'=>$p['id_product'],'id_product_attribute'=>$p['id_product_attribute']]);}
            $products[]=$p;
        }
        $view['products']=$products;
        $title=match($view['kind']){'item'=>$products[0]['name'],'cart'=>'Il tuo carrello','login'=>'Accesso rivenditori','terms'=>$view['title'],default=>'Catalogo riservato'};
        $view['previous']=null;$view['next']=null;$view['pages']=1;
        if($view['kind']==='catalog'){
            $view['pages']=max(1,(int)ceil($view['total']/$view['page_size']));
            if($view['page']>1){$view['previous']=$route('catalog',array_replace($view['filters'],['page'=>$view['page']-1]));}
            if($view['page']<$view['pages']){$view['next']=$route('catalog',array_replace($view['filters'],['page'=>$view['page']+1]));}
        }
        $smarty=new \Smarty();
        $compile=rtrim(_PS_CACHE_DIR_,'/').'/smarty/compile/b2bbrandaccess-hummingbird';
        if(!is_dir($compile) && !mkdir($compile,0770,true) && !is_dir($compile)){throw new \RuntimeException('Theme compile directory unavailable');}
        $smarty->setCompileDir($compile);$smarty->setCacheDir($compile);$smarty->setTemplateDir([$root.'/templates',$templates]);
        $smarty->caching=\Smarty::CACHING_OFF;$smarty->compile_check=true;$smarty->escape_html=true;
        $smarty->compile_id='b2b060_'.substr(hash('sha256',$root.'|'.$templates),0,16);
        $smarty->registerPlugin('modifier','classnames',static function(array $classes): string {
            $result=[];foreach($classes as $key=>$value){if(is_int($key)){$result[]=$value;}elseif($value){$result[]=$key;}}return implode(' ',$result);
        });
        $smarty->registerPlugin('modifier','date',static fn(string $format):string=>date($format));
        $smarty->registerPlugin('function','l',static function(array $params)use($ctx):string{
            $message=(string)($params['s']??'');$arguments=$params['sprintf']??[];
            $value=$ctx->getTranslator()->trans($message,$arguments,(string)($params['d']??'Shop.Theme.Global'));
            return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        });
        foreach(['url','render'] as $unsupported){
            $smarty->registerPlugin('function',$unsupported,static function():never{throw new \RuntimeException('Unaudited native theme action');});
        }
        $smarty->registerPlugin('function','hook',static function(array $params)use($smarty,$templates):string{
            // Template-local adapter, not Hook::exec; unknown hooks produce no public content.
            $file=match($params['h']??''){
                'displayNav1'=>'notice.tpl','displayTop'=>'header-tools.tpl','displayNavFullWidth'=>'navigation.tpl',
                'displayFooter'=>'footer-links.tpl',default=>null};
            return $file===null?'':$smarty->fetch($templates.'/'.$file);
        });
        $smarty->assign([
            'b2b_templates'=>$templates,'layout'=>$templates.'/layout.tpl','b2b'=>$view,'b2b_title'=>$title,
            'b2b_navigation'=>$navigation,'b2b_logout_token'=>$logoutToken,'b2b_cart_token'=>$cartToken,
            'b2b_urls'=>['catalog'=>$route('catalog'),'cart'=>$route('cart'),'item'=>$route('item'),'logout'=>$route('logout'),'checkout'=>$view['kind']==='cart'?$ctx->link->getPageLink('order',true):''],
            'b2b_cart_count'=>$cartCount,'b2b_shop_name'=>$shopName,
            'language'=>['locale'=>$ctx->language->locale??$ctx->language->iso_code],
            // Hummingbird scopes the product grid and several page components
            // through body classes normally supplied by the core controller.
            // This private renderer bypasses that controller, so provide the
            // same full-width layout marker explicitly.
            'page'=>['page_name'=>'b2b-'.$view['kind'],'body_classes'=>[
                'layout-full-width'=>true,
                'b2b-hummingbird'=>true,
                'page-'.$view['kind']=>true,
            ]],
            'shop'=>['name'=>$shopName,'logo_details'=>$logo],
            'configuration'=>['is_catalog'=>$public,'taxes_enabled'=>true,'display_taxes_label'=>true],
            'urls'=>['pages'=>['index'=>$route('catalog'),'cart'=>$route('cart'),'my_account'=>$route('catalog')],
                'no_picture_image'=>['bySize'=>$this->sizes($moduleUri.'views/img/no-product.svg')]],
            'stylesheets'=>['external'=>[['uri'=>$themeUri,'media'=>'all'],['uri'=>$moduleUri.'views/css/hummingbird-b2b.css?v=0.7.2','media'=>'all']],'inline'=>[]],
            'breadcrumb'=>['count'=>2,'links'=>[['url'=>$route('catalog'),'title'=>'Catalogo riservato'],['url'=>'','title'=>$title]]],
            'listing'=>['label'=>$title,'products'=>$products,'rendered_active_filters'=>''],
            'cart'=>['products_count'=>$cartCount,'products'=>$products],
            'product'=>$products[0]??null,'product_manufacturer'=>(object)['name'=>$products[0]['brand']??'',
                'url'=>isset($products[0])?$route('catalog',['id_manufacturer'=>$products[0]['id_manufacturer']]):''],
            'displayUnitPrice'=>false,'displayPackPrice'=>false,'priceDisplay'=>1,'accessories'=>[],'category'=>null,
        ]);
        $file=match($view['kind']){'catalog'=>'catalog.tpl','item'=>'product.tpl','cart'=>'cart.tpl','login'=>'login.tpl','terms'=>'terms.tpl',default=>throw new \InvalidArgumentException('Unknown theme page')};
        $html=$smarty->fetch($templates.'/'.$file);
        if(!$public){
            $fresh=(new CatalogService($runtime))->access($ctx);
            if($fresh->manufacturerIds()!==$access->manufacturerIds()){throw new \RuntimeException('Permissions changed during rendering');}
        }
        return $html;
    }
    public function login(\Context $ctx,array $form,string $action,string $csrf): string
    {
        $data=(new PrivateLoginRenderer())->viewData($form,$action,$csrf);
        $data['registration_url']=$ctx->link->getModuleLink('b2bbrandaccess','registration',[],true);
        return $this->render($ctx,['kind'=>'login','products'=>[],'login'=>$data],'','');
    }
    private function sizes(string $url): array
    {
        $sizes=[];foreach(['default_xs','default_sm','default_md','default_lg','home_default'] as $size){$sizes[$size]=['url'=>$url,'width'=>360,'height'=>450,'sources'=>[]];}return $sizes;
    }
    private static function url(string $url): string
    {
        if(str_starts_with($url,'//')){$url='https:'.$url;}
        if(str_starts_with($url,'http://')){$url='https://'.substr($url,7);}
        if(!str_starts_with($url,'https://') || preg_match('/[\x00-\x20]/',$url)){throw new \RuntimeException('Invalid theme asset URL');}
        return $url;
    }
}
