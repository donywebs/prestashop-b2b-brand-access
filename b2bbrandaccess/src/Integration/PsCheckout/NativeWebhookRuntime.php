<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration\PsCheckout;

use Trep\B2BBrandAccess\Integration\NativeCommerceSurface;
use Trep\B2BBrandAccess\Security\CartAuthorizationDenied;

/** Narrow entry to ps_checkout's own authenticated, server-to-server webhook controllers. */
final class NativeWebhookRuntime
{
    private const CONTROLLERS = [
        'webhook' => 'Ps_CheckoutWebhookModuleFrontController',
        'dispatchwebhook' => 'ps_checkoutDispatchWebHookModuleFrontController',
    ];

    public function __construct(private readonly string $route)
    {
        if (!self::supports($route)) { self::deny(); }
    }

    public static function supports(string $route): bool
    {
        return array_key_exists($route, self::CONTROLLERS);
    }

    public function matches(object $controller): bool
    {
        return get_class($controller) === self::CONTROLLERS[$this->route];
    }

    public function dispatch(\Context $context): void
    {
        // Authentication of the notification remains inside ps_checkout: webhook verifies
        // HTTP_WEBHOOK_SECRET, DispatchWebHook verifies Svix/PSL with its provider services.
        if (!\Tools::usingSecureMode() || \Shop::isFeatureActive()
            || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $_POST !== []
            || array_diff(array_keys($_GET), ['fc', 'module', 'controller', 'id_lang'])
            || ($context->shop->id ?? 0) < 1) { self::deny(); }
        $module = \Module::getInstanceByName('ps_checkout');
        if (!$module instanceof \PaymentModule || !$module->isEnabledForShopContext()
            || $module->version !== '9.5.5.3') { self::deny(); }
        NativeCommerceSurface::isolateModules();
        NativeCommerceSurface::headers();
    }

    public function checkContext(\Context $context): void
    {
        if (($context->shop->id ?? 0) < 1 || \Shop::isFeatureActive()
            || !\Tools::usingSecureMode()) { self::deny(); }
        NativeCommerceSurface::headers();
    }

    private static function deny(): never
    {
        throw new CartAuthorizationDenied('Payment notification unavailable');
    }
}
