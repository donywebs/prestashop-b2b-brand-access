<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Repository;

/** Read-only inventory, not a security certification of the listed modules. */
final class ModuleSurfaceInventory
{
    private const WATCHED = [
        'ps_facetedsearch','ps_searchbar','ps_newproducts','ps_bestsellers',
        'ps_featuredproducts','ps_categoryproducts','ps_mainmenu','ps_brandlist',
        'ps_supplierlist','ps_specials','ps_crossselling','ps_imageslider',
        'ps_categorytree','ps_viewedproduct','ps_shoppingcart','productcomments',
        'gsitemap','ps_eventbus','ps_apiresources','ps_facebook',
        'psxmarketingwithgoogle',
    ];

    public function __construct(private readonly \PDO $db,private readonly string $prefix)
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/',$prefix)) {
            throw new \InvalidArgumentException('Invalid table prefix');
        }
    }

    /** @return list<array{name:string,version:string,hooks:list<string>,watched:bool}> */
    public function activeForShop(int $shopId): array
    {
        if ($shopId<1) { throw new \InvalidArgumentException('Invalid shop'); }
        $p=$this->prefix;
        $sql="SELECT m.name,m.version,h.name AS hook_name FROM `{$p}module` m
            INNER JOIN `{$p}module_shop` ms ON ms.id_module=m.id_module AND ms.id_shop=?
            LEFT JOIN `{$p}hook_module` hm ON hm.id_module=m.id_module AND hm.id_shop=ms.id_shop
            LEFT JOIN `{$p}hook` h ON h.id_hook=hm.id_hook
            WHERE m.active=1 ORDER BY m.name,h.name";
        $stmt=$this->db->prepare($sql);
        $stmt->execute([$shopId]);
        $modules=[];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $name=(string)$row['name'];
            if (!isset($modules[$name])) {
                $modules[$name]=[
                    'name'=>$name,'version'=>(string)$row['version'],
                    'hooks'=>[],'watched'=>in_array($name,self::WATCHED,true),
                ];
            }
            if ($row['hook_name']!==null) { $modules[$name]['hooks'][]=(string)$row['hook_name']; }
        }
        return array_values($modules);
    }
}
