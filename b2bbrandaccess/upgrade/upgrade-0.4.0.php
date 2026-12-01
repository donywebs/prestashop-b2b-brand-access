<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_0_4_0($module)
{
    $sql = 'CREATE TABLE IF NOT EXISTS `'
        . _DB_PREFIX_
        . 'b2b_address_fiscal` (
            `id_address` INT UNSIGNED NOT NULL,
            `sdi_code` VARCHAR(32) NOT NULL DEFAULT \'\',
            `pec` VARCHAR(255) NOT NULL DEFAULT \'\',
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_address`)
        )
        ENGINE=' . _MYSQL_ENGINE_ . '
        DEFAULT CHARSET=utf8mb4
        COLLATE=utf8mb4_unicode_ci';

    return Db::getInstance()->execute($sql)
        && $module->registerB2BHooks();
}
