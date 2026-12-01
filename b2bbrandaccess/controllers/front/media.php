<?php
/** Future private image endpoint. Unreachable while the staging FO lockdown is active. */
if (!defined('_PS_VERSION_')) { exit; }
require_once dirname(__DIR__,2).'/vendor/autoload.php';

use Trep\B2BBrandAccess\DeniedResponse;
use Trep\B2BBrandAccess\GateResult;
use Trep\B2BBrandAccess\Infrastructure\RuntimeFactory;
use Trep\B2BBrandAccess\ProductAccessChecker;
use Trep\B2BBrandAccess\Security\MediaAuthorization;
use Trep\B2BBrandAccess\Security\MediaFileLocator;
use Trep\B2BBrandAccess\Security\MediaRequestGuard;
use Trep\B2BBrandAccess\Security\MediaUrlParser;
use Trep\B2BBrandAccess\Security\PrivateMediaResponse;

class B2bbrandaccessMediaModuleFrontController extends ModuleFrontController
{
    public $ssl=true;

    public function initContent(): void
    {
        $method=strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        try {
            $uri=Tools::getValue('uri',null);
            if (!is_string($uri) || $uri==='' || strlen($uri)>512) {
                DeniedResponse::emit(GateResult::reject(404),false,$method==='HEAD');
            }
            $shop=(int)($this->context->shop->id ?? 0);
            $customer=$this->context->customer !== null && $this->context->customer->isLogged()
                ? (int)$this->context->customer->id : null;
            $runtime=new RuntimeFactory();
            $access=$runtime->resolver($shop)->resolve($shop,$customer);
            $db=$runtime->connection();
            $files=new MediaFileLocator($db,_DB_PREFIX_,_PS_PRODUCT_IMG_DIR_,_PS_MANU_IMG_DIR_);
            $guard=new MediaRequestGuard(
                new MediaAuthorization($db,_DB_PREFIX_,new ProductAccessChecker($db,_DB_PREFIX_)),
                $files,new MediaUrlParser()
            );
            $file=$guard->resolveUri($access,$uri);
        } catch (Throwable $error) {
            error_log('b2bbrandaccess: media authorization failed');
            DeniedResponse::emit(GateResult::reject(503),false,$method==='HEAD');
        }
        PrivateMediaResponse::emit($file,$method);
    }
}
