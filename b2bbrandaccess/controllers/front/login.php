<?php
if (!defined('_PS_VERSION_')) { exit; }

use Trep\B2BBrandAccess\Integration\HummingbirdRenderer;
use Trep\B2BBrandAccess\Integration\PrivateResponse;

/** Keeps native session/maintenance/password verification, with a module-owned view. */
class B2bbrandaccessloginModuleFrontController extends ModuleFrontController
{
    public $ssl=true;
    public $auth=false;
    private ?string $privateHtml=null;

    public function setMedia(): void {}
    public function initHeader(): void {}
    public function initFooter(): void {}

    public function initContent(): void
    {
        try {
            PrivateResponse::phase('login-form');
            $csrf=$this->module->privateLoginCsrf();
            if ($this->context->customer->isLogged()) {
                PrivateResponse::redirect($this->context->link->getModuleLink('b2bbrandaccess','portal',[],true));
            }
            $action=$this->context->link->getModuleLink('b2bbrandaccess','login',[],true);
            $form=$this->makeLoginForm()->setAction($action);
            // Request policy was checked in InitBefore; never forward arbitrary form parameters.
            $form->fillWith(($_SERVER['REQUEST_METHOD']??'GET')==='POST' ? [
                'email'=>$_POST['email']??'', 'password'=>$_POST['password']??'', 'back'=>'',
            ] : []);
            if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                PrivateResponse::phase('login-submit');
                if ($form->submit()) {
                    // actionAuthentication runs the B2B guard after native password verification.
                    // Verify again so a missing actionAuthentication registration cannot grant access.
                    $this->module->verifyPrivateCustomer();
                    $this->context->cookie->write();
                    PrivateResponse::redirect($this->context->link->getModuleLink('b2bbrandaccess','portal',[],true));
                }
            }
            PrivateResponse::phase('login-render');
            $this->privateHtml=(new HummingbirdRenderer())->login(
                $this->context,$form->getTemplateVariables(),$action,$csrf
            );
        } catch (Throwable $error) { PrivateResponse::fail($error,'login-content'); }
    }

    public function display(): void
    {
        try {
            if ($this->privateHtml===null) { throw new RuntimeException('Private login not rendered'); }
            PrivateResponse::phase('login-cookie');
            $this->context->cookie->write();
            PrivateResponse::send($this->privateHtml,200,false,true,true);
        } catch (Throwable $error) { PrivateResponse::fail($error,'login-display'); }
    }
}
