<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\DataColumn;
use PrestaShop\PrestaShop\Core\Grid\Filter\Filter;
use PrestaShopBundle\Form\Admin\Type\YesAndNoChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

class B2bBrandAccess extends Module
{
    private static ?array $pendingAddressFiscalData = null;
    private static ?array $pendingRegistrationProfile = null;
    private static ?array $pendingBackOfficeCustomerData = null;
    public function __construct()
    {
        $this->name = 'b2bbrandaccess';
        $this->tab = 'administration';
        $this->version = '0.4.2';
        $this->author = 'donywebs';
        $this->need_instance = 0;
        $this->bootstrap = true;

        $this->ps_versions_compliancy = [
            'min' => '9.1.0',
            'max' => '9.1.99',
        ];

        parent::__construct();

        $this->displayName = $this->trans(
            'B2B Brand Access',
            [],
            'Modules.B2bbrandaccess.Admin'
        );

        $this->description = $this->trans(
            'Gestisce l’accesso al portale B2B e i brand autorizzati dei clienti.',
            [],
            'Modules.B2bbrandaccess.Admin'
        );
    }

    public function install()
    {
        return parent::install()
            && $this->installDatabase()
            && $this->registerB2BHooks();
    }

    public function uninstall()
    {
        return $this->uninstallDatabase()
            && parent::uninstall();
    }

