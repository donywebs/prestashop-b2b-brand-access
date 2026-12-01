<?php
if(!defined('_PS_VERSION_')){exit;}
class B2bbrandaccesslogoutModuleFrontController extends ModuleFrontController
{
    public $ssl=true;
    public $auth=false;
    public function setMedia(): void {}
    public function initHeader(): void {}
    public function initFooter(): void {}
    public function initContent(): void {$this->module->logoutPrivateCustomer();}
}
