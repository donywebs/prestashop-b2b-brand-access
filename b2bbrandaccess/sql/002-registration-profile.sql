-- Upgrade template. PREFIX_ is replaced only by SchemaInstaller.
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