    /**
     * REGISTRAZIONE HOOK
     */
    public function registerB2BHooks(): bool
    {
        foreach ([
            'actionCustomerFormBuilderModifier',
            'actionBeforeUpdateCustomerFormHandler',
            'actionAfterUpdateCustomerFormHandler',
            'actionBeforeCreateCustomerFormHandler',
            'actionAfterCreateCustomerFormHandler',
            'actionCustomerGridDefinitionModifier',
            'actionCustomerGridQueryBuilderModifier',
            'actionFrontControllerInitAfter',
            'overrideLayoutTemplate',
            'displayHeader',
            'displayHome',
            'actionMainMenuModifier',
            'actionFacetedSearchFilters',
            'actionCartUpdateQuantityBefore',
            'productSearchProvider',
            'filterManufacturerContent',
            'additionalCustomerAddressFields',
            'actionSubmitCustomerAddressForm',
            'actionObjectAddressAddAfter',
            'actionObjectAddressUpdateAfter',
            'additionalCustomerFormFields',
            'validateCustomerFormFields',
            'actionCustomerAccountAdd',
        ] as $hook) {
            if (
                !$this->isRegisteredInHook($hook)
                && !$this->registerHook($hook)
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * FRONT OFFICE - CAMPI REGISTRAZIONE B2B
     */
    public function hookAdditionalCustomerFormFields(array $params): array
    {
        $controller = (string) ($this->context->controller->php_self ?? '');

        if ($controller !== 'registration') {
            return [];
        }

        /*
         * Registrazione esclusivamente B2B:
         * rimuoviamo i campi consumer non necessari.
         * $params['fields'] arriva per riferimento da CustomerFormatter.
         */
        if (isset($params['fields']) && is_array($params['fields'])) {
            unset(
                $params['fields']['id_gender'],
                $params['fields']['birthday'],
                $params['fields']['optin'],
                $params['fields']['ps_dataprivacy_customer_privacy']
            );
        }

        $definitions = [
            'company' => [
                'label' => 'Ragione sociale',
                'type' => 'text',
            ],
            'vat_number' => [
                'label' => 'Partita IVA',
                'type' => 'text',
            ],
            'phone' => [
                'label' => 'Telefono',
                'type' => 'tel',
            ],
            'city' => [
                'label' => 'Città',
                'type' => 'text',
            ],
            'province' => [
                'label' => 'Provincia',
                'type' => 'text',
            ],
            'postcode' => [
                'label' => 'CAP',
                'type' => 'text',
            ],
        ];

        $fields = [];

        foreach ($definitions as $name => $definition) {
            $fields[] = (new FormField())
                ->setName($name)
                ->setType($definition['type'])
                ->setLabel($definition['label'])
                ->setRequired(true);
        }

        return $fields;
    }

    public function hookValidateCustomerFormFields(array $params): array
    {
        $controller = (string) ($this->context->controller->php_self ?? '');

        if ($controller !== 'registration' || empty($params['fields'])) {
            return [];
        }

        $fields = $params['fields'];
        $data = [];

        foreach ($fields as $field) {
            if (!($field instanceof FormField)) {
                continue;
            }

            $name = (string) $field->getName();
            $value = trim((string) $field->getValue());

            if ($name === 'vat_number') {
                $value = strtoupper($value);
            }

            $field->setValue($value);

            if ($value === '') {
                $field->addError('Questo campo è obbligatorio.');
            }

            $data[$name] = $value;
        }

        if (
            isset($data['company'])
            && $data['company'] !== ''
            && Tools::strlen($data['company']) > 255
        ) {
            $this->addRegistrationFieldError(
                $fields,
                'company',
                'La ragione sociale è troppo lunga.'
            );
        }

        if (
            isset($data['vat_number'])
            && $data['vat_number'] !== ''
            && (
                Tools::strlen($data['vat_number']) > 32
                || !preg_match('/^[A-Z0-9 .\-\/]+$/', $data['vat_number'])
            )
        ) {
            $this->addRegistrationFieldError(
                $fields,
                'vat_number',
                'Inserisci una Partita IVA valida.'
            );
        }

        if (
            isset($data['phone'])
            && $data['phone'] !== ''
            && (
                Tools::strlen($data['phone']) > 32
                || !preg_match('/^[0-9+(). \-]+$/', $data['phone'])
            )
        ) {
            $this->addRegistrationFieldError(
                $fields,
                'phone',
                'Inserisci un numero di telefono valido.'
            );
        }

        if (
            isset($data['city'])
            && $data['city'] !== ''
            && Tools::strlen($data['city']) > 128
        ) {
            $this->addRegistrationFieldError(
                $fields,
                'city',
                'La città è troppo lunga.'
            );
        }

        if (
            isset($data['province'])
            && $data['province'] !== ''
            && Tools::strlen($data['province']) > 64
        ) {
            $this->addRegistrationFieldError(
                $fields,
                'province',
                'La provincia è troppo lunga.'
            );
        }

        if (
            isset($data['postcode'])
            && $data['postcode'] !== ''
            && (
                Tools::strlen($data['postcode']) > 16
                || !preg_match('/^[A-Z0-9 \-]+$/i', $data['postcode'])
            )
        ) {
            $this->addRegistrationFieldError(
                $fields,
                'postcode',
                'Inserisci un CAP valido.'
            );
        }

        $hasErrors = false;

        foreach ($fields as $field) {
            if (
                $field instanceof FormField
                && count($field->getErrors()) > 0
            ) {
                $hasErrors = true;
                break;
            }
        }

        self::$pendingRegistrationProfile = $hasErrors
            ? null
            : [
                'company' => (string) ($data['company'] ?? ''),
                'vat_number' => (string) ($data['vat_number'] ?? ''),
                'phone' => (string) ($data['phone'] ?? ''),
                'city' => (string) ($data['city'] ?? ''),
                'province' => (string) ($data['province'] ?? ''),
                'postcode' => (string) ($data['postcode'] ?? ''),
            ];

        return $fields;
    }

    private function addRegistrationFieldError(
        array $fields,
        string $fieldName,
        string $message
    ): void {
        foreach ($fields as $field) {
            if (
                $field instanceof FormField
                && $field->getName() === $fieldName
            ) {
                $field->addError($message);

                return;
            }
        }
    }

    /**
     * Salva il profilo aziendale dopo la creazione effettiva del cliente.
     * Il nuovo cliente B2B nasce sempre disabilitato e senza brand.
     */
    public function hookActionCustomerAccountAdd(array $params): void
    {
        $customer = $params['newCustomer'] ?? null;

        if (
            !($customer instanceof Customer)
            || !Validate::isLoadedObject($customer)
        ) {
            return;
        }

        $customerId = (int) $customer->id;

        if ($customerId <= 0) {
            return;
        }

        $db = Db::getInstance();

        /*
         * Fail closed:
         * una nuova registrazione non deve avere accesso al catalogo
         * fino all'abilitazione manuale dal Back Office.
         */
        if (!$db->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'b2b_customer`
                (`id_customer`, `enabled`, `date_upd`)
             VALUES (
                ' . $customerId . ',
                0,
                NOW()
             )
             ON DUPLICATE KEY UPDATE
                `enabled`=0,
                `date_upd`=VALUES(`date_upd`)'
        )) {
            throw new PrestaShopException(
                'Impossibile inizializzare l’accesso B2B del nuovo cliente.'
            );
        }

        /*
         * Nessun brand deve essere autorizzato automaticamente.
         */
        if (!$db->delete(
            'b2b_customer_manufacturer',
            '`id_customer`=' . $customerId
        )) {
            throw new PrestaShopException(
                'Impossibile inizializzare i brand del nuovo cliente.'
            );
        }

        $data = self::$pendingRegistrationProfile;
        self::$pendingRegistrationProfile = null;

        if ($data === null) {
            return;
        }

        if (!$db->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'b2b_registration_profile`
                (
                    `id_customer`,
                    `company`,
                    `vat_number`,
                    `phone`,
                    `city`,
                    `province`,
                    `postcode`,
                    `date_add`,
                    `date_upd`
                )
             VALUES (
                ' . $customerId . ',
                \'' . pSQL((string) $data['company']) . '\',
                \'' . pSQL((string) $data['vat_number']) . '\',
                \'' . pSQL((string) $data['phone']) . '\',
                \'' . pSQL((string) $data['city']) . '\',
                \'' . pSQL((string) $data['province']) . '\',
                \'' . pSQL((string) $data['postcode']) . '\',
                NOW(),
                NOW()
             )
             ON DUPLICATE KEY UPDATE
                `company`=VALUES(`company`),
                `vat_number`=VALUES(`vat_number`),
                `phone`=VALUES(`phone`),
                `city`=VALUES(`city`),
                `province`=VALUES(`province`),
                `postcode`=VALUES(`postcode`),
                `date_upd`=VALUES(`date_upd`)'
        )) {
            throw new PrestaShopException(
                'Impossibile salvare i dati aziendali del nuovo cliente.'
            );
        }
    }

    /**
     * BACK OFFICE - CAMPI CLIENTE B2B
     */
    public function hookActionCustomerFormBuilderModifier(array $params): void
    {
        if (
            empty($params['form_builder'])
            || !isset($params['data'])
            || !is_array($params['data'])
        ) {
            return;
        }

        $customerId = isset($params['id'])
            ? (int) $params['id']
            : 0;

        $access = $customerId > 0
            ? $this->getCustomerAccess($customerId)
            : [
                'enabled' => false,
                'manufacturers' => [],
            ];

        $params['data']['b2b_access_enabled'] =
            (bool) $access['enabled'];

        $params['data']['b2b_allowed_manufacturers'] =
            array_map(
                'intval',
                $access['manufacturers']
            );

        /*
         * Dati aziendali dichiarati durante la richiesta di accesso B2B.
         * Sono mostrati nel Back Office in sola lettura.
         */
        $registrationProfile = [];

        if ($customerId > 0) {
            $registrationProfile = Db::getInstance()->getRow(
                'SELECT
                    `company`,
                    `vat_number`,
                    `phone`,
                    `city`,
                    `province`,
                    `postcode`
                 FROM `' . _DB_PREFIX_ . 'b2b_registration_profile`
                 WHERE `id_customer` = ' . (int) $customerId
            ) ?: [];
        }

        $profileFields = [
            'b2b_company' => [
                'label' => 'Ragione sociale',
                'value' => $registrationProfile['company'] ?? '',
            ],
            'b2b_vat_number' => [
                'label' => 'Partita IVA',
                'value' => $registrationProfile['vat_number'] ?? '',
            ],
            'b2b_phone' => [
                'label' => 'Telefono',
                'value' => $registrationProfile['phone'] ?? '',
            ],
            'b2b_city' => [
                'label' => 'Città',
                'value' => $registrationProfile['city'] ?? '',
            ],
            'b2b_province' => [
                'label' => 'Provincia',
                'value' => $registrationProfile['province'] ?? '',
            ],
            'b2b_postcode' => [
                'label' => 'CAP',
                'value' => $registrationProfile['postcode'] ?? '',
            ],
        ];

        foreach ($profileFields as $fieldName => $field) {
            $params['data'][$fieldName] = $field['value'];

            $params['form_builder']->add(
                $fieldName,
                TextType::class,
                [
                    'label' => $this->trans(
                        $field['label'],
                        [],
                        'Modules.B2bbrandaccess.Admin'
                    ),
                    'required' => false,
                ]
            );
        }

        $choices = [];

        foreach (
            Manufacturer::getManufacturers(
                false,
                (int) $this->context->language->id
            ) as $manufacturer
        ) {
            $choices[(string) $manufacturer['name']] =
                (int) $manufacturer['id_manufacturer'];
        }

        $params['form_builder']->add(
            'b2b_access_enabled',
            CheckboxType::class,
            [
                'label' => $this->trans(
                    'Accesso catalogo B2B',
                    [],
                    'Modules.B2bbrandaccess.Admin'
                ),
                'required' => false,
                'help' => $this->trans(
                    'Abilita questo cliente all’accesso al catalogo B2B.',
                    [],
                    'Modules.B2bbrandaccess.Admin'
                ),
            ]
        );

        $params['form_builder']->add(
            'b2b_allowed_manufacturers',
            ChoiceType::class,
            [
                'label' => $this->trans(
                    'Brand autorizzati',
                    [],
                    'Modules.B2bbrandaccess.Admin'
                ),
                'required' => false,
                'multiple' => true,
                'expanded' => true,
                'choices' => $choices,
                'help' => $this->trans(
                    'Seleziona i brand che questo cliente può visualizzare.',
                    [],
                    'Modules.B2bbrandaccess.Admin'
                ),
            ]
        );

        $params['form_builder']->setData(
            $params['data']
        );
    }

    /**
     * BACK OFFICE - GRID CLIENTI
     *
     * Aggiunge Ragione sociale e stato B2B e rimuove dalla lista
     * le colonne non necessarie al flusso operativo del portale.
     */
    public function hookActionCustomerGridDefinitionModifier(array $params): void
    {
        if (empty($params['definition'])) {
            return;
        }

        $definition = $params['definition'];
        $columns = $definition->getColumns();
        $filters = $definition->getFilters();

        /*
         * Colonne non necessarie nel portale B2B.
         */
        foreach ([
            'social_title',
            'total_spent',
            'newsletter',
            'optin',
            'connect',
        ] as $columnId) {
            $columns->remove($columnId);
        }

        /*
         * Anche i relativi filtri devono essere rimossi.
         */
        foreach ([
            'social_title',
            'newsletter',
            'optin',
        ] as $filterId) {
            $filters->remove($filterId);
        }

        /*
         * Ragione sociale dichiarata nella richiesta B2B.
         */
        $columns->addAfter(
            'id_customer',
            (new DataColumn('b2b_company'))
                ->setName($this->trans(
                    'Ragione sociale',
                    [],
                    'Modules.B2bbrandaccess.Admin'
                ))
                ->setOptions([
                    'field' => 'b2b_company',
                    'sortable' => false,
                ])
        );

        $filters->add(
            (new Filter('b2b_company', TextType::class))
                ->setTypeOptions([
                    'required' => false,
                    'attr' => [
                        'placeholder' => $this->trans(
                            'Cerca ragione sociale',
                            [],
                            'Modules.B2bbrandaccess.Admin'
                        ),
                    ],
                ])
                ->setAssociatedColumn('b2b_company')
        );

        /*
         * Stato di autorizzazione al catalogo B2B.
         */
        $columns->addAfter(
            'active',
            (new DataColumn('b2b_enabled'))
                ->setName('B2B')
                ->setOptions([
                    'field' => 'b2b_enabled_label',
                    'sortable' => false,
                ])
        );

        $filters->add(
            (new Filter('b2b_enabled', YesAndNoChoiceType::class))
                ->setTypeOptions([
                    'required' => false,
                ])
                ->setAssociatedColumn('b2b_enabled')
        );
    }

    /**
     * BACK OFFICE - DATI GRID CLIENTI
     */
    public function hookActionCustomerGridQueryBuilderModifier(array $params): void
    {
        if (
            empty($params['search_query_builder'])
            || empty($params['count_query_builder'])
        ) {
            return;
        }

        $searchQueryBuilder = $params['search_query_builder'];
        $countQueryBuilder = $params['count_query_builder'];

        foreach ([$searchQueryBuilder, $countQueryBuilder] as $queryBuilder) {
            $queryBuilder->leftJoin(
                'c',
                _DB_PREFIX_ . 'b2b_registration_profile',
                'b2brp',
                'b2brp.id_customer = c.id_customer'
            );

            $queryBuilder->leftJoin(
                'c',
                _DB_PREFIX_ . 'b2b_customer',
                'b2bc',
                'b2bc.id_customer = c.id_customer'
            );
        }

        $searchQueryBuilder
            ->addSelect("COALESCE(NULLIF(b2brp.company, ''), c.company, '') AS b2b_company")
            ->addSelect('COALESCE(b2bc.enabled, 0) AS b2b_enabled')
            ->addSelect(
                "CASE WHEN COALESCE(b2bc.enabled, 0) = 1 THEN 'Sì' ELSE 'No' END AS b2b_enabled_label"
            );

        $filters = $params['search_criteria']->getFilters();

        if (
            isset($filters['b2b_company'])
            && trim((string) $filters['b2b_company']) !== ''
        ) {
            $searchQueryBuilder
                ->andWhere(
                    "(b2brp.company LIKE :b2b_company OR c.company LIKE :b2b_company)"
                )
                ->setParameter(
                    'b2b_company',
                    '%' . trim((string) $filters['b2b_company']) . '%'
                );

            $countQueryBuilder
                ->andWhere(
                    "(b2brp.company LIKE :b2b_company OR c.company LIKE :b2b_company)"
                )
                ->setParameter(
                    'b2b_company',
                    '%' . trim((string) $filters['b2b_company']) . '%'
                );
        }

        if (
            array_key_exists('b2b_enabled', $filters)
            && $filters['b2b_enabled'] !== ''
            && $filters['b2b_enabled'] !== null
        ) {
            $enabled = (int) $filters['b2b_enabled'];

            $searchQueryBuilder
                ->andWhere('COALESCE(b2bc.enabled, 0) = :b2b_enabled')
                ->setParameter('b2b_enabled', $enabled);

            $countQueryBuilder
                ->andWhere('COALESCE(b2bc.enabled, 0) = :b2b_enabled')
                ->setParameter('b2b_enabled', $enabled);
        }
    }

    /**
     * BACK OFFICE - PREPARAZIONE DATI CLIENTE
     *
     * Estrae i campi gestiti dal modulo e li rimuove dai dati
     * destinati al Customer DataHandler nativo di PrestaShop.
     */
    private function extractBackOfficeCustomerData(array &$formData): array
    {
        $profile = [
            'company' => trim((string) ($formData['b2b_company'] ?? '')),
            'vat_number' => strtoupper(
                trim((string) ($formData['b2b_vat_number'] ?? ''))
            ),
            'phone' => trim((string) ($formData['b2b_phone'] ?? '')),
            'city' => trim((string) ($formData['b2b_city'] ?? '')),
            'province' => trim((string) ($formData['b2b_province'] ?? '')),
            'postcode' => trim((string) ($formData['b2b_postcode'] ?? '')),
        ];

        $enabled = !empty($formData['b2b_access_enabled']);

        $manufacturerIds = [];

        if (
            isset($formData['b2b_allowed_manufacturers'])
            && is_array($formData['b2b_allowed_manufacturers'])
        ) {
            $manufacturerIds = array_values(
                array_unique(
                    array_filter(
                        array_map(
                            'intval',
                            $formData['b2b_allowed_manufacturers']
                        ),
                        static fn (int $id): bool => $id > 0
                    )
                )
            );
        }

        unset(
            $formData['b2b_company'],
            $formData['b2b_vat_number'],
            $formData['b2b_phone'],
            $formData['b2b_city'],
            $formData['b2b_province'],
            $formData['b2b_postcode'],
            $formData['b2b_access_enabled'],
            $formData['b2b_allowed_manufacturers']
        );

        return [
            'profile' => $profile,
            'enabled' => $enabled,
            'manufacturers' => $manufacturerIds,
        ];
    }

    /**
     * BACK OFFICE - PRIMA DELLA MODIFICA CLIENTE
     */
    public function hookActionBeforeUpdateCustomerFormHandler(array $params): void
    {
        if (
            empty($params['id'])
            || !isset($params['form_data'])
            || !is_array($params['form_data'])
        ) {
            self::$pendingBackOfficeCustomerData = null;

            return;
        }

        self::$pendingBackOfficeCustomerData =
            $this->extractBackOfficeCustomerData(
                $params['form_data']
            );
    }

    /**
     * BACK OFFICE - DOPO LA MODIFICA CLIENTE
     */
    public function hookActionAfterUpdateCustomerFormHandler(array $params): void
    {
        $data = self::$pendingBackOfficeCustomerData;
        self::$pendingBackOfficeCustomerData = null;

        if (
            $data === null
            || empty($params['id'])
        ) {
            return;
        }

        $customerId = (int) $params['id'];

        if (
            !$this->saveRegistrationProfile(
                $customerId,
                $data['profile']
            )
        ) {
            throw new PrestaShopException(
                'Impossibile salvare i dati aziendali del cliente.'
            );
        }

        if (
            !$this->saveCustomerAccess(
                $customerId,
                (bool) $data['enabled'],
                $data['manufacturers']
            )
        ) {
            throw new PrestaShopException(
                'Impossibile salvare le autorizzazioni B2B del cliente.'
            );
        }
    }

    /**
     * BACK OFFICE - PRIMA DELLA CREAZIONE CLIENTE
     */
    public function hookActionBeforeCreateCustomerFormHandler(array $params): void
    {
        if (
            !isset($params['form_data'])
            || !is_array($params['form_data'])
        ) {
            self::$pendingBackOfficeCustomerData = null;

            return;
        }

        self::$pendingBackOfficeCustomerData =
            $this->extractBackOfficeCustomerData(
                $params['form_data']
            );
    }

    /**
     * BACK OFFICE - DOPO LA CREAZIONE CLIENTE
     */
    public function hookActionAfterCreateCustomerFormHandler(array $params): void
    {
        $data = self::$pendingBackOfficeCustomerData;
        self::$pendingBackOfficeCustomerData = null;

        if (
            $data === null
            || empty($params['id'])
        ) {
            return;
        }

        $customerId = (int) $params['id'];

        if (
            !$this->saveRegistrationProfile(
                $customerId,
                $data['profile']
            )
        ) {
            throw new PrestaShopException(
                'Impossibile salvare i dati aziendali del nuovo cliente.'
            );
        }

        if (
            !$this->saveCustomerAccess(
                $customerId,
                (bool) $data['enabled'],
                $data['manufacturers']
            )
        ) {
            throw new PrestaShopException(
                'Impossibile salvare le autorizzazioni B2B del nuovo cliente.'
            );
        }
    }

    /**
     * LAYOUT PAGINE PUBBLICHE B2B
     *
     * Login, registrazione e recupero password vengono visualizzati
     * senza header, footer, breadcrumb e colonne laterali.
     */
    public function hookOverrideLayoutTemplate(array $params)
    {
        require_once __DIR__ . '/src/B2BPublicLayout.php';

        return B2BPublicLayout::getLayout($params);
    }

    /**
     * CSS PAGINE PUBBLICHE B2B
     *
     * Carica lo stile dedicato esclusivamente nelle pagine
     * di login, registrazione e recupero password.
     */
    public function hookDisplayHeader(): void
    {
        $controller = $this->context->controller;

        if (!($controller instanceof FrontController)) {
            return;
        }

        $page = (string) $controller->php_self;

        if (!in_array($page, [
            'authentication',
            'registration',
            'password',
        ], true)) {
            return;
        }

        $controller->registerStylesheet(
            'module-b2bbrandaccess-public-auth',
            'modules/' . $this->name . '/views/css/public-auth.css',
            [
                'media' => 'all',
                'priority' => 200,
            ]
        );
    }

    /**
     * HOMEPAGE - BRAND AUTORIZZATI DEL CLIENTE
     *
     * Espone alla homepage esclusivamente i manufacturer
     * autorizzati per il cliente corrente.
     */
    public function hookDisplayHome(array $params): void
    {
        $customer = $this->context->customer;

        if (
            !Validate::isLoadedObject($customer)
            || !$customer->isLogged()
        ) {
            $this->context->smarty->assign([
                'b2b_authorized_brands' => [],
            ]);

            return;
        }

        $access = $this->getCustomerAccess(
            (int) $customer->id
        );

        if (
            empty($access['enabled'])
            || empty($access['manufacturers'])
        ) {
            $this->context->smarty->assign([
                'b2b_authorized_brands' => [],
            ]);

            return;
        }

        $brands = [];

        foreach ($access['manufacturers'] as $manufacturerId) {
            $manufacturer = new Manufacturer(
                (int) $manufacturerId,
                (int) $this->context->language->id
            );

            if (
                !Validate::isLoadedObject($manufacturer)
                || !(bool) $manufacturer->active
            ) {
                continue;
            }

            $brands[] = [
                'id' => (int) $manufacturer->id,
                'name' => (string) $manufacturer->name,
                'url' => $this->context->link->getManufacturerLink(
                    $manufacturer
                ),
            ];
        }

        $this->context->smarty->assign([
            'b2b_authorized_brands' => $brands,
        ]);
    }

    /**
     * FILTRO MENU B2B
     *
     * Mostra esclusivamente categorie che contengono
     * almeno un prodotto appartenente a un brand
     * autorizzato per il cliente corrente.
     *
     * Le categorie padre vengono mantenute quando
     * contengono almeno una sottocategoria visibile.
     */
    public function hookActionMainMenuModifier(array $params): void
    {
        $debug = [];
        $debug['customer_id'] = (int) $this->context->customer->id;
        $debug['customer_logged'] = $this->context->customer->isLogged();
        $debug['menu_before'] = $params['menu'] ?? [];

        if (
            !isset($params['menu'])
            || !is_array($params['menu'])
        ) {
            return;
        }

        $customer = $this->context->customer;

        if (
            !Validate::isLoadedObject($customer)
            || !$customer->isLogged()
        ) {
            return;
        }

        $access = $this->getCustomerAccess(
            (int) $customer->id
        );

        if (
            empty($access['enabled'])
            || empty($access['manufacturers'])
        ) {
            $params['menu']['children'] = [];

            return;
        }

        $allowedManufacturers = array_values(
            array_unique(
                array_map(
                    'intval',
                    $access['manufacturers']
                )
            )
        );

        $debug['enabled'] = $access['enabled'];
        $debug['allowed_manufacturers'] = $allowedManufacturers;

        $params['menu']['children'] =
            $this->filterB2BMenuNodes(
                $params['menu']['children'] ?? [],
                $allowedManufacturers
            );

        $debug['menu_after'] = $params['menu'];

        file_put_contents(
            _PS_ROOT_DIR_ . '/var/logs/b2b-menu-debug.log',
            print_r($debug, true)
        );
    }

    /**
     * FILTRA RICORSIVAMENTE IL MENU B2B
     */
    private function filterB2BMenuNodes(
        array $nodes,
        array $allowedManufacturers
    ): array {
        $filtered = [];

        foreach ($nodes as $node) {

            if (!is_array($node)) {
                continue;
            }

            $type = isset($node['type'])
                ? (string) $node['type']
                : '';

            /*
             * --------------------------------------------------
             * CATEGORIE
             * --------------------------------------------------
             */
            if ($type === 'category') {

                $categoryId = isset($node['page_identifier'])
                    ? (int) preg_replace(
                        '/[^0-9]/',
                        '',
                        (string) $node['page_identifier']
                    )
                    : 0;

                /*
                 * Prima filtriamo le eventuali sottocategorie.
                 */
                if (
                    isset($node['children'])
                    && is_array($node['children'])
                ) {
                    $node['children'] =
                        $this->filterB2BMenuNodes(
                            $node['children'],
                            $allowedManufacturers
                        );
                } else {
                    $node['children'] = [];
                }

                /*
                 * Se è una categoria reale, controlliamo
                 * se contiene prodotti autorizzati.
                 */
                $hasAuthorizedProducts =
                    $categoryId > 0
                    && $this->categoryHasAuthorizedProducts(
                        $categoryId,
                        $allowedManufacturers
                    );

                /*
                 * La categoria viene mantenuta se:
                 *
                 * 1. contiene prodotti autorizzati
                 * oppure
                 * 2. contiene almeno una sottocategoria visibile.
                 *
                 * Questo evita di eliminare i livelli padre.
                 */
                if (
                    $hasAuthorizedProducts
                    || !empty($node['children'])
                ) {
                    $filtered[] = $node;
                }

                continue;
            }

            /*
             * --------------------------------------------------
             * SINGOLO BRAND
             * --------------------------------------------------
             */
            if ($type === 'manufacturer') {

                $manufacturerId = 0;

                if (
                    isset($node['page_identifier'])
                ) {
                    $manufacturerId = (int) preg_replace(
                        '/[^0-9]/',
                        '',
                        (string) $node['page_identifier']
                    );
                }

                if (
                    $manufacturerId > 0
                    && in_array(
                        $manufacturerId,
                        $allowedManufacturers,
                        true
                    )
                ) {
                    $filtered[] = $node;
                }

                continue;
            }

            /*
             * --------------------------------------------------
             * CONTENITORE "TUTTI I BRAND"
             * --------------------------------------------------
             */
            if ($type === 'manufacturers') {

                if (
                    isset($node['children'])
                    && is_array($node['children'])
                ) {
                    $node['children'] =
                        $this->filterB2BMenuNodes(
                            $node['children'],
                            $allowedManufacturers
                        );
                } else {
                    $node['children'] = [];
                }

                /*
                 * Se non rimane nessun brand autorizzato,
                 * nascondiamo anche "Tutti i brand".
                 */
                if (!empty($node['children'])) {
                    $filtered[] = $node;
                }

                continue;
            }

            /*
             * --------------------------------------------------
             * PRODOTTO DIRETTO
             * --------------------------------------------------
             *
             * Nel menu può essere inserito anche un prodotto
             * specifico. Lo lasciamo passare solo se il suo
             * manufacturer è autorizzato.
             */
            if ($type === 'product') {

                $productId = isset($node['page_identifier'])
                    ? (int) preg_replace(
                        '/[^0-9]/',
                        '',
                        (string) $node['page_identifier']
                    )
                    : 0;

                if (
                    $productId > 0
                    && $this->productHasAuthorizedManufacturer(
                        $productId,
                        $allowedManufacturers
                    )
                ) {
                    $filtered[] = $node;
                }

                continue;
            }

            /*
             * --------------------------------------------------
             * ALTRI ELEMENTI DEL MENU
             * --------------------------------------------------
             *
             * CMS, link, shop ecc. non vengono alterati.
             */
            if (
                isset($node['children'])
                && is_array($node['children'])
            ) {
                $node['children'] =
                    $this->filterB2BMenuNodes(
                        $node['children'],
                        $allowedManufacturers
                    );
            }

            $filtered[] = $node;
        }

        return $filtered;
    }

    /**
     * VERIFICA SE UNA CATEGORIA CONTIENE ALMENO
     * UN PRODOTTO DI UN BRAND AUTORIZZATO.
     */
    private function categoryHasAuthorizedProducts(
        int $categoryId,
        array $allowedManufacturers
    ): bool {
        if (
            $categoryId <= 0
            || empty($allowedManufacturers)
        ) {
            return false;
        }

        $manufacturerList = implode(
            ',',
            array_map('intval', $allowedManufacturers)
        );

        $sql = '
            SELECT 1
            FROM `' . _DB_PREFIX_ . 'category_product` cp
            INNER JOIN `' . _DB_PREFIX_ . 'product` p
                ON p.`id_product` = cp.`id_product`
            INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                ON ps.`id_product` = p.`id_product`
                AND ps.`id_shop` = ' . (int) $this->context->shop->id . '
            WHERE cp.`id_category` = ' . (int) $categoryId . '
              AND ps.`active` = 1
              AND p.`id_manufacturer` IN (' . $manufacturerList . ')
            LIMIT 1
        ';

        return !empty(Db::getInstance()->executeS($sql));
    }

    /**
     * VERIFICA IL BRAND DI UN PRODOTTO
     */
    private function productHasAuthorizedManufacturer(
        int $productId,
        array $allowedManufacturers
    ): bool {
        if (
            $productId <= 0
            || empty($allowedManufacturers)
        ) {
            return false;
        }

        $manufacturerList = implode(
            ',',
            array_map('intval', $allowedManufacturers)
        );

        $sql = '
            SELECT 1
            FROM `' . _DB_PREFIX_ . 'product` p
            INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                ON ps.`id_product` = p.`id_product`
                AND ps.`id_shop` = ' . (int) $this->context->shop->id . '
            WHERE p.`id_product` = ' . (int) $productId . '
              AND ps.`active` = 1
              AND p.`id_manufacturer` IN (' . $manufacturerList . ')
            LIMIT 1
        ';

        return (bool) Db::getInstance()->getValue($sql);
    }

    /**
     * CONTROLLO ACCESSO FRONT OFFICE
     */
    public function hookActionFrontControllerInitAfter(array $params): void
    {
        if (
            empty($params['controller'])
            || !($params['controller'] instanceof FrontController)
        ) {
            return;
        }

        $controller = $params['controller'];
        $customer = $this->context->customer;

        /*
         * PORTALE PRIVATO:
         * gli utenti anonimi possono accedere
         * solamente a login e recupero password.
         */
        if (
            !Validate::isLoadedObject($customer)
            || !$customer->isLogged()
        ) {
            $controllerName = isset($controller->php_self)
                ? (string) $controller->php_self
                : '';

            $publicControllers = [
                'authentication',
                'registration',
                'password',
            ];

            if (
                in_array(
                    $controllerName,
                    $publicControllers,
                    true
                )
            ) {
                return;
            }

            Tools::redirect(
                $this->context->link->getPageLink(
                    'authentication',
                    true
                )
            );

            return;
        }

        /*
         * La protezione specifica seguente
         * riguarda gli URL diretti dei prodotti.
         */
        if (!($controller instanceof ProductController)) {
            return;
        }

        $productId = (int) Tools::getValue(
            'id_product'
        );

        if ($productId <= 0) {
            $this->denyProductRequest();
        }

        $access = $this->getCustomerAccess(
            (int) $customer->id
        );

        if (
            !$access['enabled']
            || empty($access['manufacturers'])
        ) {
            $this->denyProductRequest();
        }

        $manufacturerId =
            (int) Db::getInstance()->getValue(
                'SELECT `id_manufacturer`
                FROM `' . _DB_PREFIX_ . 'product`
                WHERE `id_product`=' . (int) $productId
            );

        if (
            $manufacturerId <= 0
            || !in_array(
                $manufacturerId,
                $access['manufacturers'],
                true
            )
        ) {
            $this->denyProductRequest();
        }
    }

    /**
     * PROTEZIONE SERVER-SIDE DEL CARRELLO
     */
    public function hookActionCartUpdateQuantityBefore(array $params): void
    {
        $operator = isset($params['operator'])
            ? (string) $params['operator']
            : '';

        /*
         * Le diminuzioni/rimozioni dal carrello
         * devono continuare a funzionare.
         */
        if ($operator !== 'up') {
            return;
        }

        if (
            empty($params['product'])
            || !($params['product'] instanceof Product)
            || !Validate::isLoadedObject($params['product'])
        ) {
            throw new PrestaShopException(
                'Prodotto non disponibile.'
            );
        }

        $customer = $this->context->customer;

        if (
            !Validate::isLoadedObject($customer)
            || !$customer->isLogged()
        ) {
            throw new PrestaShopException(
                'Prodotto non disponibile.'
            );
        }

        $access = $this->getCustomerAccess(
            (int) $customer->id
        );

        if (
            !$access['enabled']
            || empty($access['manufacturers'])
        ) {
            throw new PrestaShopException(
                'Prodotto non disponibile.'
            );
        }

        $manufacturerId =
            (int) $params['product']->id_manufacturer;

        if (
            $manufacturerId <= 0
            || !in_array(
                $manufacturerId,
                $access['manufacturers'],
                true
            )
        ) {
            throw new PrestaShopException(
                'Prodotto non disponibile.'
            );
        }
    }

    /**
     * FILTRO LISTING / PS_FACETEDSEARCH
     *
     * IMPORTANTE:
     * la sicurezza B2B viene applicata tramite
     * una whitelist di id_product.
     *
     * NON usiamo id_manufacturer come filtro
     * di sicurezza perché ps_facetedsearch lo
     * rimuove temporaneamente quando costruisce
     * la faccetta "Marca".
     */
    public function hookActionFacetedSearchFilters(array $params): void
    {
        if (
            empty($params['search'])
            || !is_object($params['search'])
            || !method_exists(
                $params['search'],
                'addFilter'
            )
        ) {
            return;
        }

        $customer = $this->context->customer;

        /*
         * FAIL CLOSED:
         * nessun cliente autenticato.
         */
        if (
            !Validate::isLoadedObject($customer)
            || !$customer->isLogged()
        ) {
            $params['search']->addFilter(
                'id_product',
                [0]
            );

            return;
        }

        $access = $this->getCustomerAccess(
            (int) $customer->id
        );

        $allowedManufacturers =
            array_values(
                array_unique(
                    array_filter(
                        array_map(
                            'intval',
                            $access['manufacturers']
                        ),
                        static fn (int $id): bool => $id > 0
                    )
                )
            );

        /*
         * Cliente non abilitato oppure
         * senza alcun brand autorizzato.
         */
        if (
            !$access['enabled']
            || empty($allowedManufacturers)
        ) {
            $params['search']->addFilter(
                'id_product',
                [0]
            );

            return;
        }

        /*
         * Recuperiamo tutti i prodotti appartenenti
         * esclusivamente ai manufacturer autorizzati.
         *
         * Questa lista costituisce la barriera
         * di sicurezza B2B per ps_facetedsearch.
         */
        $rows = Db::getInstance()->executeS(
            'SELECT `id_product`
            FROM `' . _DB_PREFIX_ . 'product`
            WHERE `id_manufacturer` IN ('
                . implode(
                    ',',
                    array_map(
                        'intval',
                        $allowedManufacturers
                    )
                )
                . ')'
        );

        $allowedProducts = [];

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $productId = isset($row['id_product'])
                    ? (int) $row['id_product']
                    : 0;

                if ($productId > 0) {
                    $allowedProducts[] = $productId;
                }
            }
        }

        $allowedProducts = array_values(
            array_unique($allowedProducts)
        );

        /*
         * FAIL CLOSED:
         * nessun prodotto appartenente ai brand
         * autorizzati.
         */
        if (empty($allowedProducts)) {
            $params['search']->addFilter(
                'id_product',
                [0]
            );

            return;
        }

        /*
         * La whitelist B2B è indipendente dal
         * normale filtro id_manufacturer usato
         * da ps_facetedsearch.
         */
        $params['search']->addFilter(
            'id_product',
            $allowedProducts
        );
    }

