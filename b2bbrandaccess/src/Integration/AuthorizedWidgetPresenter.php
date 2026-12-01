<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use PrestaShop\PrestaShop\Adapter\Image\ImageRetriever;
use PrestaShop\PrestaShop\Adapter\Presenter\Product\ProductListingPresenter;
use PrestaShop\PrestaShop\Adapter\Product\PriceFormatter;
use PrestaShop\PrestaShop\Adapter\Product\ProductColorsRetriever;
use Trep\B2BBrandAccess\Infrastructure\RuntimeFactory;
use Trep\B2BBrandAccess\ProductAccessChecker;
use Trep\B2BBrandAccess\Repository\AuthorizedWidgetProducts;

/** Replacement card data for the homepage. Requires catalog-free public layouts. */
final class AuthorizedWidgetPresenter
{
    public function __construct(private readonly RuntimeFactory $runtime) {}

    /** @return array<string,list<mixed>> */
    public function home(\Context $context): array
    {
        $shop=(int)($context->shop->id ?? 0);
        $customer=$context->customer !== null && $context->customer->isLogged()
            ? (int)$context->customer->id : null;
        $access=$this->runtime->resolver($shop)->resolve($shop,$customer);
        if (!$access->admitted || $access->manufacturerIds()===[]) {
            return ['new'=>[],'featured'=>[],'best_sellers'=>[]];
        }
        $selector=new AuthorizedWidgetProducts($this->runtime->connection(),_DB_PREFIX_);
        $days=(int)\Configuration::get('PS_NB_DAYS_NEW_PRODUCT');
        $new=$days>0
            ? $selector->select($access,'new',8,null,(new \DateTimeImmutable('now'))->modify('-'.($days-1).' days')->setTime(0,0))
            : [];
        $homeCategory=(int)\Configuration::get('PS_HOME_CATEGORY');
        $featured=$homeCategory>0 ? $selector->select($access,'featured',8,$homeCategory) : [];
        $bestsellers=$selector->select($access,'best_sellers',8);
        $sections=['new'=>$new,'featured'=>$featured,'best_sellers'=>$bestsellers];
        $ids=array_values(array_unique(array_merge(...array_values($sections))));
        // A group/brand/product may change while the three selectors run.
        // Resolve from the database again before native product hydration.
        (new WidgetSelectionVerifier($this->runtime->resolver($shop),
            new ProductAccessChecker($this->runtime->connection(),_DB_PREFIX_)))->verify($access,$ids);
        // Bulk assembly is the native PS 9 product-card path. No unrestricted
        // Product::getNewProducts/ProductSale call precedes the ACL query.
        return $this->present($context,$sections);
    }

    /** @param array<string,list<int>> $sections @return array<string,list<mixed>> */
    private function present(\Context $context,array $sections): array
    {
        $ids=array_values(array_unique(array_merge(...array_values($sections))));
        if ($ids===[]) { return array_fill_keys(array_keys($sections),[]); }
        $raw=array_map(static fn(int $id):array=>['id_product'=>$id],$ids);
        $assembled=(new \ProductAssembler($context))->assembleProducts($raw);
        if (!is_array($assembled) || count($assembled)!==count($ids)) {
            throw new \UnexpectedValueException('Product assembler returned unexpected cards');
        }
        $allowed=array_fill_keys($ids,true);
        $factory=new \ProductPresenterFactory($context);
        $settings=$factory->getPresentationSettings();
        $presenter=new ProductListingPresenter(
            new ImageRetriever($context->link),$context->link,new PriceFormatter(),
            new ProductColorsRetriever(),$context->getTranslator()
        );
        $cards=[];
        foreach ($assembled as $product) {
            if (!is_array($product) || !isset($product['id_product'])
                || !isset($allowed[(int)$product['id_product']])) {
                throw new \UnexpectedValueException('Product assembler changed selection');
            }
            $cards[(int)$product['id_product']]=$presenter->present($settings,$product,$context->language);
        }
        $result=[];
        foreach ($sections as $name=>$productIds) {
            $result[$name]=[];
            foreach ($productIds as $id) {
                if (!isset($cards[$id])) { throw new \UnexpectedValueException('Product card missing'); }
                $result[$name][]=$cards[$id];
            }
        }
        return $result;
    }
}
