<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;
/** No fallback to an unreviewed theme or to the old standalone layout. */
final class HummingbirdTheme
{
    public function verify(string $directory): string
    {
        $root=realpath($directory);
        if($root===false){throw new \RuntimeException('Active theme unavailable');}
        $config=\Symfony\Component\Yaml\Yaml::parseFile($root.'/config/theme.yml');
        if(($config['name']??null)!=='hummingbird' || (string)($config['version']??'')!=='2.0.0'){
            throw new \RuntimeException('This adapter requires Hummingbird 2.0.0');
        }
        foreach(['layouts/layout-full-width.tpl','layouts/layout-both-columns.tpl','catalog/listing/product-list.tpl',
            'catalog/product.tpl','catalog/_partials/miniatures/product.tpl','checkout/cart.tpl','customer/authentication.tpl','page.tpl','_partials/header.tpl',
            '_partials/footer.tpl','_partials/stylesheets.tpl','_partials/helpers.tpl'] as $file){
            if(!is_readable($root.'/templates/'.$file)){throw new \RuntimeException('Required Hummingbird template missing');}
        }
        if(!is_readable($root.'/assets/css/theme.css')){throw new \RuntimeException('Compiled Hummingbird stylesheet missing');}
        return $root;
    }
}