    /**
     * PROVIDER RICERCA B2B
     *
     * Viene utilizzato quando la ricerca nativa
     * non viene gestita direttamente da
     * ps_facetedsearch.
     */
    public function hookProductSearchProvider(array $params)
    {
        if (
            empty($params['query'])
            || !is_object($params['query'])
            || !method_exists(
                $params['query'],
                'getQueryType'
            )
            || $params['query']->getQueryType() !== 'search'
        ) {
            return null;
        }

        $customer = $this->context->customer;

        if (
            !Validate::isLoadedObject($customer)
            || !$customer->isLogged()
        ) {
            $allowedManufacturers = [];
        } else {
            $access = $this->getCustomerAccess(
                (int) $customer->id
            );

            $allowedManufacturers =
                $access['enabled']
                    ? $access['manufacturers']
                    : [];
        }

        require_once __DIR__
            . '/src/B2BSearchProvider.php';

        return new \B2bBrandAccess\B2BSearchProvider(
            $this->getTranslator(),
            $allowedManufacturers
        );
    }

    /**
     * FILTRO PAGINA NATIVA BRAND
     */
    public function hookFilterManufacturerContent(array $params): array
    {
        if (
            empty($params['object'])
            || !is_array($params['object'])
        ) {
            return [
                'object' => [],
            ];
        }

        $customer = $this->context->customer;

        if (
            !Validate::isLoadedObject($customer)
            || !$customer->isLogged()
        ) {
            return [
                'object' => [],
            ];
        }

        $access = $this->getCustomerAccess(
            (int) $customer->id
        );

        if (
            !$access['enabled']
            || empty($access['manufacturers'])
        ) {
            return [
                'object' => [],
            ];
        }

        $manufacturerId = 0;

        if (isset($params['object']['id_manufacturer'])) {
            $manufacturerId =
                (int) $params['object']['id_manufacturer'];
        } elseif (isset($params['object']['id'])) {
            $manufacturerId =
                (int) $params['object']['id'];
        }

        if (
            $manufacturerId <= 0
            || !in_array(
                $manufacturerId,
                $access['manufacturers'],
                true
            )
        ) {
            return [
                'object' => [],
            ];
        }

        return [
            'object' => $params['object'],
        ];
    }

