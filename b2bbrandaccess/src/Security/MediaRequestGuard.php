<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;

use Trep\B2BBrandAccess\AccessDecision;

/** Authorization must precede every file lookup and file read. */
final class MediaRequestGuard
{
    public function __construct(
        private readonly MediaAuthorization $authorization,
        private readonly MediaFileLocator $files,
        private readonly MediaUrlParser $urls,
    ) {}

    /** @return array{path:string,mime:string}|null */
    public function resolveUri(AccessDecision $access,string $uri): ?array
    {
        $request=$this->urls->parse($uri);
        return $request===null ? null : $this->resolve(
            $access,$request['kind'],$request['id'],$request['type'],$request['extension']
        );
    }

    /** @return array{path:string,mime:string}|null */
    public function resolve(
        AccessDecision $access,string $kind,int $id,?string $type,string $extension,
    ): ?array {
        $allowed=match ($kind) {
            'product' => $this->authorization->productImage($access,$id),
            'manufacturer' => $this->authorization->manufacturerImage($access,$id),
            default => false,
        };
        return $allowed ? $this->files->locate($kind,$id,$type,$extension) : null;
    }
}
