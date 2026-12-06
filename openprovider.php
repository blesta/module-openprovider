<?php

use Blesta\Core\Util\Common\Classes\Model;
use Openprovider\Api\Rest\Client\Domain\Model\DomainAdditionalData;
use Openprovider\Api\Rest\Client\Person\Model\CustomerExtensionAdditionalData;

class Openprovider extends RegistrarModule
{
    /**
     * @const string
     */
    private const MODULE_NAME = 'openprovider';

    /**
     * @const string
     */
    private const TRANSFER_OPERATION = 'transfer';
    private const REGISTER_OPERATION = 'register';

    /**
     * This time was chosen because 100 seconds is enough to execute any sequence of requests
     */
    private const MINIMUM_TOKEN_LIFE_TIME_IN_SECONDS = 100;

    /**
     * The number of TLDs to fetch per request when retrieving TLD prices
     */
    private const EXTENSIONS_PER_REQUEST = 500;

    /**
     * This lifetime is enough to use one token per session.
     * But if not, token will be requested again
     */
    private const TOKEN_LIFE_TIME_IN_MINUTES = 15;

    private const FIELDS_TO_COMPARE_CUSTOMERS = [
        'first_name',
        'last_name',
        'company_name',
        'phone_number',
        'address',
        'email',
        'country',
        'state',
        'city',
        'zipcode',
    ];

    /**
     * @var string default module path
     */
    private $default_module_view_path;

    /**
     * Openprovider constructor.
     */
    public function __construct()
    {
        // Loading module config
        $this->loadConfig(__DIR__ . DS . 'config.json');

        // Loading language
        Language::loadLang(self::MODULE_NAME, null, dirname(__FILE__) . DS . 'language' . DS);

        Loader::load(__DIR__ . DS . 'vendor' . DS . 'autoload.php');
        Loader::loadComponents($this, ['Input']);
        Loader::loadModels($this, ['ModuleManager', 'ModuleClientMeta']);
        Loader::load(__DIR__ . DS . 'apis' . DS . 'openprovider_api.php');

        Configure::load('openprovider', __DIR__ . DS . 'config' . DS);

        $this->default_module_view_path = 'components' . DS . 'modules' . DS . self::MODULE_NAME . DS;

        if (is_null($this->getModule())) {
            $modules = $this->ModuleManager->getInstalled(['company_id' => Configure::get('Blesta.company_id')]);
            foreach ($modules as $module) {
                if (strtolower($module->name) == self::MODULE_NAME) {
                    $this->setModule($module);
                    break;
                }
            }
        }
    }

