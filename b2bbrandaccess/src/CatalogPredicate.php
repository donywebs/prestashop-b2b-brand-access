<?php
declare(strict_types=1);

namespace Trep\B2BBrandAccess;

/** A mandatory additional predicate, never a replacement for native shop rules. */
final class CatalogPredicate
{
    /** @return array{sql:string,parameters:array<string,int>} */
    public function build(AccessDecision $access, string $productAlias = 'p'): array
    {
        // Alias is internal, never accepted as a browser parameter.
        if (!preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]*\z/', $productAlias)) {
            throw new \InvalidArgumentException('Invalid SQL alias');
        }
        $ids = $access->manufacturerIds();
        if (!$access->admitted || $ids === []) {
            return ['sql' => '1 = 0', 'parameters' => []];
        }
        $parameters = [];
        $placeholders = [];
        foreach ($ids as $index => $id) {
            $key = 'b2b_brand_' . $index;
            $parameters[$key] = $id;
            $placeholders[] = ':' . $key;
        }
        return [
            'sql' => $productAlias . '.id_manufacturer IN (' . implode(', ', $placeholders) . ')',
            'parameters' => $parameters,
        ];
    }
}
