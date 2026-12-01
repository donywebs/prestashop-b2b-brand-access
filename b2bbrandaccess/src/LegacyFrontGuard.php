<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess;

/**
 * Development bridge for actionFrontControllerInitBefore/After (PS 9.1.5).
 * Not registered by a module yet. All rendering remains CLOSED until reviewed
 * templates/listings are implemented. In particular native login templates can
 * contain homepage widgets: a public route does not make those widgets safe.
 */
final class LegacyFrontGuard
{
    public function __construct(
        private readonly BrandAccessResolver $resolver,
        private readonly ProductAccessChecker $products,
        private readonly CatalogGate $gate,
        private readonly ManufacturerAccessChecker $manufacturers,
    ) {}

    public function handle(\FrontController $controller, \Context $context): void
    {
        $json = (bool) $controller->ajax;
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        try {
            $route = match (get_class($controller)) {
                'AuthController' => 'login',
                'RegistrationController' => 'registration',
                'PasswordController' => 'password',
                'ContactController' => 'contact',
                'CmsController' => 'cms',
                'ProductController' => 'product',
                'ManufacturerController' => 'manufacturer',
                'IndexController', 'CategoryController', 'SearchController',
                'NewProductsController', 'BestSalesController', 'PricesDropController' => 'catalog',
                default => 'unknown',
            };
            $id = null;
            $key = match ($route) {
                'product' => 'id_product', 'manufacturer' => 'id_manufacturer', 'cms' => 'id_cms', default => null,
            };
            if ($key !== null) {
                $value = \Tools::getValue($key, null);
                if ($value !== null && $value !== false) {
                    // No arrays, negative values, partial numeric strings or integer overflow.
                    $valid = is_int($value) || (is_string($value) && preg_match('/\A[1-9][0-9]*\z/', $value));
                    $id = $valid ? filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
                    if ($id === false) { DeniedResponse::emit(GateResult::reject(404), $json, $method === 'HEAD'); }
                }
            }
            $customerId = $context->customer !== null && $context->customer->isLogged()
                ? (int) $context->customer->id : null;
            // Resolve anew on each hook: no customer identity retained across recovery/logout.
            $access = $this->resolver->resolve((int) $context->shop->id, $customerId);
            $resourceAllowed = false;
            if ($id !== null && $route === 'manufacturer') { $resourceAllowed = $this->manufacturers->allows($access,$id); }
            if ($id !== null && $route === 'product') { $resourceAllowed = $this->products->checkMany($access, [$id])[$id]; }
            $result = $this->gate->decide(new GateRequest($route,$method,$json,$id), $access, $resourceAllowed);
            // Public native templates aren't audited yet either. Do not open them by accident.
            if ($result->allowed()) { $result = GateResult::reject(503); }
        } catch (\Throwable $error) {
            // No request data, credentials, SQL or stack traces in the client response.
            error_log('b2bbrandaccess: front authorization failed');
            $result = GateResult::reject(503);
        }
        DeniedResponse::emit($result, $json, $method === 'HEAD');
    }
}
