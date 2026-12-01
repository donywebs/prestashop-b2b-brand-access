<?php
if (!defined('_PS_VERSION_')) { exit; }

use Trep\B2BBrandAccess\Integration\PrivateResponse;

class B2bbrandaccessportalModuleFrontController extends ModuleFrontController
{
    public $ssl=true;
    public $auth=false;
    public function setMedia(): void {}
    public function initHeader(): void {}
    public function initFooter(): void {}
    public function initContent(): void {}

    public function display(): void
    {
        try {
            $this->module->assertPrivatePortal();
            $this->context->cookie->write();
            PrivateResponse::redirect($this->context->link->getModuleLink('b2bbrandaccess','catalog',[],true));
        } catch (Throwable $error) { PrivateResponse::fail($error,'portal-display'); }
    }
}
