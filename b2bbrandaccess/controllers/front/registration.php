<?php
if (!defined('_PS_VERSION_')) { exit; }

use Trep\B2BBrandAccess\Integration\PrivateRegistrationRenderer;
use Trep\B2BBrandAccess\Integration\PrivateResponse;
use Trep\B2BBrandAccess\DeniedResponse;
use Trep\B2BBrandAccess\GateResult;

/** Public request form; customer creation still uses PrestaShop's native CustomerForm. */
class B2bbrandaccessregistrationModuleFrontController extends ModuleFrontController
{
    public $ssl=true;
    public $auth=false;
    private ?string $html=null;

    public function setMedia(): void {}
    public function initHeader(): void {}
    public function initFooter(): void {}

    public function initContent(): void
    {
        try {
            PrivateResponse::phase('registration-form');
            $action=$this->context->link->getModuleLink('b2bbrandaccess','registration',[],true);
            $login=$this->context->link->getModuleLink('b2bbrandaccess','login',[],true);
            $themeCss=$this->context->link->getMediaLink(_THEME_DIR_.'assets/css/theme.css');
            $form=$this->makeCustomerForm()->setGuestAllowed(false)->setAction($action)
                ->fillWith(($_SERVER['REQUEST_METHOD']??'GET')==='POST'?$_POST:[]);
            if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                PrivateResponse::phase('registration-submit');
                if (!Tools::isSubmit('submitCreate')) {
                    DeniedResponse::emit(GateResult::reject(400),false);
                }
                $before=Hook::exec('actionSubmitAccountBefore',[],null,true);
                $allowed=array_reduce(is_array($before)?$before:[],static fn(bool $carry,mixed $result):bool=>$carry && (bool)$result,true);
                if ($allowed && $form->submit() && !$this->ajax) {
                    if (!$this->module->registrationProfileSaved()) {
                        throw new RuntimeException('Business profile was not saved');
                    }
                    $this->module->finishRegistration();
                    $this->html=(new PrivateRegistrationRenderer())->success($themeCss,$login);
                    return;
                }
            }
            $this->html=(new PrivateRegistrationRenderer())->form($form->getTemplateVariables(),$action,$login,$themeCss);
        } catch (Throwable $error) {
            if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                try { $this->module->finishRegistration(); } catch (Throwable $cleanupError) {}
            }
            PrivateResponse::fail($error,'registration-content');
        }
    }

    public function display(): void
    {
        try {
            if ($this->html===null) { throw new RuntimeException('Registration view missing'); }
            $this->context->cookie->write();
            PrivateResponse::send($this->html,200,false,true,true);
        } catch (Throwable $error) { PrivateResponse::fail($error,'registration-display'); }
    }
}
