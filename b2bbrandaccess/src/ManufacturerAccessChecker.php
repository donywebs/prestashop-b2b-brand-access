<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess;

/** Checks group grant, active manufacturer and current shop on the server. */
final class ManufacturerAccessChecker
{
    public function __construct(private readonly \PDO $db, private readonly string $prefix)
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/',$prefix)) {
            throw new \InvalidArgumentException('Invalid table prefix');
        }
    }

    public function allows(AccessDecision $access,int $manufacturerId): bool
    {
        return $manufacturerId>0 && $this->checkMany($access,[$manufacturerId])[$manufacturerId];
    }

    /** @return array<int,bool> Results are denied until verified in the current shop. */
    public function checkMany(AccessDecision $access,array $manufacturerIds): array
    {
        if (count($manufacturerIds)>500) { throw new \LengthException('Batch too large'); }
        $result=[];
        foreach ($manufacturerIds as $id) {
            if (!is_int($id) || $id<1) { throw new \InvalidArgumentException('Invalid manufacturer ID'); }
            $result[$id]=false;
        }
        if ($result===[] || $access->shopId<1 || !$access->admitted) { return $result; }
        $granted=array_values(array_filter(array_keys($result),$access->permitsManufacturer(...)));
        if ($granted===[]) { return $result; }
        $params=['shop'=>$access->shopId];
        $slots=[];
        foreach ($granted as $i=>$id) { $slots[]=':m'.$i; $params['m'.$i]=$id; }
        $p=$this->prefix;
        $stmt=$this->db->prepare("SELECT m.id_manufacturer FROM `{$p}manufacturer` m
            INNER JOIN `{$p}manufacturer_shop` ms ON ms.id_manufacturer=m.id_manufacturer
                AND ms.id_shop=:shop
            WHERE m.id_manufacturer IN (".implode(',',$slots).") AND m.active=1");
        if ($stmt===false || !$stmt->execute($params)) {
            throw new \RuntimeException('Manufacturer ACL query failed');
        }
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $id) { $result[(int)$id]=true; }
        return $result;
    }
}
