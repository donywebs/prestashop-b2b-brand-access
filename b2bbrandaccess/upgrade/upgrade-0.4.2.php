<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_0_4_2($module): bool
{
    $db = Db::getInstance();
    $table = _DB_PREFIX_ . 'b2b_registration_profile';

    /*
     * 1. Crea la tabella se non esiste.
     */
    $sql = 'CREATE TABLE IF NOT EXISTS `' . bqSQL($table) . '` (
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

    if (!$db->execute($sql)) {
        return false;
    }

    /*
     * 2. Compatibilità con eventuali vecchie strutture sperimentali.
     *    Aggiunge esclusivamente le colonne mancanti.
     *    Nessun DROP e nessuna perdita di dati esistenti.
     */
    $requiredColumns = [
        'company' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'vat_number' => "VARCHAR(32) NOT NULL DEFAULT ''",
        'phone' => "VARCHAR(32) NOT NULL DEFAULT ''",
        'city' => "VARCHAR(128) NOT NULL DEFAULT ''",
        'province' => "VARCHAR(64) NOT NULL DEFAULT ''",
        'postcode' => "VARCHAR(16) NOT NULL DEFAULT ''",
        'date_add' => "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP",
        'date_upd' => "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP",
    ];

    foreach ($requiredColumns as $column => $definition) {
        $exists = $db->getValue(
            "SELECT COUNT(*)
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = '" . pSQL($table) . "'
               AND COLUMN_NAME = '" . pSQL($column) . "'"
        );

        if (!(int) $exists) {
            if (!$db->execute(
                'ALTER TABLE `' . bqSQL($table) . '`
                 ADD `' . bqSQL($column) . '` ' . $definition
            )) {
                return false;
            }
        }
    }

    /*
     * 3. Registra/reimposta tutti gli hook richiesti
     *    dalla versione corrente del modulo.
     */
    return $module->registerB2BHooks();
}
