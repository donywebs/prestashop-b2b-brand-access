<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration\PsCheckout;
use Trep\B2BBrandAccess\Infrastructure\RuntimeFactory;
use Trep\B2BBrandAccess\Integration\{NativeCheckoutSession,NativeCommerceSurface,NativePaymentEligibility};
use Trep\B2BBrandAccess\Security\{CartAuthorizationDenied,CustomerCartLock,LoginCsrfToken};

/** Audited browser POSTs only. Does not whitelist provider callbacks or express checkout. */
final class BrowserRuntime
{
    private int $customer=0;
    private int $cart=0;
    private array $payload=[];
    private array $terms=[];
    private ?CustomerCartLock $lock=null;
    public function __construct(private readonly RuntimeFactory $runtime,private readonly string $route)
    {
        if (!self::supports($route)) {self::deny();}
    }
    public static function supports(string $route): bool {return in_array($route,['create','check','validate'],true);}
    public function matches(object $controller): bool {return get_class($controller)==='Ps_Checkout'.ucfirst($this->route).'ModuleFrontController';}
    public function dispatch(\Context $context,string $raw): void
    {
        if (!\Tools::usingSecureMode() || \Shop::isFeatureActive() || !$context->customer instanceof \Customer
            || !$context->customer->isLogged() || $_POST!==[]
            || array_diff(array_keys($_GET),['fc','module','controller','token','id_lang'])) {self::deny();}
        $module=\Module::getInstanceByName('ps_checkout');
        if (!$module instanceof \PaymentModule || !$module->isEnabledForShopContext() || $module->version!=='9.5.5.3') {self::deny();}
        $this->payload=(new BrowserPayload())->read($this->route,$_SERVER['REQUEST_METHOD']??'', $raw);
        $this->customer=(int)$context->customer->id;$this->cart=(int)$context->cookie->id_cart;
        $shop=(int)$context->shop->id;
        // Validate existing session CSRF before taking a lock or entering native initialization.
        (new NativeCheckoutSession(new LoginCsrfToken()))->prepare($context->cookie,$this->customer,$this->cart,
            'POST',$_GET,[], $_SERVER['HTTP_X_B2B_CHECKOUT_CSRF']??null,time());
        $terms=$_SERVER['HTTP_X_B2B_CHECKOUT_TERMS']??'';
        if (!is_string($terms) || strlen($terms)>8192) {self::deny();}
        try {$accepted=json_decode(rawurldecode($terms),false,16,JSON_THROW_ON_ERROR);} catch (\JsonException $error) {self::deny();}
        if (!$accepted instanceof \stdClass) {self::deny();}
        $this->terms=(array)$accepted;
        $this->lock=new CustomerCartLock($this->runtime->connection(),_DB_PREFIX_,$shop,$this->customer);
        $this->authorize($shop);
        NativeCommerceSurface::isolateModules();NativeCommerceSurface::headers();
    }
    public function checkContext(\Context $context,bool $initialized): void
    {
        if (!$context->customer instanceof \Customer || !$context->customer->isLogged()
            || (int)$context->customer->id!==$this->customer || (int)$context->cookie->id_cart!==$this->cart) {self::deny();}
        $shop=(int)$context->shop->id;$this->authorize($shop);
        if ($initialized) {
            if (!$context->cart instanceof \Cart || (int)$context->cart->id!==$this->cart
                || (int)$context->cart->id_customer!==$this->customer || (int)$context->cart->id_shop!==$shop) {self::deny();}
            (new NativePaymentEligibility())->verify($context,'ps_checkout',$this->terms);
        }
        NativeCommerceSurface::headers();
    }
    private function authorize(int $shop): void
    {
        $guard=$this->runtime->checkoutVerifier($shop);
        if ($this->route==='create') {$guard->beforePayment($shop,$this->customer,$this->cart);return;}
        (new OrderBinding($this->runtime->connection(),_DB_PREFIX_,$guard))->beforeCapture($shop,$this->customer,$this->cart,$this->payload['orderID']);
    }
    private static function deny(): never {throw new CartAuthorizationDenied('Payment unavailable');}
}
