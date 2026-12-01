<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Security;

use Trep\B2BBrandAccess\AccessDecision;
use Trep\B2BBrandAccess\ManufacturerAccessChecker;
use Trep\B2BBrandAccess\ProductAccessChecker;

/** ACL for media IDs. File delivery and direct-static denial are separate gates. */
final class MediaAuthorization
{
    public function __construct(
        private readonly \PDO $db,
        private readonly string $prefix,
        private readonly ProductAccessChecker $products,
    ) {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/',$prefix)) {
            throw new \InvalidArgumentException('Invalid table prefix');
        }
    }

    public function productImage(AccessDecision $access,int $imageId): bool
    {
        if ($imageId<1 || !$access->admitted || $access->shopId<1) { return false; }
        $p=$this->prefix;
        $stmt=$this->db->prepare("SELECT i.id_product FROM `{$p}image` i
            INNER JOIN `{$p}image_shop` ishop ON ishop.id_image=i.id_image
                AND ishop.id_shop=?
            WHERE i.id_image=? LIMIT 1");
        $stmt->execute([$access->shopId,$imageId]);
        $id=$stmt->fetchColumn();
        if ($id===false || (int)$id<1) { return false; }
        $productId=(int)$id;
        return $this->products->checkMany($access,[$productId])[$productId];
    }

    public function manufacturerImage(AccessDecision $access,int $manufacturerId): bool
    {
        return (new ManufacturerAccessChecker($this->db,$this->prefix))->allows($access,$manufacturerId);
    }
}
