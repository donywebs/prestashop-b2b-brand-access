<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Repository;

final class AdminPolicyRepository
{
    public function __construct(private readonly \PDO $db, private readonly string $prefix)
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $prefix)) { throw new \InvalidArgumentException('Invalid prefix'); }
    }

    public function groups(int $shop, int $language, array $excluded, string $search = '', int $page = 1, string $status = ''): array
    {
        if ($shop < 1 || $language < 1 || $page < 1 || $page > 100000 || strlen($search) > 160 || !in_array($status,['','1','0'],true)) {
            throw new \InvalidArgumentException('Invalid list filter');
        }
        $p = $this->prefix;
        $where = 'gs.id_shop = ? AND gl.id_lang = ?'; $params = [$shop,$language];
        foreach ($excluded as $id) {
            if (!is_int($id) || $id < 1) { throw new \InvalidArgumentException('Invalid excluded group'); }
            $where .= ' AND g.id_group <> ?'; $params[] = $id;
        }
        if ($search !== '') {
            $where .= " AND gl.name LIKE ? ESCAPE '!'";
            $params[] = '%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        }
        if ($status !== '') { $where .= ' AND COALESCE(gp.enabled,0) = ?'; $params[] = (int)$status; }
        $from = " FROM `{$p}group` g INNER JOIN `{$p}group_shop` gs ON gs.id_group=g.id_group
            INNER JOIN `{$p}group_lang` gl ON gl.id_group=g.id_group
            LEFT JOIN `{$p}b2b_group_policy` gp ON gp.id_group=g.id_group AND gp.id_shop=gs.id_shop
            WHERE $where";
        $stmt = $this->db->prepare('SELECT COUNT(*)'.$from); $this->execute($stmt,$params);
        $total = (int)$stmt->fetchColumn();
        $stmt = $this->db->prepare("SELECT g.id_group,gl.name,COALESCE(gp.enabled,0) AS enabled,
            (SELECT COUNT(*) FROM `{$p}b2b_group_manufacturer` gm
             INNER JOIN `{$p}manufacturer` m ON m.id_manufacturer=gm.id_manufacturer AND m.active=1
             INNER JOIN `{$p}manufacturer_shop` ms ON ms.id_manufacturer=m.id_manufacturer AND ms.id_shop=gm.id_shop
             WHERE gm.id_shop=gs.id_shop AND gm.id_group=g.id_group) AS brand_count"
            .$from.' ORDER BY gl.name,g.id_group LIMIT 50 OFFSET '.(($page-1)*50));
        $this->execute($stmt,$params);
        return ['rows'=>$stmt->fetchAll(\PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/50))];
    }

    public function state(int $shop, int $group, int $language): array
    {
        $p=$this->prefix;
        // Revision first: a concurrent change after this read causes a save conflict.
        $stmt=$this->db->prepare("SELECT revision FROM `{$p}b2b_policy_revision` WHERE id_shop=?"); $stmt->execute([$shop]);
        $revision=$stmt->fetchColumn();
        if ($revision===false) { throw new \RuntimeException('Shop policy not initialized'); }
        $stmt=$this->db->prepare("SELECT gl.name,COALESCE(gp.enabled,0) AS enabled FROM `{$p}group` g
            INNER JOIN `{$p}group_shop` gs ON gs.id_group=g.id_group
            INNER JOIN `{$p}group_lang` gl ON gl.id_group=g.id_group AND gl.id_lang=?
            LEFT JOIN `{$p}b2b_group_policy` gp ON gp.id_group=g.id_group AND gp.id_shop=gs.id_shop
            WHERE gs.id_shop=? AND g.id_group=?");
        $stmt->execute([$language,$shop,$group]); $row=$stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row===false) { throw new \OutOfBoundsException('Group not found'); }
        $stmt=$this->db->prepare("SELECT gm.id_manufacturer FROM `{$p}b2b_group_manufacturer` gm
            INNER JOIN `{$p}manufacturer` m ON m.id_manufacturer=gm.id_manufacturer AND m.active=1
            INNER JOIN `{$p}manufacturer_shop` ms ON ms.id_manufacturer=m.id_manufacturer AND ms.id_shop=gm.id_shop
            WHERE gm.id_shop=? AND gm.id_group=? ORDER BY gm.id_manufacturer");
        $stmt->execute([$shop,$group]);
        return ['name'=>$row['name'],'enabled'=>(bool)$row['enabled'],'brand_ids'=>array_map('intval',$stmt->fetchAll(\PDO::FETCH_COLUMN)), 'revision'=>(string)$revision];
    }

    public function brands(int $shop): array
    {
        $p=$this->prefix;
        $stmt=$this->db->prepare("SELECT m.id_manufacturer,m.name FROM `{$p}manufacturer` m
            INNER JOIN `{$p}manufacturer_shop` ms ON ms.id_manufacturer=m.id_manufacturer
            WHERE ms.id_shop=? AND m.active=1 ORDER BY m.name,m.id_manufacturer LIMIT 501");
        $stmt->execute([$shop]); $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)>500) { throw new \LengthException('This editor supports at most 500 active brands'); }
        return $rows;
    }

    public function audit(int $shop): array
    {
        $p=$this->prefix;
        $stmt=$this->db->prepare("SELECT id,id_employee,action,payload,created_at FROM `{$p}b2b_audit_log` WHERE id_shop=? ORDER BY id DESC LIMIT 50");
        $stmt->execute([$shop]); return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    private function execute(\PDOStatement $statement, array $parameters): void
    {
        foreach ($parameters as $index=>$value) {
            $statement->bindValue($index+1,$value,is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $statement->execute();
    }

}