    /**
     * @param mixed $module
     * @param array $vars
     *
     * @return string HTML content for the manage module page for the given module.
     * Any post data submitted will be passed by reference in $vars.
     *
     * @throws Exception
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-manageModule($module,array&$vars)
     */
    public function manageModule($module, array &$vars): string
    {
        // Load the view into this object, so helpers can be automatically added to the view
        $this->view = new View('manage', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView($this->default_module_view_path);

        // Load the helpers required for this view
        Loader::loadHelpers($this, ['Form', 'Html', 'Widget']);

        $this->view->set('module', $module);

        return $this->view->fetch();
    }

    /**
     * @param array $vars
     *
     * @return string HTML content for the add module row page.
     * Any post data submitted will be passed by reference in $vars.
     *
     * @throws Exception
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-manageAddRow(array&$vars)
     */
    public function manageAddRow(array &$vars): string
    {
        // Load the view into this object, so helpers can be automatically added to the view
        $this->view = new View('add_row', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView($this->default_module_view_path);

        // Load the helpers required for this view
        Loader::loadHelpers($this, ['Form', 'Html', 'Widget']);
        Loader::loadModels($this, ['Services', 'ModuleManager', 'Clients', 'ClientGroups']);

        // Fetch module
        Loader::loadModels($this, ['ModuleManager']);
        $module = $this->ModuleManager->getByClass(
            \Illuminate\Support\Str::snake(get_class($this)),
            Configure::get('Blesta.company_id')
        );
        $module = ($module[0] ?? []);
        $this->view->set('module', (object) $module);
        $this->view->set('vars', (object)$vars);

        return $this->view->fetch();
    }

    /**
     * @param stdClass $module_row
     * @param array $vars
     *
     * @return string HTML content for the edit module row page given the module row to update.
     * Any post data submitted will be passed by reference in $vars.
     *
     * @throws Exception
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-manageEditRow($module_row,array&$vars)
     */
    public function manageEditRow($module_row, array &$vars): string
    {
        // Load the view into this object, so helpers can be automatically added to the view
        $this->view = new View('edit_row', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView($this->default_module_view_path);

        // Set initial module row meta fields for vars
        if (empty($vars)) {
            $vars = $module_row->meta;
        } else {
            if (empty($vars['test_mode'])) {
                $vars['test_mode'] = 'false';
            }
        }

        // Load the helpers required for this view
        Loader::loadHelpers($this, ['Form', 'Html', 'Widget']);
        Loader::loadModels($this, ['Services', 'ModuleManager', 'Clients', 'ClientGroups']);

        // Fetch module
        Loader::loadModels($this, ['ModuleManager']);
        $module = $this->ModuleManager->getByClass(
            \Illuminate\Support\Str::snake(get_class($this)),
            Configure::get('Blesta.company_id')
        );
        $module = ($module[0] ?? []);
        $this->view->set('module', (object) $module);
        $this->view->set('vars', (object)$vars);

        return $this->view->fetch();
    }

    /**
     * @param array $vars
     *
     * @return array meta fields as an array containing an array of key=>value fields for each meta field and its value,
     * as well as whether the value should be encrypted.
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-addModuleRow(array&$vars)
     */
    public function addModuleRow(array &$vars): array
    {
        $allowed_fields = ['username', 'password', 'test_mode', 'openprovider_module'];
        $encrypted_fields = ['password'];

        // Set unspecified checkboxes
        if (empty($vars['test_mode'])) {
            $vars['test_mode'] = 'false';
        }

        $rules = $this->getRowRules($vars);

        $this->Input->setRules($rules);

        if ($this->Input->validates($vars)) {
            // Add each field
            $meta = [];

            foreach ($vars as $key => $value) {
                if (in_array($key, $allowed_fields)) {
                    $meta[] = [
                        'key' => $key,
                        'value' => $value,
                        'encrypted' => in_array($key, $encrypted_fields) ? 1 : 0
                    ];
                }
            }

            return $meta;
        }

        return [];
    }

    /**
     * @param array $vars
     *
     * @return array[][] list of rules for validate adding or editing reseller accounts
     */
    private function getRowRules(&$vars): array
    {
        return [
            'username' => [
                'valid' => [
                    'rule' => 'isEmpty',
                    'negate' => true,
                    'message' => Language::_('OpenProvider.!error.username.empty', true)
                ]
            ],
            'password' => [
                'valid' => [
                    'rule' => 'isEmpty',
                    'negate' => true,
                    'message' => Language::_('OpenProvider.!error.password.empty', true)
                ],
                'valid_connection' => [
                    'last' => true,
                    'message' => Language::_('OpenProvider.!error.password.valid_connection', true),
                    'rule' => [
                        [$this, 'validateConnection'],
                        $vars['username'],
                        $vars['test_mode'] ?? 'false'
                    ],
                ]
            ]
        ];
    }

    /**
     * @param $module_row
     * @param array $vars
     *
     * @return array meta fields as an array containing an array of key=>value fields for each meta field and its value,
     * as well as whether the value should be encrypted.
     *
     * This method attempts to update a module row given the input vars and the module row,
     * and sets any Input errors on failure.
     *
     * This method is very similar to addModuleRow().
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-editModuleRow($module_row,array&$vars)
     */
    public function editModuleRow($module_row, array &$vars)
    {
        $allowed_fields = ['username', 'password', 'test_mode', 'openprovider_module'];
        $encrypted_fields = ['password'];

        // Set unspecified checkboxes
        if (empty($vars['test_mode'])) {
            $vars['test_mode'] = 'false';
        }

        // Merge package settings on to the module row meta
        $module_row = array_merge((array)$module_row->meta, $vars);

        $rules = $this->getRowRules($vars);

        $this->Input->setRules($rules);

        if ($this->Input->validates($vars)) {
            // Add each field
            $meta = [];

            foreach ($module_row as $key => $value) {
                if (in_array($key, $allowed_fields)) {
                    $meta[] = [
                        'key' => $key,
                        'value' => $value,
                        'encrypted' => in_array($key, $encrypted_fields) ? 1 : 0
                    ];
                }
            }

            return $meta;
        }
    }

    /**
     * Performs migration of data from $current_version (the current installed version)
     * to the given file set version. Runs once per company the module is installed under.
     *
     * @param string $current_version The current installed version of this module
     */
    public function upgrade($current_version)
    {
        if (version_compare($current_version, '3.1.0', '<')) {
            $this->upgrade3_1_0();
        }
    }

    /**
     * Upgrades the module to 3.1.0
     *
     * Access to the EPP code became a package setting, so every existing domain package, which
     * showed the EPP code unconditionally before, keeps that behaviour. The cached TLD price list
     * is also cleared because the previous version only cached the first page of TLDs.
     */
    private function upgrade3_1_0(): void
    {
        if (!isset($this->Record)) {
            Loader::loadComponents($this, ['Record']);
        }

        $module = $this->getModule();
        if (!$module) {
            return;
        }

        // Only packages without an explicit epp_code setting are backfilled
        $packages = $this->Record->select(['packages.id'])
            ->from('packages')
            ->on('package_meta.key', '=', 'epp_code')
            ->leftJoin('package_meta', 'package_meta.package_id', '=', 'packages.id', false)
            ->where('packages.module_id', '=', $module->id)
            ->where('package_meta.package_id', '=', null)
            ->fetchAll();

        foreach ($packages as $package) {
            $this->Record->insert('package_meta', [
                'package_id' => $package->id,
                'key'        => 'epp_code',
                'value'      => '1',
                'serialized' => '0',
                'encrypted'  => '0',
            ]);
        }

        Cache::clearCache(
            'tlds_prices',
            Configure::get('Blesta.company_id') . DS . 'modules' . DS . 'openprovider' . DS
        );
    }

    /**
     * Validates input data when attempting to edit a package, returns the meta
     * data to save when editing a package. Performs any action required to edit
     * the package on the remote server. Sets Input errors on failure,
     * preventing the package from being edited.
     *
     * @param stdClass $package A stdClass object representing the selected package
     * @param array An array of key/value pairs used to edit the package
     * @return array A numerically indexed array of meta fields to be stored for this package containing:
     *
     *  - key The key for this meta field
     *  - value The value for this key
     *  - encrypted Whether or not this field should be encrypted (default 0, not encrypted)
     * @see Module::getModule()
     * @see Module::getModuleRow()
     */
    public function editPackage($package, array $vars = null)
    {
        $meta = [];
        if (isset($vars['meta']) && is_array($vars['meta'])) {
            // Return all package meta fields
            foreach ($vars['meta'] as $key => $value) {
                $meta[] = [
                    'key' => $key,
                    'value' => $value,
                    'encrypted' => 0
                ];
            }
        }

        return $meta;
    }

    /**
     * Validates input data when attempting to add a package, returns the meta
     * data to save when adding a package. Performs any action required to add
     * the package on the remote server. Sets Input errors on failure,
     * preventing the package from being added.
     *
     * @param array An array of key/value pairs used to add the package
     * @return array A numerically indexed array of meta fields to be stored for this package containing:
     *
     *  - key The key for this meta field
     *  - value The value for this key
     *  - encrypted Whether or not this field should be encrypted (default 0, not encrypted)
     * @see Module::getModule()
     * @see Module::getModuleRow()
     */
    public function addPackage(array $vars = null)
    {
        $meta = [];
        if (isset($vars['meta']) && is_array($vars['meta'])) {
            // Return all package meta fields
            foreach ($vars['meta'] as $key => $value) {
                $meta[] = [
                    'key' => $key,
                    'value' => $value,
                    'encrypted' => 0
                ];
            }
        }

        return $meta;
    }

    /**
     * @param null $vars
     *
     * @return ModuleFields contains all fields used when adding or editing a package,
     * including any javascript that can be executed when the page is rendered with those fields.
     * Any post data submitted will be passed in $vars.
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-getPackageFields($vars=null)
     */
    public function getPackageFields($vars = null): ModuleFields
    {
        Loader::loadHelpers($this, ['Html']);

        $fields = new ModuleFields();

        $types = [
            'domain' => Language::_('OpenProvider.package_fields.type_domain', true),
        ];

        // Set type of package
        $type = $fields->label(
            Language::_('OpenProvider.package_fields.type', true),
            'openprovider_type'
        );
        $type->attach(
            $fields->fieldSelect(
                'meta[type]',
                $types,
                $this->Html->ifSet($vars->meta['type']),
                ['id' => 'openprovider_type']
            )
        );
        $fields->setField($type);

        // Set whether to allow the EPP code to be retrieved
        $epp_code = $fields->label(Language::_('OpenProvider.package_fields.epp_code', true));
        $epp_code->attach(
            $fields->fieldCheckbox(
                'meta[epp_code]',
                '1',
                ($vars->meta['epp_code'] ?? '0') == '1',
                ['id' => 'openprovider_epp_code'],
                $fields->label(
                    Language::_('OpenProvider.package_fields.enable_epp_code', true),
                    'openprovider_epp_code'
                )
            )
        );
        $fields->setField($epp_code);

        // Set nameservers
        for ($i = 1; $i <= 5; $i++) {
            $type = $fields->label(
                Language::_('OpenProvider.nameserver.ns' . $i, true),
                'openprovider_ns' . $i
            );

            $type->attach(
                $fields->fieldText(
                    'meta[ns][]',
                    $this->Html->ifSet($vars->meta['ns'][$i - 1]),
                    ['id' => 'openprovider_ns' . $i]
                )
            );

            $fields->setField($type);
        }

        return $fields;
    }

    /**
     * @param stdClass $package
     * @param array|null $vars
     *
     * @return bool value indicating whether the given input is valid.
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-validateService($package,array$vars=null)
     */
    public function validateService($package, array $vars = null): bool
    {
        $rules = [];
        // Transfers (EPP Code)
        if (isset($vars['transfer']) && ($vars['transfer'] == '1' || $vars['transfer'] == true)) {
            $rule  = [
                'auth' => [
                    'empty' => [
                        'rule'        => ['isEmpty'],
                        'negate'      => true,
                        'message'     => Language::_('OpenProvider.!error.epp.empty', true),
                        'post_format' => 'trim'
                    ]
                ],
            ];
            $rules = array_merge($rules, $rule);
        }

        if (isset($vars['identification_type'])) {
            if ($vars['identification_type'] == 'passport_number') {
                $rule  = [
                    'passport_number' => [
                        'empty' => [
                            'rule'        => ['isEmpty'],
                            'negate'      => true,
                            'message'     => Language::_('OpenProvider.!error.passport_number.empty', true),
                            'post_format' => 'trim',
                        ],
                    ],
                    'passport_series' => [
                        'empty' => [
                            'rule'        => ['isEmpty'],
                            'negate'      => true,
                            'message'     => Language::_('OpenProvider.!error.passport_series.empty', true),
                            'post_format' => 'trim',
                        ]
                    ],
                ];
                $rules = array_merge($rules, $rule);
            }

            if ($vars['identification_type'] == 'company_registration_number') {
                $rule  = [
                    'company_registration_number' => [
                        'empty' => [
                            'rule'        => ['isEmpty'],
                            'negate'      => true,
                            'message'     => Language::_('OpenProvider.!error.passport_number.empty', true),
                            'post_format' => 'trim',
                        ],
                    ],
                ];
                $rules = array_merge($rules, $rule);
                unset($rules['passport_number']);
                unset($rules['passport_series']);
            }
        }

        if (isset($rules) && count($rules) > 0) {
            $this->Input->setRules($rules);
            return $this->Input->validates($vars);
        }

        return true;
    }

    /**
     * @param stdClass $package
     * @param array|null $vars
     * @param null $parent_package
     * @param null $parent_service
     * @param string $status The status of the service being added. Possible values:
     *
     *  - active
     *
     *  - canceled
     *
     *  - pending
     *
     *  - suspended
     *
     * @return array|void contains an array of key=>value fields for each service field and its value,
     * as well as whether the value should be encrypted.
     *
     * @throws Exception
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-addService($package,array$vars=null,$parent_package=null,$parent_service=null,$status=%22pending%22)
     */
    public function addService(
        $package,
        array $vars = null,
        $parent_package = null,
        $parent_service = null,
        $status = 'pending'
    ): ?array {
        // Get the module row used for this service
        $row = $this->getModuleRow();

        $is_service_domain = $package->meta->type == 'domain';
        $use_module        = isset($vars['use_module']) && $vars['use_module'] == 'true';

        if (isset($vars['service_id']) && !empty($vars['service_id'])) {
            $vars = array_merge($vars, $this->getServiceFields($vars['service_id']));
        }

        if ($is_service_domain && isset($vars['domain'])) {
            $splitted_domain_name = $this->splitDomainName($vars['domain']);
            $tld                  = '.' . $splitted_domain_name['extension'];
        }

        // taking configuration fields
        $input_fields = array_merge(
            Configure::get('OpenProvider.domain_fields'),
            (array)Configure::get('OpenProvider.domain_fields' . $tld),
            (array)Configure::get('OpenProvider.nameserver_fields'),
            (array)Configure::get('OpenProvider.transfer_fields'),
            ['years' => true, 'transfer' => $vars['transfer'] ?? 1]
        );

        // if method use module
        if ($use_module) {
            $this->createDomainInOp($row, $vars, $package);
        }

        $meta   = [];
        $fields = array_intersect_key($vars, $input_fields);
        foreach ($fields as $key => $value) {
            $meta[] = [
                'key'       => $key,
                'value'     => $value,
                'encrypted' => 0
            ];
        }

        return $meta;
    }

    /**
     * @param $service_id
     *
     * @return array
     */
    private function getServiceFields($service_id)
    {
        if (!isset($this->Services)) {
            Loader::loadModels($this, ['Services']);
        }

        $service = $this->Services->get($service_id);

        $service_data = [];
        foreach ($service->fields as $field) {
            $service_data[$field->key] = $field->value;
        }

        return $service_data;
    }

    /**
     * @param string $domain_name
     *
     * @return array ['name', 'extension']
     */
    private function splitDomainName($domain_name): array
    {
        $domain_name_array = explode('.', $domain_name);

        return [
            'name'      => trim($domain_name_array[0]),
            'extension' => implode('.', array_slice($domain_name_array, 1)),
        ];
    }

    /**
     * @param $row
     * @param $vars
     * @param $package
     *
     * @throws \Symfony\Component\Serializer\Exception\ExceptionInterface
     */
    private function createDomainInOp($row, $vars, $package)
    {
        $splitted_domain_name = $this->splitDomainName($vars['domain']);

        $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

        if ($package->meta->type == 'domain') {
            $vars['years'] = 1;

            foreach ($package->pricing as $pricing) {
                if ($pricing->id == $vars['pricing_id']) {
                    $vars['years'] = $pricing->term;
                    break;
                }
            }
        }

        $default_nameservers = $package->meta->ns ?? [];

        $name_servers = $this->getNameServersFromVarsOrDefault($vars, $default_nameservers);

        $customer = $this->getCustomerData($vars);

        if (isset($customer['error'])) {
            $this->Input->setErrors([
                'errors' => [
                    $customer['error']
                ]
            ]);

            return;
        }

        $additional_data = $this->getAdditionalData($vars);

        if (!empty($additional_data['customer_extension_additional_data'])) {
            $customer['extension_additional_data'] = [
                [
                    'name' => $splitted_domain_name['extension'],
                    'data' => $additional_data['customer_extension_additional_data'],
                ]
            ];
        }

        // Customer already registered searching
        $search_customer_request = $api->call('searchCustomerRequest', [
            'email_pattern' => $customer['email'],
            'first_name_pattern' => $customer['name']['first_name'],
            'last_name_pattern' => $customer['name']['last_name'],
            'company_name_pattern' => $customer['company_name']
        ]);

        $this->logRequest($api);

        // processing exception during search customer request
        if ($search_customer_request->getCode() != 0) {
            $this->Input->setErrors([
                'errors' => [
                    $search_customer_request->getMessage() . ': ' . $search_customer_request->getCode()
                ]
            ]);

            return;
        }

        $resembling_customers = (array)$search_customer_request->getData()['results'];

        // false if similar customer not exist else handle
        $handle = false;
        $found = false;

        // comparing existed client with resembling customers
        foreach ($resembling_customers as $resembling_customer) {
            // true if similar customer found
            $formatted_customer = $this->getCustomerArrayFromOpCustomer($customer);
            $formatted_resembling_customer = $this->getCustomerArrayFromOpCustomer($resembling_customer);

            if (
                $this->compareTwoCustomerArrays(
                    $formatted_customer,
                    $formatted_resembling_customer,
                    self::FIELDS_TO_COMPARE_CUSTOMERS
                )
            ) {
                $handle = $resembling_customer['handle'];
                $found = true;
                break;
            }
        }

        if (!$handle) {
            // Creating contacts and saving handles to database
            $create_customer_response = $api->call('createCustomerRequest', $customer);
            $this->logRequest($api);

            if (!isset($create_customer_response->getData()['handle'])) {
                $this->Input->setErrors([
                    'errors' => [
                        $create_customer_response->getMessage() . ': ' . $create_customer_response->getCode()
                    ]
                ]);
                return;
            }

            $handle = $create_customer_response->getData()['handle'];
        }

        $domain = [
            'admin_handle'   => $handle,
            'billing_handle' => $handle,
            'owner_handle'   => $handle,
            'tech_handle'    => $handle,
            'domain'         => $splitted_domain_name,
            'period'         => $vars['years'],
            'name_servers'   => $name_servers,
            'autorenew'      => 'off',
        ];

        if (!empty($additional_data['domain_additional_data'])) {
            $domain['additional_data'] = $additional_data['domain_additional_data'];
        }

        // Enable whois privacy via config option
        if (isset($vars['configoptions']['id_protection'])) {
            $domain['is_private_whois_enabled'] = true;
        }

        $api_command = 'createDomainRequest';
        if (isset($vars['auth']) && !empty($vars['auth'])) {
            $domain['auth_code'] = $vars['auth'];
            $api_command = 'transferDomainRequest';
        }

        $domain_response = $api->call($api_command, $domain);

        $this->logRequest($api);

        // if creation domain failed we need to delete customer for it
        if ($domain_response->getCode() != 0 || !isset($domain_response->getData()['id'])) {
            if (!$found) {
                $api->call('deleteCustomerRequest', ['handle' => $handle]);
                $this->logRequest($api);
            }

            $this->Input->setErrors([
                'errors' => [
                    $domain_response->getMessage() . ': ' . $domain_response->getCode()
                ]
            ]);
        }
    }

    /**
     * @param string|null $username
     * @param string|null $password
     * @param bool $test_mode
     *
     * @return OpenProviderApi OpenProvider api client.
     * if username and password are exists, this method configure api, set token and host.
     * if username or password are null, it returns clear api client that require to configure it.
     * if username and password provided but incorrect, it returns clear api client without exceptions.
     * Also this method save token to database, if it not exists or exists but expired.
     *
     * @throws Exception
     */
    private function getApi($username = null, $password = null, $test_mode = true): OpenProviderApi
    {
        $api = new OpenProviderApi();

        $api->getConfig()->setHost($test_mode ? OpenProviderApi::API_CTE_URL : OpenProviderApi::API_URL);

        if (is_null($username) || is_null($password)) {
            return $api;
        }

        $module_id = $this->getModule()->id;

        $user_hash = $this->generateUserHash($username, $password, $test_mode);

        $var_name_token_until_date = 'token_until_date_' . $user_hash;
        $var_name_token = 'token_' . $user_hash;

        $token_until_date = $this->ModuleManager->getMeta($module_id, $var_name_token_until_date);
        $token = $this->ModuleManager->getMeta($module_id, $var_name_token);

        $is_token_until_date_valid = false;

        if (isset($token_until_date->{$var_name_token_until_date}) && $token_until_date->{$var_name_token_until_date}) {
            $is_token_until_date_valid = (
                (new DateTime($token_until_date->{$var_name_token_until_date}))->getTimestamp()
                - (new DateTime())->getTimestamp()) > self::MINIMUM_TOKEN_LIFE_TIME_IN_SECONDS;
        }

        $is_token_exist = isset($token->{$var_name_token}) &&
            $token->{$var_name_token};

        if ($is_token_until_date_valid && $is_token_exist) {
            $api->getConfig()->setToken($token->{$var_name_token});

            return $api;
        }

        $token = $api->call('generateAuthTokenRequest', ['username' => $username, 'password' => $password])
                ->getData()['token'] ?? '';
        $this->logRequest($api);

        if (!$token) {
            return $api;
        }

        $token_until_date = date(
            'Y-m-d H:i:s',
            strtotime(date('Y-m-d H:i:s') . ' +' . self::TOKEN_LIFE_TIME_IN_MINUTES . ' minutes')
        );

        $this->ModuleManager->setMeta($module_id, [
            [
                'key' => $var_name_token_until_date,
                'value' => $token_until_date
            ],
            [
                'key' => $var_name_token,
                'value' => $token,
            ]
        ]);

        $api->getConfig()->setToken($token);

        return $api;
    }

    /**
     * @param string $username
     * @param string $password
     * @param bool $test_mode
     *
     * @return string user hash by a rule
     */
    private function generateUserHash($username, $password, $test_mode): string
    {
        return substr(md5(
            substr($username, 0, 2) .
            substr($password, 0, 2) .
            ($test_mode ? 'on' : 'off')
        ), 0, 5);
    }

    /**
     * @param OpenProviderApi $api
     * @poram array $hidden_fields
     * @throws Exception
     */
    private function logRequest(OpenProviderApi $api, array $hidden_fields = []): void
    {
        $hidden_fields = array_merge($hidden_fields, ['password']);
        $last_request  = $api->getLastRequest();
        $last_response = $api->getLastResponse();

        $request_args = $last_request->getArgs();

        foreach ($request_args as $key => $value) {
            if (in_array($key, $hidden_fields)) {
                $request_args[$key] = '**********';
            }
        }

        $this->log(
            $last_request->getCommand(),
            json_encode($request_args),
            'input',
            true
        );

        $is_success = !$this->isFailedResponse($last_response);
        $this->log(
            $last_request->getCommand(),
            $is_success
                ? json_encode($last_response->getData())
                : "{\"message\": \"{$last_response->getMessage()}\", \"code\": \"{$last_response->getCode()}\"}",
            'output',
            $is_success
        );
    }

    /**
     * @param array $vars
     * @param array $default_name_servers
     *
     * @return array structure [['name' => name_server],]
     */
    private function getNameServersFromVarsOrDefault(array $vars, array $default_name_servers = []): array
    {
        $name_servers = [];
        for ($i = 1; $i < 6; $i++) {
            if (isset($vars['ns' . $i]) && !empty($vars['ns' . $i])) {
                $name_servers[] = [
                    'name' => $vars['ns' . $i]
                ];
            }
        }

        if (empty($name_servers)) {
            foreach ($default_name_servers as $ns) {
                if (empty($ns)) {
                    continue;
                }
                $name_servers[] = [
                    'name' => $ns,
                ];
            }
        }

        return $name_servers;
    }

    /**
     * @param array|null $vars
     *
     * @return array customer data formatted for Openprovider.
     * Array maybe contain error key, this value store an error message and customer data is empty
     */
    private function getCustomerData(?array $vars = null): array
    {
        if (!isset($this->Clients)) {
            Loader::loadModels($this, ['Clients']);
        }
        if (!isset($this->Contacts)) {
            Loader::loadModels($this, ['Contacts']);
        }

        Loader::load(__DIR__ . DS . 'helpers' . DS . 'address_splitter.php');

        $client = $this->Clients->get($vars['client_id']);

        // We cant create domain and contacts without client information
        if (!$client) {
            return [
                'error' => Language::_('OpenProvider.!error.client.not_exist', true)
            ];
        }

        // taking phone number
        $contact_numbers = $this->Contacts->getNumbers($client->contact_id);
        $contact_number  = $contact_numbers[0]->number ?? null;

        if (is_null($contact_number)) {
            return [
                'error' => Language::_('OpenProvider.!error.client.phone_not_exist', true)
            ];
        }

        // processing phone to correct format
        $contact_number = $this->formatPhone($contact_number, $client->country);
        if ($contact_number) {
            $phone = $this->makePhoneArray($contact_number);
        }

        // processing address
        try {
            $contact_full_address     = $client->address1 . ' ' . $client->address2;
            $contact_splitted_address = AddressSplitter::splitAddress($contact_full_address);
            $contact_house_number     = $contact_splitted_address['houseNumberParts']['base'];
            $contact_street           = $contact_splitted_address['streetName'] .
                ' ' . $contact_splitted_address['additionToAddress2'];
        } catch (\Throwable $e) {
            $should_use_full_address =
                strpos($e->getMessage(), ' could not be splitted into street name and house number.') !== false;

            if (!$should_use_full_address) {
                return [
                    'error' => $e->getMessage()
                ];
            }

            $contact_street = $contact_full_address;
        }

        // putting contact data together
        $customer = [
            'company_name' => $client->company ?? null,
            'email'        => $client->email ?? null,
            'vat'          => $client->settings['tax_id'] ?? null,
            'phone'        => $phone ?? $contact_number,
            'name'         => [
                'first_name' => $client->first_name ?? null,
                'last_name'  => $client->last_name ?? null,
                'initials'   => mb_substr($client->first_name, 0, 1) . '.' . mb_substr($client->last_name, 0, 1) ?? null,
            ],
            'address'      => [
                'city'    => $client->city ?? null,
                'country' => $client->country ?? null,
                'zipcode' => $client->zip ?? null,
                'state'   => $client->state ?? null,
                'street'  => $contact_street,
                'number'  => $contact_house_number ?? null,
            ],
        ];

        return $customer;
    }

    /**
     * @param $vars
     *
     * @return array [ 'domain_additional_data', 'customer_extension_additional_data' ]
     */
    private function getAdditionalData($vars)
    {
        $domain_additional_data_keys             = array_keys(DomainAdditionalData::openAPITypes());
        $customer_extension_additional_data_keys = array_keys(CustomerExtensionAdditionalData::openAPITypes());


        $additionalData = [
            'domain_additional_data'             => [],
            'customer_extension_additional_data' => [],
        ];

        foreach ($vars as $key => $value) {
            if (in_array($key, $domain_additional_data_keys)) {
                $additionalData['domain_additional_data'][$key] = $value;
            }

            if (in_array($key, $customer_extension_additional_data_keys)) {
                $additionalData['customer_extension_additional_data'][$key] = $value;
            }
        }

        return $additionalData;
    }

    /**
     * @param stdClass $package
     * @param stdClass $service
     * @param array $vars
     * @param null $parent_package
     * @param null $parent_service
     *
     * @return array|null contains an array of key=>value fields for each service field and its value,
     * as well as whether the value should be encrypted.
     *
     * This method is very similar to addService().
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-editService($package,$service,array$vars=array(),$parent_package=null,$parent_service=null)
     */
    public function editService(
        $package,
        $service,
        array $vars = [],
        $parent_package = null,
        $parent_service = null
    ): ?array {
        // Handle whois privacy via config option
        $use_module = isset($vars['use_module']) && $vars['use_module'] == 'true';
        $id_protection = $this->featureServiceEnabled('id_protection', $service);
        $enable_id_protection = isset($vars['configoptions']['id_protection']);

        if ($use_module && $id_protection != $enable_id_protection) {
            $op_domain = $this->getOpDomain($service);

            if ($op_domain) {
                $row = $this->getModuleRow($service->module_row_id);
                $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

                $private_whois_response = $this->setPrivateWhois($op_domain['id'], $enable_id_protection, $api);

                if ($private_whois_response->getCode() != 0) {
                    $this->assignError($private_whois_response->getMessage());
                }
            }
        }

        return parent::editService($package, $service, $vars, $parent_package, $parent_service);
    }

    /**
     * Cancels the service on the remote server. Sets Input errors on failure,
     * preventing the service from being canceled.
     */
    public function cancelService($package, $service, $parent_package = null, $parent_service = null)
    {
        $row = $this->getModuleRow($service->module_row_id);
        $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

        $op_domain = $this->getOpDomain($service, null, $api);
        if (!$op_domain) {
            return false;
        }

        // Turning auto-renew off is the whole cancellation, so a failure here must block it
        $response = $this->disableOpAutorenew($api, $op_domain);
        if ($response && $response->getCode() != 0) {
            $this->assignError($response->getMessage());
        }

        return;
    }

    /**
     * Renews the domain on the remote server for the service's term. Sets Input errors on failure,
     * preventing the service from renewing.
     */
    public function renewService($package, $service, $parent_package = null, $parent_service = null)
    {
        $row = $this->getModuleRow($service->module_row_id);
        $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

        $op_domain = $this->getOpDomain($service, null, $api);
        if (!$op_domain) {
            return;
        }

        // Get the date the client has paid through, which may still be a pending service change
        // from a paid invoice (pending changes for unpaid invoices do not reflect what the client has paid for)
        Loader::loadModels($this, ['ServiceChanges']);
        $date_renews = $service->date_renews;
        foreach ($this->ServiceChanges->getAll('pending', $service->id) as $service_change) {
            if (isset($service_change->data->date_renews) && !empty($service_change->invoice->date_closed)) {
                $date_renews = $service_change->data->date_renews;
                break;
            }
        }

        // Skip the renewal if the domain is already registered through that date, e.g. auto-renewed by Openprovider,
        // and turn auto-renew off so the next renewal is handled by the module
        $op_expiration = $this->toOpDate($op_domain['expiration_date'] ?? null);
        $paid_through = date('Y-m-d', strtotime($date_renews));
        if ($op_expiration !== null && $op_expiration >= $paid_through) {
            $this->disableOpAutorenew($api, $op_domain);

            return;
        }

        // Only renew for the years not already covered at Openprovider, so a domain Openprovider has
        // partially auto-renewed is not renewed past what the client paid for, and a multi-cycle renewal
        // is registered through everything the client paid for
        $term =$service->package_pricing->period == 'year' ? (int) $service->package_pricing->term : 1;
        if (!$this->renewOpDomain($api, $op_domain, $this->getRenewalPeriod($op_expiration, $paid_through, $term))) {
            return;
        }

        // Turn auto-renew off so the domain is only renewed when the client pays. Domains registered before
        // this module handled renewals may still be set to Openprovider's default
        $this->disableOpAutorenew($api, $op_domain);
    }

    /**
     * Renew a domain through the registrar
     *
     * @param string $domain The domain to renew
     * @param int $module_row_id The ID of the module row to fetch for the current module
     * @param array $vars A list of vars to submit with the renew request
     *
     *  - qty The number of years to renew for (default 1)
     * @return bool True if the domain was successfully renewed, false otherwise
     */
    public function renewDomain($domain, $module_row_id = null, array $vars = [])
    {
        $row = $this->getModuleRow($module_row_id);
        $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

        $op_domain = $this->findOpDomain($api, $domain);
        if (!$op_domain) {
            return false;
        }

        if (!$this->renewOpDomain($api, $op_domain, max(1, (int) ($vars['qty'] ?? $vars['years'] ?? 1)))) {
            return false;
        }

        $this->disableOpAutorenew($api, $op_domain);

        return true;
    }

    /**
     * Renews the given Openprovider domain for a number of years. Sets an Input error on failure
     *
     * @param OpenProviderApi $api The API client to use
     * @param array $op_domain The Openprovider domain data, as returned by getOpDomain()
     * @param int $period The number of years to renew for
     * @return bool True if the domain was renewed, false otherwise
     */
    private function renewOpDomain(OpenProviderApi $api, array $op_domain, int $period): bool
    {
        $response = $api->call('renewDomainRequest', ['id' => $op_domain['id'], 'period' => $period]);
        $this->logRequest($api);

        if ($response->getCode() != 0) {
            $this->assignError($response->getMessage());

            return false;
        }

        return true;
    }

    /**
     * Gets the number of years to renew a domain for so that it is registered through the paid-through date
     *
     * @param string|null $op_expiration The domain's current expiration date at Openprovider (Y-m-d), if known
     * @param string $paid_through The date the client has paid through (Y-m-d)
     * @param int $term The pricing term in years, used when the Openprovider expiration is unknown
     * @return int The number of years to renew for, at least 1
     */
    private function getRenewalPeriod(?string $op_expiration, string $paid_through, int $term): int
    {
        if ($op_expiration === null) {
            return max(1, $term);
        }

        // Round the gap to the nearest whole year. Registrar renewals are whole years, so anything short of a
        // half year is drift between Blesta's renew date and Openprovider's expiration (e.g. 11/29 vs 12/1
        // from an admin edit or the renewal-days-before-expiration offset), not a year the client paid for.
        // The gap is not capped at the term: a renewal invoice for several cycles moves the paid-through date
        // out by that many terms, and the domain must be registered through all of them
        $gap = (new DateTime($op_expiration))->diff(new DateTime($paid_through));
        $years = $gap->invert ? 0 : (int) round($gap->days / 365.25);

        return max(1, $years);
    }

    /**
     * Formats an Openprovider date as Y-m-d, or null if it is missing or unparseable
     *
     * @param string|null $date The date as returned by Openprovider
     * @return string|null The date as Y-m-d, or null
     */
    private function toOpDate(?string $date): ?string
    {
        $timestamp = empty($date) ? false : strtotime($date);

        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }

    /**
     * Turns off Openprovider auto-renew for the given domain, if it is not already off. Does not set
     * Input errors; a failure is written to the module and application logs and callers decide whether
     * it should block the current action
     *
     * @param OpenProviderApi $api The API client to use
     * @param array $op_domain The Openprovider domain data, as returned by getOpDomain()
     * @return Response|null The API response, or null if auto-renew was already off
     */
    private function disableOpAutorenew(OpenProviderApi $api, array $op_domain): ?Response
    {
        if (($op_domain['autorenew'] ?? null) === 'off') {
            return null;
        }

        $response = $api->call('modifyDomainRequest', ['id' => $op_domain['id'], 'autorenew' => 'off']);
        $this->logRequest($api);

        if ($response->getCode() != 0) {
            // Left on, Openprovider will renew the domain itself next cycle and the module will skip its own
            // renewal, so make the failure visible even when it does not block the caller
            $domain_name = trim(
                ($op_domain['domain']['name'] ?? '') . '.' . ($op_domain['domain']['extension'] ?? ''),
                '.'
            );
            $this->getFromContainer('logger')->error(sprintf(
                'Openprovider: failed to turn off auto-renew for domain %s (ID %s): %s',
                $domain_name !== '' ? $domain_name : 'unknown',
                $op_domain['id'] ?? 'unknown',
                $response->getMessage()
            ));
        }

        return $response;
    }

    /**
     * Looks up the Openprovider domain for the given service. Sets an Input error if the service has no
     * domain name or the domain cannot be found
     *
     * @param stdClass $service The service whose domain to look up
     * @param string|null $view The current view (admin or client), used to pick the not-found message
     * @param OpenProviderApi|null $api An API client to reuse; one is built from the service's module row if omitted
     * @return array|false The Openprovider domain data, or false if not found
     */
    private function getOpDomain($service, $view = null, ?OpenProviderApi $api = null)
    {
        $domain_name = $this->getServiceDomain($service);

        if (empty($domain_name)) {
            $this->assignError(Language::_('OpenProvider.!error.domain.name_undefined', true));

            return false;
        }

        if ($api === null) {
            $row = $this->getModuleRow($service->module_row_id);
            $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');
        }

        return $this->findOpDomain($api, $domain_name, $view);
    }

    /**
     * Looks up a domain at Openprovider by name. Sets an Input error if it cannot be found
     *
     * @param OpenProviderApi $api The API client to use
     * @param string $domain_name The domain name to look up
     * @param string|null $view The current view (admin or client), used to pick the not-found message
     * @return array|false The Openprovider domain data, or false if not found
     */
    private function findOpDomain(OpenProviderApi $api, string $domain_name, $view = null)
    {
        $domain_response = $api->call('searchDomainRequest', [
            'full_name' => $domain_name
        ]);
        $this->logRequest($api);

        $domain_request_failed = $domain_response->getCode() != 0;

        if ($domain_request_failed) {
            $this->assignError($domain_response->getMessage());

            return false;
        }

        if ($this->checkIfDomainDoesNotExistInSearchDomainResponse($domain_response)) {
            $this->assignError($this->isPageOnClientSide($view ?? 'admin')
                ? Language::_('OpenProvider.!error.domain.contact_support', true)
                : Language::_('OpenProvider.!error.domain.not_exist', true));

            return false;
        }

        return $domain_response->getData()['results'][0];
    }

    /**
     * Gets the domain registration date
     *
     * @param stdClass $service The service belonging to the domain to lookup
     * @param string $format The format to return the registration date in
     * @return string The domain registration date in UTC time in the given format
     * @see Services::get()
     */
    public function getRegistrationDate($service, $format = 'Y-m-d H:i:s')
    {
        $domain = $this->getOpDomain($service);
        if (!$domain) {
            return false;
        }

        return date($format, strtotime($domain['order_date']));
    }

    /**
     * The getExpirationDate() method is called by the Domain Manager plugin to synchronize the expiration date of the domain with the renewal date of the service.
     *
     * @param $service
     * @param string $format
     *
     * @return false|string
     */
    public function getExpirationDate($service, $format = 'Y-m-d H:i:s')
    {
        $domain = $this->getOpDomain($service);
        if (!$domain) {
            return false;
        }

        return date($format, strtotime($domain['expiration_date']));
    }

    /**
     * Returns all tabs to display to a admin when managing a service whose
     * package uses this module
     *
     * @param stdClass $service A stdClass object representing the service
     * @return array An array of tabs in the format of method => title.
     *  Example: array('methodName' => "Title", 'methodName2' => "Title2")
     */
    public function getAdminServiceTabs($service): array
    {
        Loader::loadModels($this, ['Packages']);

        $package = $this->Packages->get($service->package_id ?? $service->package->id);

        if ($package->meta->type == 'domain') {
            $tabs = [
                'tabNameservers' => Language::_('OpenProvider.tab_nameservers.title', true),
                'tabDomainContacts' => Language::_('OpenProvider.tab_domain_contacts.title', true),
                'tabDns'            => Language::_('OpenProvider.tab_dns.title', true),
                'tabSettings'       => Language::_('OpenProvider.tab_settings.title', true),
            ];

            // Check if DNS Management is enabled
            if (!$this->featureServiceEnabled('dns_management', $service)) {
                unset($tabs['tabDns']);
            }

            return $tabs;
        }

        return [];
    }

    /**
     * Returns all tabs to display to a client when managing a service whose
     * package uses this module
     *
     * @param stdClass $service A stdClass object representing the service
     * @return array An array of tabs in the format of method => title.
     *  Example: array('methodName' => "Title", 'methodName2' => "Title2")
     */
    public function getClientServiceTabs($service): array
    {
        Loader::loadModels($this, ['Packages']);

        $package = $this->Packages->get($service->package_id ?? $service->package->id);

        if ($package->meta->type == 'domain') {
            $tabs = [
                'tabClientNameservers'    => Language::_('OpenProvider.tab_nameservers.title', true),
                'tabClientDomainContacts' => Language::_('OpenProvider.tab_domain_contacts.title', true),
                'tabClientDns'            => Language::_('OpenProvider.tab_dns.title', true),
                'tabClientSettings'       => Language::_('OpenProvider.tab_settings.title', true),
            ];

            // Check if DNS Management is enabled
            if (!$this->featureServiceEnabled('dns_management', $service)) {
                unset($tabs['tabClientDns']);
            }

            return $tabs;
        }

        return [];
    }

    /**
     * Checks if a feature is enabled for a given service
     *
     * @param string $feature The name of the feature to check if it's enabled (e.g. id_protection)
     * @param stdClass $service An object representing the service
     *
     * @return bool True if the feature is enabled, false otherwise
     */
    private function featureServiceEnabled($feature, $service): bool
    {
        foreach (($service->options ?? []) as $option) {
            if ($option->option_name == $feature) {
                return true;
            }
        }

        return false;
    }

    /**
     *  Admin nameservers
     *
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    public function tabNameservers($package, $service, array $get = null, array $post = null, array $files = null)
    {
        return $this->manageNameservers('tab_nameservers', $package, $service, $get, $post, $files);
    }

    /**
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    public function tabClientNameservers($package, $service, array $get = null, array $post = null, array $files = null)
    {
        return $this->manageNameservers('tab_client_nameservers', $package, $service, $get, $post, $files);
    }

    /**
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    public function tabDomainContacts(
        $package,
        $service,
        array $get = null,
        array $post = null,
        array $files = null
    ) {
        return $this->manageDomainContacts('tab_domain_contacts', $package, $service, $get, $post, $files);
    }

    /**
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    public function tabClientDomainContacts(
        $package,
        $service,
        array $get = null,
        array $post = null,
        array $files = null
    ) {
        return $this->manageDomainContacts('tab_client_domain_contacts', $package, $service, $get, $post, $files);
    }

    /**
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    public function tabDns(
        $package,
        $service,
        ?array $get = null,
        ?array $post = null,
        ?array $files = null
    ) {
        return $this->manageDns('tab_dns', $package, $service, $get, $post, $files);
    }

    /**
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    public function tabClientDns(
        $package,
        $service,
        ?array $get = null,
        ?array $post = null,
        ?array $files = null
    ) {
        return $this->manageDns('tab_client_dns', $package, $service, $get, $post, $files);
    }

    /**
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    public function tabSettings(
        $package,
        $service,
        array $get = null,
        array $post = null,
        array $files = null
    ) {
        return $this->manageSettings('tab_settings', $package, $service, $get, $post, $files);
    }

    /**
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    public function tabClientSettings(
        $package,
        $service,
        array $get = null,
        array $post = null,
        array $files = null
    ) {
        return $this->manageSettings('tab_client_settings', $package, $service, $get, $post, $files);
    }

    /**
     * Checks if page is rendered on client side.
     *
     * @param string $view_name
     *
     * @return bool
     */
    private function isPageOnClientSide(string $view_name): bool
    {
        return strpos($view_name, 'client') !== false;
    }

    /**
     * @poram string $view view's name
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    private function manageNameservers(
        $view,
        $package,
        $service,
        array $get = null,
        array $post = null,
        array $files = null
    ) {
        if (!$this->checkIfServiceStatusIssetAndActive($service)) {
            $this->assignError(
                Language::_('OpenProvider.!error.service.domain.status_not_active_in_blesta', true)
            );

            return false;
        }


        $this->view = new View($view, 'default');
        $this->view->setDefaultView($this->default_module_view_path);

        // Load the helpers required for this view
        Loader::loadHelpers($this, ['Form', 'Html']);

        $row = $this->getModuleRow($package->module_row);
        $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

        // Set any specific data for this tab
        $vars = new stdClass();

        $op_domain = $this->getOpDomain($service, $view);
        if (!$op_domain) {
            return false;
        }

        if (!empty($post)) {
            $vars = (object) $post;

            $response = $this->modifyNameServersInOpenProvider($api, $op_domain['id'], $post['ns']);

            if ($response->getCode() != 0) {
                $this->assignError($response->getMessage());

                return $this->render($vars);
            }
            $this->logRequest($api);
        } else {
            $vars->ns = array_map(function ($name_server) {
                return $name_server['name'];
            }, $op_domain['name_servers']);
        }

        return $this->render($vars);
    }

    /**
     * @param string $view view's name
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    private function manageDomainContacts(
        $view,
        $package,
        $service,
        array $get = null,
        array $post = null,
        array $files = null
    ) {
        if (!$this->checkIfServiceStatusIssetAndActive($service)) {
            $this->assignError(
                Language::_('OpenProvider.!error.service.domain.status_not_active_in_blesta', true)
            );

            return false;
        }

        $this->view = new View($view, 'default');
        $this->view->setDefaultView($this->default_module_view_path);

        // Load the helpers required for this view
        Loader::loadHelpers($this, ['Form', 'Html']);

        $vars = new stdClass();

        $row = $this->getModuleRow($package->module_row);
        $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

        // Getting domain contacts from openprovider
        $op_domain = $this->getOpDomain($service, $view);
        if (!$op_domain) {
            return false;
        }

        $handles = [
            'owner'   => $op_domain['owner_handle'] ?? '',
            'admin'   => $op_domain['admin_handle'] ?? '',
            'tech'    => $op_domain['tech_handle'] ?? '',
            'billing' => $op_domain['billing_handle'] ?? '',
        ];

        // Load customers from Openprovider
        $op_customers = [];
        foreach ($handles as $key => $handle) {
            if (empty($handle)) {
                unset($handles[$key]);
                continue;
            }

            if (in_array($handle, array_keys($op_customers))) {
                $op_customers[$handle]['type'][] = $key;
                continue;
            }

            $customer_request = $api->call('retrieveCustomerRequest', [
                'handle' => $handle,
            ]);

            $this->logRequest($api);

            if ($customer_request->getCode() != 0 || !$customer_request->getData()) {
                continue;
            }

            $op_customer = $customer_request->getData();

            $op_customers[$handle] = [
                'type'    => [$key],
                'contact' => $this->getCustomerArrayFromOpCustomer($op_customer),
            ];
        }

        // Make structure like [contact_type => data]
        $domain_contacts_from_op = [];
        foreach ($op_customers as $op_customer) {
            foreach ($op_customer['type'] as $type) {
                $domain_contacts_from_op[$type] = $op_customer['contact'];
            }
        }

        if (!empty($post)) {
            // preparing array fields to format [contact_type => data]
            $domain_contacts_from_post = [];

            foreach ($handles as $key => $value) {
                $domain_contacts_from_post[$key] = array_filter($post, function ($post_key) use ($key) {
                    return strpos($post_key, $key) !== false;
                }, ARRAY_FILTER_USE_KEY);

                foreach ($domain_contacts_from_post[$key] as $key_contact => $value_contact) {
                    $domain_contacts_from_post[$key][substr(
                        $key_contact,
                        strpos($key_contact, $key) + strlen($key) + 1
                    )] = $value_contact;
                    unset($domain_contacts_from_post[$key][$key_contact]);
                }
            }

            $result = $this->createOrReuseDomainContactsInOp(
                $api,
                $op_domain['id'],
                $handles,
                $domain_contacts_from_op,
                $domain_contacts_from_post
            );

            if ($result != 'success') {
                $this->assignError($result);
            } else {
                $domain_contacts_from_op = $domain_contacts_from_post;
            }
        }

        $vars->domain_contacts = $domain_contacts_from_op;

        return $this->render($vars);
    }

    /**
     * @param string $view view's name
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    private function manageDns(
        $view,
        $package,
        $service,
        ?array $get = null,
        ?array $post = null,
        ?array $files = null
    ) {
        if (!$this->checkIfServiceStatusIssetAndActive($service)) {
            $this->assignError(
                Language::_('OpenProvider.!error.service.domain.status_not_active_in_blesta', true)
            );

            return false;
        }

        $this->view = new View($view, 'default');
        $this->view->setDefaultView($this->default_module_view_path);

        // Load the helpers required for this view
        Loader::loadHelpers($this, ['Form', 'Html']);

        $vars = new stdClass();

        $domain_name = $this->getServiceDomain($service);
        if (empty($domain_name)) {
            $this->assignError(Language::_('OpenProvider.!error.domain.name_undefined', true));

            return false;
        }

        $row = $this->getModuleRow($service->module_row_id ?? $package->module_row);
        $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

        // Records only take effect when the domain delegates to Openprovider's name servers
        $op_domain = $this->getOpDomain($service, $view);
        if (!$op_domain) {
            return false;
        }

        $nameservers = array_map(function ($name_server) {
            return trim($name_server['name'] ?? '');
        }, $op_domain['name_servers'] ?? []);

        $not_found_codes = Configure::get('OpenProvider.dns_zone_not_found_codes') ?? [];

        // Clients may not touch the records that hold the zone together (NS, SOA); staff may
        $record_types = Configure::get('OpenProvider.dns_record_types') ?? [];
        $protected_types = $this->isPageOnClientSide($view)
            ? (Configure::get('OpenProvider.dns_protected_record_types') ?? [])
            : [];
        $record_types = array_diff_key($record_types, array_flip($protected_types));

        if ($post && isset($post['action'])) {
            $operation = $post['action'] == 'delete' ? 'remove' : 'add';
            $error_key = $operation == 'remove' ? 'record_delete_failed' : 'record_add_failed';

            if ($this->validateDnsRecord($post, $operation, $record_types, $protected_types)) {
                $record = $this->getDnsRecordFromPost($post, $domain_name);

                $response = $api->call('modifyZoneDnsRequest', [
                    'name'    => $domain_name,
                    'records' => [
                        $operation => [$record],
                    ],
                ]);
                $this->logRequest($api);

                // Openprovider requires at least one record to create a zone, so the first
                // record added to a domain without a zone creates the zone
                if (
                    $operation == 'add'
                    && $this->isFailedResponse($response)
                    && in_array($response->getCode(), $not_found_codes)
                ) {
                    $response = $api->call('createZoneDnsRequest', [
                        'domain'  => $this->splitDomainName($domain_name),
                        'type'    => 'master',
                        'records' => [$record],
                    ]);
                    $this->logRequest($api);
                    $error_key = 'zone_create_failed';
                }

                // The raw registrar error is kept in the module log; users get a generic message
                if ($this->isFailedResponse($response)) {
                    $this->assignError($this->getDnsErrorMessage($error_key, $view));
                }
            }

            // Keep what the user typed in the "add" form when adding failed; a failed delete
            // must not fill the form with the record that was being deleted
            if ($operation == 'add' && $this->Input->errors()) {
                $vars = (object) $post;
            }
        }

        $zone_response = $api->call('retrieveZoneDnsRequest', [
            'name'         => $domain_name,
            'with_records' => true,
            'with_history' => false,
        ]);
        $this->logRequest($api);

        $zone_exists = false;
        $zone_error = false;
        $records = [];

        if ($this->isFailedResponse($zone_response)) {
            // Only a "zone not found" reply means the domain has no zone; any other
            // failure (bad credentials, outage, timeout) must not be reported as a missing zone
            if (!in_array($zone_response->getCode(), $not_found_codes)) {
                $zone_error = true;
                $this->assignError($this->getDnsErrorMessage('zone_retrieve_failed', $view));
            }
        } else {
            $zone_exists = true;
            $records = $zone_response->getData()['records'] ?? [];
        }

        $this->view->set('domain', $domain_name);
        $this->view->set('zone_exists', $zone_exists);
        $this->view->set('zone_error', $zone_error);
        $this->view->set('records', $records);
        $this->view->set('record_types', $record_types);
        $this->view->set('protected_types', $protected_types);
        $this->view->set('nameservers', $nameservers);
        $this->view->set('uses_op_nameservers', $this->usesOpenproviderNameservers($nameservers));

        return $this->render($vars);
    }

    /**
     * Checks whether an API response represents a failure
     *
     * Transport failures (timeouts, TLS errors) are returned with code 0 and only
     * the exception message set, so the code alone cannot be trusted
     *
     * @param Response $response the API response
     *
     * @return bool true if the request failed
     */
    private function isFailedResponse(Response $response): bool
    {
        return $response->getCode() != 0 || $response->getMessage() != '';
    }

    /**
     * Checks whether every given name server belongs to Openprovider
     *
     * @param array $nameservers the domain's current name server host names
     *
     * @return bool true if the domain delegates to Openprovider's name servers only
     */
    private function usesOpenproviderNameservers(array $nameservers): bool
    {
        $suffixes = Configure::get('OpenProvider.dns_nameserver_suffixes') ?? [];

        if (empty($nameservers)) {
            return false;
        }

        foreach ($nameservers as $nameserver) {
            $nameserver = strtolower(rtrim(trim($nameserver), '.'));
            $is_openprovider = false;

            foreach ($suffixes as $suffix) {
                if (substr($nameserver, -strlen('.' . $suffix)) == '.' . $suffix) {
                    $is_openprovider = true;
                    break;
                }
            }

            if (!$is_openprovider) {
                return false;
            }
        }

        return true;
    }

    /**
     * Builds the user-facing message for a failed DNS operation
     *
     * Staff are additionally pointed at the module log, which holds the raw registrar error
     *
     * @param string $key the language key suffix under OpenProvider.!error.dns
     * @param string $view the view being rendered ('tab_dns' for staff, 'tab_client_dns' for clients)
     *
     * @return string the message
     */
    private function getDnsErrorMessage(string $key, string $view): string
    {
        $message = Language::_('OpenProvider.!error.dns.' . $key, true);

        if ($view == 'tab_dns') {
            $message .= ' ' . Language::_('OpenProvider.!error.dns.see_module_log', true);
        }

        return $message;
    }

    /**
     * Validates the DNS record submitted from the DNS tab. Sets Input errors on failure
     *
     * @param array $post form data containing the record name, type, value, ttl and priority
     * @param string $operation 'add' or 'remove'
     * @param array $record_types the record types the user may add, keyed by type
     * @param array $protected_types the record types the user may neither add nor remove
     *
     * @return bool true if the record is valid
     */
    private function validateDnsRecord(
        array &$post,
        string $operation,
        array $record_types,
        array $protected_types
    ): bool {
        $this->Input->setRules($this->getDnsRecordRules($post, $operation, $record_types, $protected_types));

        return $this->Input->validates($post);
    }

    /**
     * Builds the Input rules for a DNS record submitted from the DNS tab
     *
     * A removal only checks the type, because the other values are those of the existing record
     * as the registrar returned them. An addition checks every field locally, so the user gets a
     * specific message instead of the registrar's generic rejection
     *
     * @param array $post form data containing the record name, type, value, ttl and priority
     * @param string $operation 'add' or 'remove'
     * @param array $record_types the record types the user may add, keyed by type
     * @param array $protected_types the record types the user may neither add nor remove
     *
     * @return array the Input rules
     */
    private function getDnsRecordRules(
        array $post,
        string $operation,
        array $record_types,
        array $protected_types
    ): array {
        $rules = [
            'type' => [
                'protected' => [
                    'rule'    => ['in_array', $protected_types],
                    'negate'  => true,
                    'message' => Language::_('OpenProvider.!error.dns.type.protected', true),
                    'last'    => true,
                ],
            ],
        ];

        if ($operation == 'remove') {
            return $rules;
        }

        $priority_types = Configure::get('OpenProvider.dns_priority_record_types') ?? [];

        $rules['type']['valid'] = [
            'rule'    => ['in_array', array_keys($record_types)],
            'message' => Language::_('OpenProvider.!error.dns.type.valid', true),
        ];
        // Fields may be absent from a hand-made request, so every rule copes with null
        $rules['name'] = [
            'format' => [
                'rule'    => function ($name) {
                    return preg_match('/^[a-z0-9_.\-*@]*$/i', trim((string) $name)) === 1;
                },
                'message' => Language::_('OpenProvider.!error.dns.name.format', true),
            ],
        ];
        $rules['value'] = [
            'empty' => [
                'rule'    => function ($value) {
                    return trim((string) $value) !== '';
                },
                'message' => Language::_('OpenProvider.!error.dns.value.empty', true),
            ],
        ];
        $rules['ttl'] = [
            'format' => [
                // A blank TTL falls back to the default
                'rule'    => function ($ttl) {
                    $ttl = trim((string) $ttl);

                    return $ttl === '' || (ctype_digit($ttl) && (int) $ttl >= 60);
                },
                'message' => Language::_('OpenProvider.!error.dns.ttl.format', true),
            ],
        ];
        $rules['prio'] = [
            'empty' => [
                'rule'    => function ($prio) use ($post, $priority_types) {
                    return trim((string) $prio) !== '' || !in_array($post['type'] ?? '', $priority_types);
                },
                'message' => Language::_('OpenProvider.!error.dns.prio.empty', true),
            ],
            'format' => [
                'rule'    => function ($prio) {
                    $prio = trim((string) $prio);

                    return $prio === '' || (ctype_digit($prio) && (int) $prio <= 65535);
                },
                'message' => Language::_('OpenProvider.!error.dns.prio.format', true),
            ],
        ];

        return $rules;
    }

    /**
     * Builds a DNS record, as expected by OpenProvider, from the given form data
     *
     * @param array $post form data containing the record name, type, value, ttl and priority
     * @param string $domain_name the domain the record belongs to
     *
     * @return array ['name', 'type', 'value', 'ttl', 'prio']
     */
    private function getDnsRecordFromPost(array $post, string $domain_name): array
    {
        $name = strtolower(rtrim(trim($post['name'] ?? ''), '.'));
        $domain_name = strtolower($domain_name);

        // OpenProvider expects record names relative to the zone ("www", or "" for the
        // domain itself) but returns them fully qualified, so strip the domain when present.
        // Records come back in punycode, so an IDN domain has to be matched in both forms.
        $suffixes = array_unique([$domain_name, IdnEncoder::encode($domain_name)]);

        if ($name == '@' || in_array($name, $suffixes)) {
            $name = '';
        } else {
            foreach ($suffixes as $suffix) {
                if (substr($name, -strlen('.' . $suffix)) == '.' . $suffix) {
                    $name = substr($name, 0, -strlen('.' . $suffix));
                    break;
                }
            }
        }

        // Fall back to the default TTL when the field is left blank
        $ttl = trim($post['ttl'] ?? '');

        $record = [
            'name'  => $name,
            'type'  => $post['type'] ?? '',
            'value' => trim($post['value'] ?? ''),
            'ttl'   => $ttl === '' ? 3600 : (int) $ttl,
        ];

        // A priority of 0 is valid for MX/SRV records, so only skip it when blank
        $prio = trim($post['prio'] ?? '');
        if ($prio !== '') {
            $record['prio'] = (int) $prio;
        }

        return $record;
    }

    /**
     * @param string $view view's name
     * @param stdClass $package package row from database
     * @param stdClass $service service row from database
     * @param array|null $get if not null, method get data for this page NOT USED IN THIS METHOD
     * @param array|null $post if not null, method update data loaded from form on this page
     * @param array|null $files NOT USED IN THIS METHOD
     *
     * @return string|bool HTML generated by the view or FALSE if something went wrong
     */
    private function manageSettings(
        $view,
        $package,
        $service,
        array $get = null,
        array $post = null,
        array $files = null
    ) {
        if (!$this->checkIfServiceStatusIssetAndActive($service)) {
            $this->assignError(
                Language::_('OpenProvider.!error.service.domain.status_not_active_in_blesta', true)
            );

            return false;
        }

        $this->view = new View($view, 'default');
        $this->view->setDefaultView($this->default_module_view_path);

        // Load the helpers required for this view
        Loader::loadHelpers($this, ['Form', 'Html']);

        $vars = new stdClass();

        $row = $this->getModuleRow($package->module_row);
        $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

        $op_domain = $this->getOpDomain($service, $view);
        if (!$op_domain) {
            return false;
        }

        // Determine if this service has access to epp_code and id_protection
        $epp_code = $package->meta->epp_code ?? '0';
        $id_protection = $this->featureServiceEnabled('id_protection', $service);

        if ($epp_code && isset($op_domain['auth_code']) && $op_domain['auth_code']) {
            $vars->epp = $op_domain['auth_code'];
        }

        $vars->is_locked = isset($op_domain['is_locked']) && $op_domain['is_locked'] ? 'true' : 'false';
        $vars->is_private_whois_enabled = isset($op_domain['is_private_whois_enabled'])
            && $op_domain['is_private_whois_enabled'] ? 'true' : 'false';

        // ID protection is billed through the service's configurable option, so the registrar
        // follows that option rather than a switch on this tab. A domain that is paid for
        // ID protection but lacks it at the registrar is brought back in line here
        if ($id_protection && $vars->is_private_whois_enabled == 'false') {
            $sync_private_whois_response = $this->setPrivateWhois($op_domain['id'], true, $api);

            if ($sync_private_whois_response->getCode() != 0) {
                $this->assignError($sync_private_whois_response->getMessage());
            } else {
                $vars->is_private_whois_enabled = 'true';
            }
        }

        if ($post) {
            if ($epp_code && isset($post['generate-new-epp']) && $post['generate-new-epp'] == 'true') {
                $reset_auth_code_response = $api->call('resetAuthCodeDomainRequest', [
                    'id' => $op_domain['id'],
                ]);
                $this->logRequest($api);

                if ($reset_auth_code_response->getCode() != 0) {
                    $this->assignError($reset_auth_code_response->getMessage());
                } else {
                    $vars->epp = $reset_auth_code_response->getData()['auth_code'];
                }
            }

            if (isset($post['lock']) && !empty($post['lock'])) {
                $domain_transfer_lock = isset($post['lock']) && $post['lock'] == 'true';

                $update_is_locked_domain_response = $api->call('modifyDomainRequest', [
                    'id' => $op_domain['id'],
                    'is_locked' => $domain_transfer_lock,
                ]);
                $this->logRequest($api);

                if ($update_is_locked_domain_response->getCode() != 0) {
                    $this->assignError($update_is_locked_domain_response->getMessage());
                } else {
                    $vars->is_locked = isset($domain_transfer_lock) && $domain_transfer_lock ? 'true' : 'false';
                }
            }
        }

        $this->view->set('id_protection', $id_protection);

        return $this->render($vars);
    }

    /**
     * Enables or disables WHOIS privacy for the given domain
     *
     * @param int $op_domain_id the OpenProvider domain id
     * @param bool $enabled whether WHOIS privacy should be enabled
     * @param OpenProviderApi $api
     *
     * @return Response
     */
    private function setPrivateWhois(int $op_domain_id, bool $enabled, OpenProviderApi $api): Response
    {
        $response = $api->call('modifyDomainRequest', [
            'id' => $op_domain_id,
            'is_private_whois_enabled' => $enabled,
        ]);
        $this->logRequest($api);

        return $response;
    }

    /**
     * Assign error message to view.
     * $this->Input should be initialized for this method to be executed correctly.
     *
     * @param string $message
     */
    private function assignError(string $message): void
    {
        $this->Input->setErrors([
            'errors' => [
                $message,
            ]
        ]);
    }

    /**
     * Render template and return results as a string.
     * $this->view should be initialized and template should be configured before you can execute this method.
     *
     * @param object|null $vars
     *
     * @return string HTML string from template
     *
     * @throws Exception
     */
    private function render($vars = null): string
    {
        if (!is_null($vars)) {
            $this->view->set('vars', $vars);
        }

        return $this->view->fetch();
    }

    /**
     * Modify domain's name servers
     *
     * @param OpenProviderApi $api
     * @param int $op_domain_id
     * @param array $name_servers ['name_server1', 'name_server2'...]
     *
     * @return Response
     */
    private function modifyNameServersInOpenProvider(
        OpenProviderApi $api,
        int $op_domain_id,
        array $name_servers
    ): Response {
        $args['id'] = $op_domain_id;

        foreach ($name_servers as $ns) {
            if (empty($ns)) {
                continue;
            }

            $args['name_servers'][] = [
                'name' => $ns
            ];
        }

        return $api->call('modifyDomainRequest', $args);
    }

    /**
     * Get domain info from OpenProvider
     *
     * @param OpenProviderApi $api
     * @param int $op_domain_id
     *
     * @return Response
     */
    private function getDomainInfoFromOpenProvider(OpenProviderApi $api, int $op_domain_id): Response
    {
        $args['id'] = $op_domain_id;

        return $api->call('retrieveDomainRequest', $args);
    }

    /**
     * @param OpenProviderApi $api
     * @param int $op_domain_id
     * @param array $domain_handles [ type => handle, type => handle ]
     * @param array $customers_from_op [ type => [data], type => [data] ]
     * @param array $customers_to_update [ type => [data], type => [data] ]
     *
     * @return string 'success' or error message
     */
    private function createOrReuseDomainContactsInOp(
        OpenProviderApi $api,
        int $op_domain_id,
        array $domain_handles,
        array $customers_from_op,
        array $customers_to_update
    ): string {
        $new_handles = [];

        foreach ($domain_handles as $type => $handle) {
            if (
                $this->compareTwoCustomerArrays(
                    $customers_from_op[$type],
                    $customers_to_update[$type],
                    self::FIELDS_TO_COMPARE_CUSTOMERS
                )
            ) {
                continue;
            }

            // if something is different at first try to find customer with same data
            $search_customer_request = $api->call('searchCustomerRequest', [
                'first_name_pattern' => $customers_to_update[$type]['first_name'],
                'last_name_pattern' => $customers_to_update[$type]['last_name'],
                'company_name_pattern' => $customers_to_update[$type]['company_name'],
                'email_pattern' => $customers_to_update[$type]['email'],
            ]);

            $this->logRequest($api);

            if ($search_customer_request->getCode() != 0) {
                return $search_customer_request->getMessage();
            }

            $resembling_customers = $search_customer_request->getData()['results'];

            if (!is_null($resembling_customers) || !empty($resembling_customers)) {
                $similar_customer_found = false;
                foreach ($resembling_customers as $resembling_customer) {
                    $formatted_resembling_customer = $this->getCustomerArrayFromOpCustomer($resembling_customer);
                    if (
                        $this->compareTwoCustomerArrays(
                            $formatted_resembling_customer,
                            $customers_to_update[$type],
                            self::FIELDS_TO_COMPARE_CUSTOMERS
                        )
                    ) {
                        $new_handles[$type . '_handle'] = $resembling_customer['handle'];
                        $similar_customer_found = true;
                        break;
                    }
                }

                if ($similar_customer_found) {
                    continue;
                }
            }

            $args = $this->getCustomerForOpFromArray($customers_to_update[$type]);

            $create_customer_request = $api->call('createCustomerRequest', $args);

            $this->logRequest($api);

            if ($create_customer_request->getCode() != 0) {
                return $create_customer_request->getMessage();
            }

            $new_handles[$type . '_handle'] = $create_customer_request->getData()['handle'];
        }

        if (count($new_handles) > 0) {
            $update_domain_request = $api->call('modifyDomainRequest', [
                'id' => $op_domain_id,
            ] + $new_handles);

            $this->logRequest($api);

            if ($update_domain_request->getCode() != 0) {
                return $update_domain_request->getMessage();
            }
        }

        return 'success';
    }

    /**
     * @param stdClass $package
     * @param null $vars
     *
     * @return ModuleFields contains fields displayed when an admin goes to create a service.
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-getAdminAddFields($package,$vars=null)
     */
    public function getAdminAddFields($package, $vars = null): ModuleFields
    {
        // Handle transfer request
        $operation = self::REGISTER_OPERATION;
        if ((isset($vars->transfer) && $vars->transfer) || isset($vars->auth)) {
            $operation = self::TRANSFER_OPERATION;
        }

        $module_fields = [];
        if ($operation == self::REGISTER_OPERATION) {
            // Handle domain registration
            $module_fields = array_merge(
                Configure::get('OpenProvider.domain_fields'),
                Configure::get('OpenProvider.nameserver_fields')
            );
        }

        if ($operation == self::TRANSFER_OPERATION) {
            $module_fields = Configure::get('OpenProvider.transfer_fields');
        }

        return $this->arrayToModuleFields($module_fields, null, $vars);
    }

    /**
     * @param stdClass $package
     * @param null $vars
     *
     * @return ModuleFields contains fields displayed when a client goes to create a service.
     *
     * This method is very similar to getAdminAddFields().
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-getClientAddFields($package,$vars=null)
     */
    public function getClientAddFields($package, $vars = null): ModuleFields
    {
        if ($package->meta->type != 'domain') {
            return new ModuleFields();
        }

        // Handle universal domain name
        if (isset($vars->domain)) {
            $vars->domain = $vars->domain;

            $splitted_domain_name = $this->splitDomainName($vars->domain);
            $tld                  = $splitted_domain_name['extension'] ? '.' . $splitted_domain_name['extension'] : '';
        }

        // Set default name servers
        if (!isset($vars->ns) && isset($package->meta->ns)) {
            $i = 1;
            foreach ($package->meta->ns as $ns) {
                $vars->{'ns' . $i++} = $ns;
            }
        }

        // Handle transfer request
        $operation = self::REGISTER_OPERATION;
        if ((isset($vars->transfer) && $vars->transfer) || isset($vars->auth)) {
            $operation = self::TRANSFER_OPERATION;
        }

        $fields = [];
        if ($operation == self::REGISTER_OPERATION) {
            // Handle domain registration
            $fields = array_merge(
                Configure::get('OpenProvider.nameserver_fields'),
                Configure::get('OpenProvider.domain_fields'),
                (array)Configure::get('OpenProvider.domain_fields' . $tld)
            );
        }

        if ($operation == self::TRANSFER_OPERATION) {
            $fields = array_merge(
                Configure::get('OpenProvider.transfer_fields'),
                (array)Configure::get('OpenProvider.domain_fields' . $tld)
            );

            // we already know we're doing a transfer, don't make it editable
            $fields['transfer']['type']  = 'hidden';
            $fields['transfer']['label'] = null;
        }

        // We should already have the domain name don't make editable
        $fields['domain']['type']  = 'hidden';
        $fields['domain']['label'] = null;

        $module_fields = $this->arrayToModuleFields($fields, null, $vars);

        if (
            isset($fields['identification_type']) &&
            isset($fields['passport_number']) &&
            isset($fields['passport_series']) &&
            isset($fields['company_registration_number'])
        ) {
            $module_fields->setHtml(
                "
                    <script type=\"text/javascript\">
                        $(document).ready(function() {
                            $('#company_registration_number_id').prop('disabled', true).val('');
                            
                            $('#identification_type_id').change(function () {
                                if ($(this).val() == 'company_registration_number') {
                                    $('#company_registration_number_id').prop('disabled', false);
                                    $('#passport_number_id').prop('disabled', true).val('');
                                    $('#passport_series_id').prop('disabled', true).val('');
                                } else {
                                    $('#company_registration_number_id').prop('disabled', true).val('');
                                    $('#passport_number_id').prop('disabled', false);
                                    $('#passport_series_id').prop('disabled', false);
                                }
                            });
                        });
                    </script>
                "
            );
        }

        // Determine whether this is an AJAX request
        return ($module_fields ?? new ModuleFields());
    }

    /**
     * @param string $domain
     * @param null $module_row_id
     *
     * @return bool true if the domain is available or false otherwise.
     *
     * @throws Exception
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-checkAvailability($domain,$module_row_id=null)
     */
    public function checkAvailability($domain, $module_row_id = null): bool
    {
        $row  = $this->getModuleRow($module_row_id);
        $api  = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');
        $args = [
            $this->splitDomainName($domain)
        ];

        $check_domain_response = $api->call('checkDomainRequest', ['domains' => $args]);

        $this->logRequest($api);

        if ($check_domain_response->getCode() != 0 || is_null($check_domain_response->getData()['results'])) {
            $this->Input->setErrors([
                'errors' => [
                    $check_domain_response->getMessage() . ': ' . $check_domain_response->getCode()
                ]
            ]);

            return false;
        }

        $check_domain_status = $check_domain_response->getData()['results'][0]['status'];

        return $check_domain_status == 'free';
    }

    /**
     * @param string $password
     * @param string $username
     * @param string $test_mode 'true'/'false'
     *
     * @return bool true if credentials are correct in OpenProvider
     *
     * @throws Exception
     */
    public function validateConnection($password, $username, $test_mode = null): bool
    {
        $api = $this->getApi();

        $module_id = $this->getModule()->id;

        $api->getConfig()->setHost($test_mode == 'true' ? OpenProviderApi::API_CTE_URL : OpenProviderApi::API_URL);

        $response = $api->call('generateAuthTokenRequest', ['username' => $username, 'password' => $password]);
        $token = $response->getData()['token'] ?? '';

        $this->logRequest($api);

        $is_token_exists = strlen($token) > 0;

        if ($is_token_exists) {
            $user_hash = $this->generateUserHash($username, $password, $test_mode == 'true');
            $var_name_token_until_date = 'token_until_date_' . $user_hash;
            $var_name_token = 'token_' . $user_hash;

            $this->ModuleManager->setMeta($module_id, [
                [
                    'key' => $var_name_token_until_date,
                    'value' => date(
                        'Y-m-d H:i:s',
                        strtotime(
                            date('Y-m-d H:i:s') . ' +' . self::TOKEN_LIFE_TIME_IN_MINUTES . ' minutes'
                        )
                    )
                ],
                [
                    'key' => $var_name_token,
                    'value' => $token,
                ]
            ]);
        }

        return $is_token_exists;
    }

    /**
     * @param int|null $module_row_id
     *
     * @return string[] a list of the TLDs supported by the registrar module.
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-getTlds($module_row_id=null)
     */
    public function getTlds($module_row_id = null): array
    {
        return Configure::get('OpenProvider.tlds');
    }

    /**
     * Get a list of the TLD prices
     *
     * @param int $module_row_id The ID of the module row to fetch for the current module
     * @return array A list of all TLDs and their pricing
     *    [tld => [currency => [year# => ['register' => price, 'transfer' => price, 'renew' => price]]]]
     */
    public function getTldPricing($module_row_id = null)
    {
        return $this->getFilteredTldPricing($module_row_id);
    }

    /**
     * Get a filtered list of the TLD prices
     *
     * @param int $module_row_id The ID of the module row to fetch for the current module
     * @param array $filters A list of criteria by which to filter fetched pricings including but not limited to:
     *
     *  - tlds A list of tlds for which to fetch pricings
     *  - currencies A list of currencies for which to fetch pricings
     *  - terms A list of terms for which to fetch pricings
     * @return array A list of all TLDs and their pricing
     *    [tld => [currency => [year# => ['register' => price, 'transfer' => price, 'renew' => price]]]]
     */
    public function getFilteredTldPricing($module_row_id = null, $filters = [])
    {
        $this->setModuleRow($this->getModuleRow($module_row_id));
        $tld_prices = $this->getPrices();
        $tld_yearly_prices = [];
        foreach ($tld_prices as $tld => $currency_prices) {
            $tld_yearly_prices[$tld] = [];
            foreach ($currency_prices as $currency => $prices) {
                $tld_yearly_prices[$tld][$currency] = [];
                foreach (range(1, 10) as $years) {
                    // Filter by 'terms'
                    if (isset($filters['terms']) && !in_array($years, $filters['terms'])) {
                        continue;
                    }

                    $tld_yearly_prices[$tld][$currency][$years] = [
                        'register' => $prices->registration * $years,
                        'transfer' => $prices->transfer * $years,
                        'renew' => $prices->renew * $years
                    ];
                }
            }
        }

        return $tld_yearly_prices;
    }

    /**
     * Fetches every TLD with its prices, following the pagination of the API
     *
     * @param OpenProviderApi $api
     *
     * @return array|null the list of TLDs, or null if a request failed
     */
    private function getExtensions(OpenProviderApi $api): ?array
    {
        $extensions = [];
        $offset = 0;

        do {
            $extension_response = $api->call('searchExtensionRequest', [
                'with_price' => true,
                'limit'      => self::EXTENSIONS_PER_REQUEST,
                'offset'     => $offset,
            ]);
            $this->logRequest($api);

            if ($extension_response->getCode() != 0) {
                $this->assignError($extension_response->getMessage());

                return null;
            }

            $results = $extension_response->getData()['results'] ?? [];
            $extensions = array_merge($extensions, $results);

            // Advance by the number of results actually returned, the API may
            // return fewer TLDs per request than the requested limit
            $offset += count($results);
        } while (!empty($results) && $offset < $extension_response->getTotal());

        return $extensions;
    }

    /**
     * Retrieves all the Openprovider prices
     *
     * @param array $filters A list of criteria by which to filter fetched pricings including but not limited to:
     *
     *  - tlds A list of tlds for which to fetch pricings
     *  - currencies A list of currencies for which to fetch pricings
     * @return array An array containing all the TLDs with their respective prices
     */
    protected function getPrices(array $filters = [])
    {
        // Fetch the TLDs results from the cache, if they exist
        $cache = Cache::fetchCache(
            'tlds_prices',
            Configure::get('Blesta.company_id') . DS . 'modules' . DS . 'openprovider' . DS
        );

        if ($cache) {
            $result = Model::safeUnserialize(base64_decode($cache));
        }

        Loader::loadModels($this, ['Currencies']);

        if (!isset($result)) {
            $row = $this->getRow();
            $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

            $extension_results = $this->getExtensions($api);
            if (is_null($extension_results)) {
                return [];
            }

            // Save the TLDs results to the cache
            $result = ['results' => $extension_results];
            if (Configure::get('Caching.on') && is_writable(CACHEDIR)) {
                try {
                    Cache::writeCache(
                        'tlds_prices',
                        base64_encode(serialize($result)),
                        strtotime(Configure::get('Blesta.cache_length')) - time(),
                        Configure::get('Blesta.company_id') . DS . 'modules' . DS . 'openprovider' . DS
                    );
                } catch (\Throwable $e) {
                    // Write to cache failed, so disable caching
                    Configure::set('Caching.on', false);
                }
            }
        }

        $tlds = [];
        if (isset($result['results'])) {
            $tlds = $result['results'];
        }

        // Get all currencies
        $currencies = $this->Currencies->getAll(Configure::get('Blesta.company_id'));

        // Convert namesilo prices to all currencies
        $pricing = [];

        foreach ($tlds as $tld_details) {
            $tld = '.' . trim($tld_details['name'], '.');

            // Filter by 'tlds'
            if (isset($filters['tlds']) && !in_array($tld, $filters['tlds'])) {
                continue;
            }

            foreach ($currencies as $currency) {
                // Filter by 'currencies'
                if (
                    isset($filters['currencies']) && !in_array($currency->code, $filters['currencies'])
                        || !isset($tld_details['prices']['create_price'])
                ) {
                    continue;
                }

                $pricing[$tld][$currency->code] = (object) [
                    'registration' => $this->Currencies->convert(
                        $tld_details['prices']['create_price']['product']['price'],
                        $tld_details['prices']['create_price']['product']['currency'],
                        $currency->code,
                        Configure::get('Blesta.company_id')
                    ),
                    'transfer' => isset($tld_details['prices']['renew_price'])
                        ? $this->Currencies->convert(
                            $tld_details['prices']['transfer_price']['product']['price'],
                            $tld_details['prices']['transfer_price']['product']['currency'],
                            $currency->code,
                            Configure::get('Blesta.company_id')
                        ) : 0,
                    'renew' => isset($tld_details['prices']['renew_price'])
                        ? $this->Currencies->convert(
                            $tld_details['prices']['renew_price']['product']['price'],
                            $tld_details['prices']['renew_price']['product']['currency'],
                            $currency->code,
                            Configure::get('Blesta.company_id')
                        ) : 0
                ];
            }
        }

        return $pricing;
    }

    /**
     * @return mixed|null the OpenProvider first row
     */
    private function getRow()
    {
        $module_rows = $this->getRows();

        return $module_rows[0] ?? null;
    }

    /**
     * @return array the OpenProvider module rows
     */
    private function getRows(): array
    {
        Loader::loadModels($this, ['ModuleManager']);

        $module_rows = [];
        $modules     = $this->ModuleManager->getInstalled();

        foreach ($modules as $module) {
            $module_data = $this->ModuleManager->get($module->id);

            foreach ($module_data->rows as $module_row) {
                if (isset($module_row->meta->openprovider_module)) {
                    $module_rows[] = $module_row;
                }
            }
        }

        return $module_rows;
    }

    /**
     * @param array $op_customer
     * @return array one-dimensional array with customer data
     */
    private function getCustomerArrayFromOpCustomer(array $op_customer): array
    {
        return [
            'first_name'   => $op_customer['name']['first_name'] ?? '',
            'last_name'    => $op_customer['name']['last_name'] ?? '',
            'company_name' => $op_customer['company_name'] ?? '',
            'email'        => $op_customer['email'] ?? '',
            'city'         => $op_customer['address']['city'] ?? '',
            'state'        => $op_customer['address']['state'] ?? '',
            'zipcode'      => $op_customer['address']['zipcode'] ?? '',
            'country'      => $op_customer['address']['country'] ?? '',

            'address' => trim(($op_customer['address']['street'] ?? '') . ' ' .
                ($op_customer['address']['number'] ?? '') . ' ' .
                ($op_customer['address']['suffix'] ?? '')),

            'phone_number' => ($op_customer['phone']['country_code'] ?? '') .
                ($op_customer['phone']['area_code'] ?? '') .
                ($op_customer['phone']['subscriber_number'] ?? ''),
        ];
    }

    /**
     * @param array $customer_array
     * @return array formatted for openprovider
     */
    private function getCustomerForOpFromArray(array $customer_array): array
    {
        if (!isset($this->Contacts)) {
            Loader::loadModels($this, ['Contacts']);
        }

        Loader::load(__DIR__ . DS . 'helpers' . DS . 'address_splitter.php');

        // processing phone to correct format
        $contact_number = $this->formatPhone($customer_array['phone_number'], $customer_array['country']);
        if ($contact_number) {
            $phone = $this->makePhoneArray($contact_number);
        }

        // processing address
        try {
            $contact_splitted_address = AddressSplitter::splitAddress($customer_array['address']);
            $contact_house_number     = $contact_splitted_address['houseNumberParts']['base'];
            $contact_street           = $contact_splitted_address['streetName'] .
                ' ' . $contact_splitted_address['additionToAddress2'];
        } catch (\Throwable $e) {
            $contact_street = $customer_array['address'];
        }

        return [
            'company_name' => $customer_array['company_name'],
            'email'        => $customer_array['email'],
            'phone'        => $phone ?? $contact_number,

            'name' => [
                'first_name' => $customer_array['first_name'] ?? null,
                'last_name'  => $customer_array['last_name'] ?? null,
                'initials'   => mb_substr(
                    $customer_array['first_name'],
                    0,
                    1
                ) . '.' . mb_substr($customer_array['last_name'], 0, 1) ?? null,
            ],

            'address' => [
                'city'    => $customer_array['city'] ?? null,
                'country' => $customer_array['country'] ?? null,
                'zipcode' => $customer_array['zipcode'] ?? null,
                'state'   => $customer_array['state'] ?? null,
                'street'  => $contact_street,
                'number'  => $contact_house_number ?? null,
            ],
        ];
    }

    /**
     * @param array $customer_one
     * @param array $customer_two
     * @param array $fields_to_compare
     * @return bool true if customers equals
     */
    private function compareTwoCustomerArrays(
        array $customer_one,
        array $customer_two,
        array $fields_to_compare = []
    ): bool {
        foreach ($fields_to_compare as $field) {
            if ($customer_one[$field] != $customer_two[$field]) {
                return false;
            }
        }

        return true;
    }

    /**
     * Registrar modules should use the 'domain' key for their domain field, but if they choose something different,
     * this method can be overridden to get the domain from the appropriate service field.
     *
     * @param stdClass $service
     *
     * @return string domain name. Return empty string if domain property not exists in $service
     *
     * @see https://docs.blesta.com/display/dev/Module+Methods#ModuleMethods-getServiceDomain($service)
     */
    public function getServiceDomain($service): string
    {
        if (isset($service->fields)) {
            foreach ($service->fields as $field) {
                if ($field->key == 'domain') {
                    return $field->value;
                }
            }
        }

        return $this->getServiceName($service);
    }

    /**
     * Gets a list of name server data associated with a domain
     *
     * @param string $domain The domain to lookup
     * @param int $module_row_id The ID of the module row to fetch for the current module
     * @return array A list of name servers, each with the following fields:
     *
     *  - url The URL of the name server
     *  - ips A list of IPs for the name server
     */
    public function getDomainNameServers($domain, $module_row_id = null)
    {
        $row = $this->getModuleRow($module_row_id);
        $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

        $domain_response = $api->call('searchDomainRequest', [
            'full_name' => $domain
        ]);
        $this->logRequest($api);

        $domain_request_failed = $domain_response->getCode() != 0;

        if ($domain_request_failed) {
            $this->assignError($domain_response->getMessage());

            return [];
        }

        if ($this->checkIfDomainDoesNotExistInSearchDomainResponse($domain_response)) {
            $this->assignError(Language::_('OpenProvider.!error.domain.not_exist', true));

            return [];
        }

        $op_domain = $domain_response->getData()['results'][0];
        $nameservers = array_map(function ($name_server) {
                return [
                    'url' => trim($name_server['name']),
                    'ips' => [gethostbyname(trim($name_server['name']))]
                ];
        }, $op_domain['name_servers']);

        return $nameservers;
    }

    /**
     * Assign new name servers to a domain
     *
     * @param string $domain The domain for which to assign new name servers
     * @param int|null $module_row_id The ID of the module row to fetch for the current module
     * @param array $vars A list of name servers to assign (e.g. [ns1, ns2])
     * @return bool True if the name servers were successfully updated, false otherwise
     */
    public function setDomainNameservers($domain, $module_row_id = null, array $vars = [])
    {
        $row = $this->getModuleRow($module_row_id);
        $api = $this->getApi($row->meta->username, $row->meta->password, $row->meta->test_mode == 'true');

        $domain_response = $api->call('searchDomainRequest', [
            'full_name' => $domain
        ]);
        $this->logRequest($api);

        $domain_request_failed = $domain_response->getCode() != 0;

        if ($domain_request_failed) {
            $this->assignError($domain_response->getMessage());

            return false;
        }

        if ($this->checkIfDomainDoesNotExistInSearchDomainResponse($domain_response)) {
            $this->assignError(Language::_('OpenProvider.!error.domain.not_exist', true));

            return false;
        }

        $op_domain = $domain_response->getData()['results'][0];

        $response = $this->modifyNameServersInOpenProvider($api, $op_domain['id'], $vars);

        if ($response->getCode() != 0) {
            $this->assignError($response->getMessage());

            return false;
        }

        return true;
    }

    /**
     * Make array with partials of phone number. Phone number should be +NNN.NNNNNNNNNN format
     *
     * @param $phone
     *
     * @return array [ 'area_code', 'country_code', 'subscriber_number' ]
     */
    private function makePhoneArray($phone): array
    {
        $pos              = strpos($phone, '.');
        $area_code_length = 3;

        $country_code      = substr($phone, 0, $pos);
        $area_code         = substr($phone, $pos + 1, $area_code_length);
        $subscriber_number = substr($phone, $pos + 1 + $area_code_length);

        return [
            'country_code'      => $country_code,
            'area_code'         => $area_code,
            'subscriber_number' => $subscriber_number,
        ];
    }

    /**
     * Formats a phone number into +NNN.NNNNNNNNNN
     *
     * @param string $number The phone number
     * @param string $country The ISO 3166-1 alpha2 country code
     * @return string The number in +NNN.NNNNNNNNNN
     */
    private function formatPhone($number, $country)
    {
        if (!isset($this->Contacts)) {
            Loader::loadModels($this, ['Contacts']);
        }

        return $this->Contacts->intlNumber($number, $country, '.');
    }

    /**
     * @param Response $search_domain_response
     *
     * @return bool
     */
    private function checkIfDomainDoesNotExistInSearchDomainResponse(Response $search_domain_response): bool
    {
        return !isset($search_domain_response->getData()['results']) || // there is no results array in response data
            empty($search_domain_response->getData()['results']); // or results array is empty
    }

    /**
     * @param $service
     *
     * @return bool
     */
    private function checkIfServiceStatusIssetAndActive($service): bool
    {
        return isset($service->status) && $service->status == 'active';
    }
}
