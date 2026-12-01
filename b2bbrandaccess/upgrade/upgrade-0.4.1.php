<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_0_4_1($module): bool
{
    $sql = 'CREATE TABLE IF NOT EXISTS `'
        . _DB_PREFIX_
        . 'b2b_registration_profile` (
            `id_customer` INT UNSIGNED NOT NULL,
            `company` VARCHAR(255) NOT NULL DEFAULT \'\',
            `vat_number` VARCHAR(32) NOT NULL DEFAULT \'\',
            `phone` VARCHAR(32) NOT NULL DEFAULT \'\',
            `city` VARCHAR(128) NOT NULL DEFAULT \'\',
            `province` VARCHAR(64) NOT NULL DEFAULT \'\',
            `postcode` VARCHAR(16) NOT NULL DEFAULT \'\',
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_customer`)
        )
        ENGINE=' . _MYSQL_ENGINE_ . '
        DEFAULT CHARSET=utf8mb4
        COLLATE=utf8mb4_unicode_ci';

    if (!Db::getInstance()->execute($sql)) {
        return false;
    }

    return $module->registerB2BHooks();
}
