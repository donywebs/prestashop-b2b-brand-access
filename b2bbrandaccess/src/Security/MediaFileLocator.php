<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;

/** Resolve only known PrestaShop image variants beneath trusted image roots. */
final class MediaFileLocator
{
    private const MIME=[
        'jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png',
        'webp'=>'image/webp','avif'=>'image/avif',
    ];

    public function __construct(
        private readonly \PDO $db,
        private readonly string $prefix,
        private readonly string $productsRoot,
        private readonly string $manufacturersRoot,
    ) {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/',$prefix)) {
            throw new \InvalidArgumentException('Invalid table prefix');
        }
    }

    /** @return array{path:string,mime:string}|null */
    public function locate(string $kind,int $id,?string $type,string $extension): ?array
    {
        if (!in_array($kind,['product','manufacturer'],true) || $id<1
            || !isset(self::MIME[$extension])
            || ($type!==null && (!preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/',$type)
                || !$this->imageTypeAllowed($kind,$type)))) {
            return null;
        }
        $root=$kind==='product' ? $this->productsRoot : $this->manufacturersRoot;
        $base=realpath($root);
        if ($base===false || !is_dir($base)) { return null; }
        $relative=$kind==='product'
            ? implode('/',str_split((string)$id)).'/'.$id
            : (string)$id;
        $relative.=($type===null ? '' : '-'.$type).'.'.$extension;
        $candidate=$base.DIRECTORY_SEPARATOR.$relative;
        // Symlinks can substitute another brand's image even inside the root.
        $cursor=$base;
        foreach (explode('/',$relative) as $part) {
            $cursor.=DIRECTORY_SEPARATOR.$part;
            if (is_link($cursor)) { return null; }
        }
        $path=realpath($candidate);
        if ($path===false || !is_file($path) || !is_readable($path)
            || !str_starts_with($path,$base.DIRECTORY_SEPARATOR)) {
            return null;
        }
        return ['path'=>$path,'mime'=>self::MIME[$extension]];
    }

    private function imageTypeAllowed(string $kind,string $type): bool
    {
        $column=$kind==='product' ? 'products' : 'manufacturers';
        $p=$this->prefix;
        $stmt=$this->db->prepare("SELECT 1 FROM `{$p}image_type` WHERE name=? AND `{$column}`=1 LIMIT 1");
        $stmt->execute([$type]);
        return $stmt->fetchColumn()!==false;
    }
}