    /**
     * FRONT OFFICE - CAMPI FISCALI AGGIUNTIVI INDIRIZZO
     *
     * Company e Partita IVA restano campi nativi PrestaShop.
     * Il modulo aggiunge soltanto Codice SDI e PEC.
     */
    public function hookAdditionalCustomerAddressFields(array $params): array
    {
        $addressId = (int) Tools::getValue('id_address');
        $fiscal = $addressId > 0
            ? $this->getAddressFiscalData($addressId)
            : ['sdi_code' => '', 'pec' => ''];

        $sdi = (new FormField())
            ->setName('b2b_sdi_code')
            ->setType('text')
            ->setLabel($this->trans(
                'Codice destinatario (SDI)',
                [],
                'Modules.B2bbrandaccess.Shop'
            ))
            ->setRequired(false)
            ->setValue($fiscal['sdi_code']);

        $pec = (new FormField())
            ->setName('b2b_pec')
            ->setType('email')
            ->setLabel($this->trans(
                'PEC',
                [],
                'Modules.B2bbrandaccess.Shop'
            ))
            ->setRequired(false)
            ->setValue($fiscal['pec']);

        return [$sdi, $pec];
    }

    /**
     * Il submit dell'indirizzo avviene prima della persistenza dell'Address.
     * Conserviamo quindi temporaneamente i valori e li scriviamo nel DB
     * quando PrestaShop ha realmente aggiunto/aggiornato l'indirizzo.
     */
    public function hookActionSubmitCustomerAddressForm(array $params): void
    {
        $sdi = strtoupper(trim((string) Tools::getValue('b2b_sdi_code', '')));
        $pec = strtolower(trim((string) Tools::getValue('b2b_pec', '')));

        if ($sdi !== '' && !preg_match('/^[A-Z0-9]{7}$/', $sdi)) {
            throw new PrestaShopException(
                'Il Codice destinatario (SDI) deve contenere 7 caratteri alfanumerici.'
            );
        }

        if ($pec !== '' && !Validate::isEmail($pec)) {
            throw new PrestaShopException('Inserisci un indirizzo PEC valido.');
        }

        self::$pendingAddressFiscalData = [
            'sdi_code' => $sdi,
            'pec' => $pec,
        ];
    }

