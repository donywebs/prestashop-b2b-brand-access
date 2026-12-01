<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use Trep\B2BBrandAccess\Infrastructure\RuntimeFactory;
use Trep\B2BBrandAccess\Security\{CartAuthorizationDenied,CustomerCartLock,LoginCsrfToken};

/** Delegates order creation to the official offline module. No custom order/amount persistence. */
final class OfflinePaymentRuntime
{
    private const CONTROLLERS=[
        'ps_wirepayment'=>'Ps_WirepaymentValidationModuleFrontController',
        'ps_cashondelivery'=>'Ps_CashondeliveryValidationModuleFrontController',
    ];
    private int $customer=0;
    private int $cart=0;
    private ?CustomerCartLock $lock=null;
    public function __construct(private readonly RuntimeFactory $runtime,private readonly string $moduleName)
    {
        if (!self::supports($moduleName,'validation')) { $this->deny(); }
    }
    public static function supports(string $module,string $controller): bool
    {
        return $controller==='validation' && isset(self::CONTROLLERS[$module]);
    }
    public function matches(object $controller): bool {return get_class($controller)===self::CONTROLLERS[$this->moduleName];}

    public function dispatch(\Context $context): void
    {
        if (!\Tools::usingSecureMode() || \Shop::isFeatureActive() || ($_SERVER['REQUEST_METHOD']??'')!=='POST'
            || !$context->customer instanceof \Customer || !$context->customer->isLogged()) { $this->deny(); }
        if (($_POST['b2b_offline_validation']??null)!=='1'
            || array_diff(array_keys($_POST),['b2b_checkout_csrf','b2b_terms','b2b_offline_validation'])
            || array_diff(array_keys($_GET),['fc','module','controller','id_lang'])) { $this->deny(); }
        $module=\Module::getInstanceByName($this->moduleName);
        if (!$module instanceof \PaymentModule || !$module->isEnabledForShopContext()) { $this->deny(); }
        $this->customer=(int)$context->customer->id;$this->cart=(int)$context->cookie->id_cart;
        $shop=(int)$context->shop->id;
        $this->lock=new CustomerCartLock($this->runtime->connection(),_DB_PREFIX_,$shop,$this->customer);
        $this->runtime->checkoutVerifier($shop)->beforePayment($shop,$this->customer,$this->cart);
        (new NativeCheckoutSession(new LoginCsrfToken()))->prepare($context->cookie,$this->customer,$this->cart,
            'POST',$_GET,$_POST,null,time());
        NativeCommerceSurface::isolateModules();
        NativeCommerceSurface::headers();
    }

    public function checkContext(\Context $context,bool $initialized): void
    {
        if (!$context->customer instanceof \Customer || !$context->customer->isLogged()
            || (int)$context->customer->id!==$this->customer || (int)$context->cookie->id_cart!==$this->cart) { $this->deny(); }
        $shop=(int)$context->shop->id;
        $this->runtime->checkoutVerifier($shop)->beforePayment($shop,$this->customer,$this->cart);
        if (!$initialized) { return; }
        $cart=$context->cart;
        if (!$cart instanceof \Cart || (int)$cart->id!==$this->cart || (int)$cart->id_customer!==$this->customer
            || (int)$cart->id_shop!==$shop) { $this->deny(); }
        (new NativePaymentEligibility())->verify($context,$this->moduleName,$_POST['b2b_terms']??[]);
        // Native module postProcess remains responsible for validateOrder(), native state and confirmation redirect.
    }
    private function deny(): never {throw new CartAuthorizationDenied('Payment unavailable');}
}
