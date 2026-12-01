<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchResult;
use Trep\B2BBrandAccess\BrandAccessResolver;
use Trep\B2BBrandAccess\ProductAccessChecker;

/** Defense in depth: never render output from an unverified search provider. */
final class ListingResultGuard
{
    public function __construct(
        private readonly BrandAccessResolver $resolver,
        private readonly ProductAccessChecker $checker,
    ) {}

    public function verify(array $params, \Context $context): void
    {
        $query=$params['query'] ?? null;
        $result=$params['result'] ?? null;
        if (!$query instanceof ProductSearchQuery || !$result instanceof ProductSearchResult) {
            throw new \UnexpectedValueException('Listing provider was not restricted');
        }
        $shop=(int)($context->shop->id ?? 0);
        $customer=$context->customer !== null && $context->customer->isLogged()
            ? (int)$context->customer->id : null;
        $access=$this->resolver->resolve($shop,$customer);
        $filtered=IndexedSearchProof::attempted($query)
            ? IndexedSearchProof::wasFiltered($query,$result,$access)
            : FacetedHookBridge::wasFiltered($query,$access);
        if (!$filtered) {
            throw new \UnexpectedValueException('Listing scope changed after filtering');
        }
        if (!$access->admitted) { throw new \UnexpectedValueException('Unapproved listing request'); }
        $ids=[];
        foreach ($result->getProducts() as $product) {
            if (!is_array($product) || !isset($product['id_product'])) {
                throw new \UnexpectedValueException('Invalid listing product');
            }
            $raw=$product['id_product'];
            if (!is_int($raw) && (!is_string($raw) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $raw))) {
                throw new \UnexpectedValueException('Invalid listing product ID');
            }
            $id=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($id===false) { throw new \UnexpectedValueException('Invalid listing product ID'); }
            $ids[]=$id;
        }
        foreach ($this->checker->checkMany($access,array_values(array_unique($ids))) as $allowed) {
            if (!$allowed) { throw new \UnexpectedValueException('Unauthorized listing product'); }
        }
    }
}