    public function hookActionObjectAddressAddAfter(array $params): void
    {
        $this->persistPendingAddressFiscalData($params);
    }

    public function hookActionObjectAddressUpdateAfter(array $params): void
    {
        $this->persistPendingAddressFiscalData($params);
    }

    private function persistPendingAddressFiscalData(array $params): void
    {
        if (self::$pendingAddressFiscalData === null) {
            return;
        }

        $address = $params['object'] ?? null;

        if (!($address instanceof Address) || !Validate::isLoadedObject($address)) {
            return;
        }

        $customer = $this->context->customer;

        if (
            !Validate::isLoadedObject($customer)
            || !$customer->isLogged()
            || (int) $address->id_customer !== (int) $customer->id
        ) {
            return;
        }

        $data = self::$pendingAddressFiscalData;
        self::$pendingAddressFiscalData = null;

        if (!$this->saveAddressFiscalData((int) $address->id, $data)) {
            throw new PrestaShopException(
                'Impossibile salvare i dati fiscali B2B dell’indirizzo.'
            );
        }
    }

    private function getAddressFiscalData(int $addressId): array
    {
        $row = Db::getInstance()->getRow(
            'SELECT `sdi_code`, `pec`
            FROM `' . _DB_PREFIX_ . 'b2b_address_fiscal`
            WHERE `id_address`=' . (int) $addressId
        );

        return [
            'sdi_code' => is_array($row) ? (string) ($row['sdi_code'] ?? '') : '',
            'pec' => is_array($row) ? (string) ($row['pec'] ?? '') : '',
        ];
    }

