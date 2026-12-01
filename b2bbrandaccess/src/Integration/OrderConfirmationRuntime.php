<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use Trep\B2BBrandAccess\Infrastructure\RuntimeFactory;
use Trep\B2BBrandAccess\Security\CartAuthorizationDenied;

/** Native confirmation is a private customer page, not a provider callback. */
final class OrderConfirmationRuntime
{
    private int $customer=0;
    private int $cart=0;
    private string $key='';
    public function __construct(private readonly RuntimeFactory $runtime) {}

    public function dispatch(\Context $context): void
    {
        if (!\Tools::usingSecureMode() || \Shop::isFeatureActive()
            || !in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true) || $_POST!==[]
            || array_diff(array_keys($_GET),['controller','id_cart','id_order','id_module','key','id_lang'])) { $this->deny(); }
        foreach (['free_order','ajax','action','submitTransformGuestToCustomer','mylogout','logout'] as $field) {
            if (array_key_exists($field,$_GET)) { $this->deny(); }
        }
        $raw=$_GET['id_cart']??null;
        if (!is_string($raw) || !preg_match('/\A[1-9][0-9]*\z/',$raw)) { $this->deny(); }
        $cart=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($cart===false || !is_string($_GET['key']??null)) { $this->deny(); }
        if (!$context->customer instanceof \Customer || !$context->customer->isLogged()) { $this->deny(); }
        $this->customer=(int)$context->customer->id;$this->cart=$cart;$this->key=$_GET['key'];
        $this->checkContext($context);
        (new HummingbirdTheme())->verify(_PS_THEME_DIR_);
        NativeCommerceSurface::isolateModules();
    }

    public function checkContext(\Context $context): void
    {
        if (!$context->customer instanceof \Customer || !$context->customer->isLogged()
            || (int)$context->customer->id!==$this->customer) { $this->deny(); }
        $shop=(int)$context->shop->id;
        $this->runtime->orderVerifier($shop)->confirmation($shop,$this->customer,$this->cart,$this->key);
        NativeCommerceSurface::headers();
    }

    public function assign(\Context $context,array &$variables): void
    {
        $this->checkContext($context);
        $variables['b2b_checkout']=[
            'csrf'=>'','url'=>$context->link->getPageLink('order',true),
            'catalog'=>$context->link->getModuleLink('b2bbrandaccess','catalog',[],true),
            'cart'=>$context->link->getModuleLink('b2bbrandaccess','cart',[],true),
        ];
        $variables['page']['meta']['robots']='noindex,nofollow';
        $variables['page']['canonical']='';
    }
    public function layout(): string { return NativeCommerceSurface::layout(); }
    private function deny(): never { throw new CartAuthorizationDenied('Order unavailable'); }
}
