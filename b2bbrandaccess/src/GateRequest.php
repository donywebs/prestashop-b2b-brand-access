<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess;

/** Built by a trusted route adapter, NEVER from a browser-supplied route name. */
final class GateRequest
{
    public function __construct(
        public readonly string $route,
        public readonly string $method,
        public readonly bool $json = false,
        public readonly ?int $resourceId = null,
    ) {
        if (!in_array($route, ['login', 'registration', 'password', 'contact', 'cms', 'product', 'manufacturer', 'catalog', 'unknown'], true)) {
            throw new \InvalidArgumentException('Unknown route classification');
        }
        if (!in_array($method, ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], true)) {
            throw new \InvalidArgumentException('Invalid HTTP method');
        }
        if ($resourceId !== null && $resourceId < 1) {
            throw new \InvalidArgumentException('Invalid resource ID');
        }
    }
}
