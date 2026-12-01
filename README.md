# B2B Brand Access for PrestaShop

A candidate distribution of a custom module for private B2B catalogs and manufacturer access by customer group.

## Features
- Group-based manufacturer policies and private catalog access.
- Catalog, search, navigation and product access integration.
- Registration, cart and checkout integration.
- Policy audit and revision tables.

## Requirements
PrestaShop 9.1.x (declared by the module), PHP 8.3 or compatible 8.x, PDO, and Hummingbird 2.0 integration. Runtime compatibility has not been independently tested.

## Installation (staging only)
Back up the shop and database. Copy the `b2bbrandaccess` directory into `modules/`, install via Module Manager, configure group and manufacturer policies, and test with authorized and unauthorized accounts before production use. Review uninstall behavior before removing the module.

## Status
Module version 0.4.2. The supplied archive has inconsistent version metadata (config.xml 0.4.0, composer.json 0.7.2). Composer references test files not included in the archive. PHP syntax checks passed for all 107 PHP files in the original archive; no runtime or penetration testing has been performed.

## Distribution rights
This is a private review candidate, not an authorized open-source release. Original author metadata and namespaces are retained. Obtain permission from the rights holder and select a compatible license before public distribution.