    private function saveAddressFiscalData(int $addressId, array $data): bool
    {
        return Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'b2b_address_fiscal`
                (`id_address`, `sdi_code`, `pec`, `date_upd`)
            VALUES (
                ' . (int) $addressId . ',
                \'' . pSQL((string) ($data['sdi_code'] ?? '')) . '\',
                \'' . pSQL((string) ($data['pec'] ?? '')) . '\',
                NOW()
            )
            ON DUPLICATE KEY UPDATE
                `sdi_code`=VALUES(`sdi_code`),
                `pec`=VALUES(`pec`),
                `date_upd`=VALUES(`date_upd`)'
        );
    }

    /**
     * REDIRECT PRODOTTO NON AUTORIZZATO
     */
    private function denyProductRequest(): void
    {
        Tools::redirect(
            $this->context->link->getPageLink(
                'pagenotfound',
                true
            )
        );
    }

    /**
     * RECUPERA AUTORIZZAZIONI CLIENTE
     */
    private function getCustomerAccess(int $customerId): array
    {
        $enabled =
            (bool) Db::getInstance()->getValue(
                'SELECT `enabled`
                FROM `' . _DB_PREFIX_ . 'b2b_customer`
                WHERE `id_customer`=' . (int) $customerId
            );

        $rows =
            Db::getInstance()->executeS(
                'SELECT `id_manufacturer`
                FROM `' . _DB_PREFIX_ . 'b2b_customer_manufacturer`
                WHERE `id_customer`=' . (int) $customerId
            );

        return [
            'enabled' => $enabled,

            'manufacturers' => array_map(
                static fn (array $row): int =>
                    (int) $row['id_manufacturer'],
                is_array($rows)
                    ? $rows
                    : []
            ),
        ];
    }

    /**
     * SALVA PROFILO AZIENDALE CLIENTE
     */
    private function saveRegistrationProfile(
        int $customerId,
        array $profile
    ): bool {
        if ($customerId <= 0) {
            return false;
        }

        return Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'b2b_registration_profile`
                (
                    `id_customer`,
                    `company`,
                    `vat_number`,
                    `phone`,
                    `city`,
                    `province`,
                    `postcode`,
                    `date_add`,
                    `date_upd`
                )
             VALUES (
                ' . (int) $customerId . ',
                \'' . pSQL((string) ($profile['company'] ?? '')) . '\',
                \'' . pSQL((string) ($profile['vat_number'] ?? '')) . '\',
                \'' . pSQL((string) ($profile['phone'] ?? '')) . '\',
                \'' . pSQL((string) ($profile['city'] ?? '')) . '\',
                \'' . pSQL((string) ($profile['province'] ?? '')) . '\',
                \'' . pSQL((string) ($profile['postcode'] ?? '')) . '\',
                NOW(),
                NOW()
             )
             ON DUPLICATE KEY UPDATE
                `company`=VALUES(`company`),
                `vat_number`=VALUES(`vat_number`),
                `phone`=VALUES(`phone`),
                `city`=VALUES(`city`),
                `province`=VALUES(`province`),
                `postcode`=VALUES(`postcode`),
                `date_upd`=VALUES(`date_upd`)'
        );
    }

    /**
     * SALVA AUTORIZZAZIONI CLIENTE
     */
    private function saveCustomerAccess(
        int $customerId,
        bool $enabled,
        array $ids
    ): bool {
        $db = Db::getInstance();

        if (
            !$db->execute(
                'INSERT INTO `' . _DB_PREFIX_ . 'b2b_customer`
                    (`id_customer`, `enabled`, `date_upd`)
                VALUES (
                    ' . (int) $customerId . ',
                    ' . (int) $enabled . ',
                    NOW()
                )
                ON DUPLICATE KEY UPDATE
                    `enabled`=VALUES(`enabled`),
                    `date_upd`=VALUES(`date_upd`)'
            )
        ) {
            return false;
        }

        if (
            !$db->delete(
                'b2b_customer_manufacturer',
                'id_customer=' . (int) $customerId
            )
        ) {
            return false;
        }

        foreach ($ids as $id) {
            if (
                !$db->insert(
                    'b2b_customer_manufacturer',
                    [
                        'id_customer' => $customerId,
                        'id_manufacturer' => (int) $id,
                    ]
                )
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * INSTALLAZIONE DATABASE
     */
    private function installDatabase(): bool
    {
        $queries = [
            'CREATE TABLE IF NOT EXISTS `'
                . _DB_PREFIX_
                . 'b2b_customer` (
                    `id_customer` INT UNSIGNED NOT NULL,
                    `enabled` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
                    `date_upd` DATETIME NOT NULL,
                    PRIMARY KEY (`id_customer`)
                )
                ENGINE=' . _MYSQL_ENGINE_ . '
                DEFAULT CHARSET=utf8mb4
                COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE IF NOT EXISTS `'
                . _DB_PREFIX_
                . 'b2b_customer_manufacturer` (
                    `id_customer` INT UNSIGNED NOT NULL,
                    `id_manufacturer` INT UNSIGNED NOT NULL,
                    PRIMARY KEY (`id_customer`,`id_manufacturer`),
                    KEY `idx_manufacturer` (`id_manufacturer`)
                )
                ENGINE=' . _MYSQL_ENGINE_ . '
                DEFAULT CHARSET=utf8mb4
                COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE IF NOT EXISTS `'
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
                COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE IF NOT EXISTS `'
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
                COLLATE=utf8mb4_unicode_ci',
        ];

        foreach ($queries as $query) {
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }

        return true;
    }

    /**
     * DISINSTALLAZIONE DATABASE
     */
    private function uninstallDatabase(): bool
    {
        return Db::getInstance()->execute(
            'DROP TABLE IF EXISTS
                `' . _DB_PREFIX_ . 'b2b_address_fiscal`,
                `' . _DB_PREFIX_ . 'b2b_registration_profile`,
                `' . _DB_PREFIX_ . 'b2b_customer_manufacturer`,
                `' . _DB_PREFIX_ . 'b2b_customer`'
        );
    }
}