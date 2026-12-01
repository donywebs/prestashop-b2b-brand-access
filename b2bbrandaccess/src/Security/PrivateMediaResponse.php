<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;

use Trep\B2BBrandAccess\DeniedResponse;
use Trep\B2BBrandAccess\GateResult;

/** Last HTTP boundary after MediaRequestGuard. Never accepts a browser path. */
final class PrivateMediaResponse
{
    /** @param array{path:string,mime:string}|null $file */
    public static function emit(?array $file,string $method): never
    {
        if (!in_array($method,['GET','HEAD'],true)) {
            DeniedResponse::emit(GateResult::reject(405),false,false);
        }
        if ($file===null) {
            DeniedResponse::emit(GateResult::reject(404),false,$method==='HEAD');
        }
        $handle=@fopen($file['path'],'rb');
        if ($handle===false) {
            DeniedResponse::emit(GateResult::reject(404),false,$method==='HEAD');
        }
        $stat=fstat($handle);
        if ($stat===false || !is_int($stat['size']) || $stat['size']<0
            || !in_array($file['mime'],['image/jpeg','image/png','image/webp','image/avif'],true)) {
            fclose($handle);
            DeniedResponse::emit(GateResult::reject(404),false,$method==='HEAD');
        }
        while (ob_get_level()>0) { if (!@ob_end_clean()) { break; } }
        if (headers_sent()) { fclose($handle);exit; }
        header_remove('Location');header_remove('ETag');header_remove('Last-Modified');
        http_response_code(200);
        header('Content-Type: '.$file['mime'],true);
        header('Content-Length: '.$stat['size'],true);
        header('Cache-Control: private, no-store, max-age=0',true);
        header('Pragma: no-cache',true);
        header('X-Robots-Tag: noindex, nofollow, noarchive',true);
        header('X-Content-Type-Options: nosniff',true);
        header('Referrer-Policy: no-referrer',true);
        if ($method==='GET') { fpassthru($handle); }
        fclose($handle);
        exit;
    }
}
