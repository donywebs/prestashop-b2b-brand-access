<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Repository;

/** B2B registration data kept separately from PrestaShop core tables. */
final class RegistrationProfileRepository
{
    public function __construct(private readonly \PDO $db, private readonly string $prefix)
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $prefix)) {
            throw new \InvalidArgumentException('Invalid table prefix');
        }
    }

    public function save(int $shopId, int $customerId, int $countryId, string $vatNumber, string $phone): void
    {
        if (min($shopId, $customerId, $countryId) < 1 || $vatNumber === '' || $phone === '') {
            throw new \InvalidArgumentException('Invalid B2B registration profile');
        }
        $table = '`'.$this->prefix.'b2b_registration_profile`';
        $stmt = $this->db->prepare("INSERT INTO {$table} (id_customer,id_shop,id_country,vat_number,phone,date_add,date_upd)
            VALUES (?,?,?,?,?,NOW(),NOW())
            ON DUPLICATE KEY UPDATE id_shop=VALUES(id_shop),id_country=VALUES(id_country),
            vat_number=VALUES(vat_number),phone=VALUES(phone),date_upd=NOW()");
        if (!$stmt || !$stmt->execute([$customerId, $shopId, $countryId, $vatNumber, $phone])) {
            throw new \RuntimeException('B2B registration profile could not be saved');
        }
    }

    public function find(int $shopId, int $customerId): ?array
    {
        if (min($shopId, $customerId) < 1) {
            throw new \InvalidArgumentException('Invalid customer identity');
        }
        $p = $this->prefix;
        $stmt = $this->db->prepare("SELECT rp.id_country,rp.vat_number,rp.phone,cl.name AS country_name
            FROM `{$p}b2b_registration_profile` rp
            LEFT JOIN `{$p}country_lang` cl ON cl.id_country=rp.id_country AND cl.id_lang=?
            WHERE rp.id_shop=? AND rp.id_customer=? LIMIT 1");
        if (!$stmt || !$stmt->execute([(int) \Context::getContext()->language->id, $shopId, $customerId])) {
            throw new \RuntimeException('B2B registration profile could not be read');
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}
