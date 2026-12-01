-- Installer template. PREFIX_ is replaced only by SchemaInstaller.
-- No default grants. DDL is not transactionally reversible in MySQL/MariaDB.
CREATE TABLE IF NOT EXISTS `PREFIX_b2b_group_policy` (
 id_shop INT UNSIGNED NOT NULL,
 id_group INT UNSIGNED NOT NULL,
 enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY (id_shop, id_group)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `PREFIX_b2b_group_manufacturer` (
 id_shop INT UNSIGNED NOT NULL,
 id_group INT UNSIGNED NOT NULL,
 id_manufacturer INT UNSIGNED NOT NULL,
 PRIMARY KEY (id_shop, id_group, id_manufacturer),
 KEY manufacturer_groups (id_shop, id_manufacturer, id_group)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `PREFIX_b2b_policy_revision` (
 id_shop INT UNSIGNED NOT NULL,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY (id_shop)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `PREFIX_b2b_audit_log` (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 id_shop INT UNSIGNED NOT NULL,
 id_employee INT UNSIGNED NOT NULL,
 action VARCHAR(64) NOT NULL,
 payload TEXT NOT NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY (id),
 KEY shop_date (id_shop, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `PREFIX_b2b_public_cms` (
 id_shop INT UNSIGNED NOT NULL,
 id_cms INT UNSIGNED NOT NULL,
 PRIMARY KEY (id_shop, id_cms)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `PREFIX_b2b_registration_profile` (
 id_customer INT UNSIGNED NOT NULL,
 id_shop INT UNSIGNED NOT NULL,
 id_country INT UNSIGNED NOT NULL,
 vat_number VARCHAR(32) NOT NULL,
 phone VARCHAR(32) NOT NULL,
 date_add DATETIME NOT NULL,
 date_upd DATETIME NOT NULL,
 PRIMARY KEY (id_customer),
 KEY shop_country (id_shop, id_country)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- SchemaInstaller seeds revision=0 without overwriting an existing revision.
-- Do not seed grants and do not run this template manually against a live shop.
