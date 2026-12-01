<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use PrestaShop\Module\FacetedSearch\Product\Search;
use PrestaShop\Module\FacetedSearch\Adapter\MySQL;
use Trep\B2BBrandAccess\AccessDecision;
use Trep\B2BBrandAccess\Infrastructure\RuntimeFactory;

/** PrestaShop ps_facetedsearch 5.1.0 hook boundary. Fail closed on unexpected payloads. */
final class FacetedHookBridge
{
    private ?AccessDecision $decision = null;
    private static ?\WeakMap $filteredQueries = null;

    public function __construct(
        private readonly RuntimeFactory $runtime,
        private readonly FacetedSearchAdapter $filter,
    ) {}

    public function restrict(array $params, \Context $context): void
    {
        $search=$params['search'] ?? null;
        if (!$search instanceof Search || !$search->getSearchAdapter() instanceof MySQL) {
            throw new \UnexpectedValueException('Unexpected faceted search adapter');
        }
        $decision=$this->decision($context);
        $this->filter->apply($search->getSearchAdapter(),$decision);
        $query=$search->getQuery();
        if (!$query instanceof \PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery) {
            throw new \UnexpectedValueException('Unexpected faceted search query');
        }
        self::$filteredQueries ??= new \WeakMap();
        self::$filteredQueries[$query]=self::scope($decision);
    }

    public static function wasFiltered(\PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery $query,AccessDecision $decision): bool
    {
        return self::$filteredQueries !== null && isset(self::$filteredQueries[$query])
            && hash_equals(self::$filteredQueries[$query],self::scope($decision));
    }

    public static function scope(AccessDecision $decision): string
    {
        return hash('sha256',json_encode([
            $decision->shopId,$decision->customerId,$decision->admitted,$decision->manufacturerIds(),
        ],JSON_THROW_ON_ERROR));
    }

    public function scopeCache(array &$params, \Context $context): void
    {
        if (!isset($params['filterKey']) || !is_string($params['filterKey'])) {
            throw new \UnexpectedValueException('Missing faceted cache key');
        }
        $decision=$this->decision($context);
        $db=$this->runtime->connection();
        $p=_DB_PREFIX_;
        $revision=$db->prepare("SELECT revision FROM `{$p}b2b_policy_revision` WHERE id_shop=?");
        $revision->execute([$decision->shopId]);
        $value=$revision->fetchColumn();
        if ($value===false || !ctype_digit((string)$value)) {
            throw new \RuntimeException('Policy revision unavailable');
        }
        $nativeGroups=[];
        if ($decision->customerId>0) {
            $statement=$db->prepare("SELECT id_group FROM `{$p}customer_group` WHERE id_customer=? ORDER BY id_group");
            $statement->execute([$decision->customerId]);
            $nativeGroups=array_map('intval',$statement->fetchAll(\PDO::FETCH_COLUMN));
        }
        $params['filterKey'].=$this->filter->cacheSuffix($decision,$nativeGroups,(int)$value);
    }

    private function decision(\Context $context): AccessDecision
    {
        $shop=(int)($context->shop->id ?? 0);
        $customer=$context->customer !== null && $context->customer->isLogged()
            ? (int)$context->customer->id : null;
        if ($this->decision === null || $this->decision->shopId!==$shop || $this->decision->customerId!==($customer ?? 0)) {
            $this->decision=$this->runtime->resolver($shop)->resolve($shop,$customer);
        }
        return $this->decision;
    }
}
