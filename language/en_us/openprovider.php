<?php

// Module config - main
$lang['OpenProvider.config.name']        = 'Openprovider';

$lang['Openprovider.back_to_manage'] = 'Back';

$lang['OpenProvider.config.description'] = 'Openprovider module for Blesta.';

// Module config - module section
$lang['OpenProvider.config.module.row']      = 'Registrar Account';
$lang['OpenProvider.config.module.rows']     = 'Registrar Accounts';
$lang['OpenProvider.config.module.group']    = 'Registrar Accounts';
$lang['OpenProvider.config.module.row_keys'] = '';

// Module manage page
$lang['OpenProvider.manage.add_row_btn']                  = 'Add Account';
$lang['OpenProvider.manage.module_rows_title']            = 'Account list';
$lang['OpenProvider.manage.module_rows_no_results']       = 'There are no accounts.';
$lang['OpenProvider.manage.module_rows_header.username']  = 'Username';
$lang['OpenProvider.manage.module_rows_header.test_mode'] = 'Test mode';
$lang['OpenProvider.manage.module_rows_header.options']   = 'Options';
$lang['OpenProvider.manage.module_rows.edit']             = 'Edit';
$lang['OpenProvider.manage.module_rows.delete']           = 'Delete';
$lang['OpenProvider.manage.module_rows.confirm_delete']   = 'Are you sure you want to delete this account?';
$lang['OpenProvider.manage.manage_packages']              = 'Manage Packages';

// Module manage add row page
$lang['OpenProvider.add_row.box_title']   = 'Add OpenProvider Account';
$lang['OpenProvider.add_row.basic_title'] = 'Basic Settings';
$lang['OpenProvider.add_row.add_btn']     = 'Add Account';

// Module manage edit row page
$lang['OpenProvider.edit_row.box_title']   = 'Edit OpenProvider Account';
$lang['OpenProvider.edit_row.basic_title'] = 'Basic Settings';
$lang['OpenProvider.edit_row.add_btn']     = 'Update Account';

// Row meta
$lang['OpenProvider.row_meta.username']        = 'Username';
$lang['OpenProvider.row_meta.password']        = 'Password';
$lang['OpenProvider.row_meta.test_mode']       = 'Test mode';
$lang['OpenProvider.row_meta.test_mode_true']  = 'Yes';
$lang['OpenProvider.row_meta.test_mode_false'] = 'No';

// Package fields
$lang['OpenProvider.package_fields.type']        = 'Type';
$lang['OpenProvider.package_fields.type_domain'] = 'Domain Registration';
$lang['OpenProvider.package_fields.type_ssl']    = 'SSL Certificate';
$lang['OpenProvider.package_fields.tld_options'] = 'TLDs';
$lang['OpenProvider.package_fields.epp_code']    = 'EPP Code';
$lang['OpenProvider.package_fields.enable_epp_code'] = 'Allow the EPP code to be retrieved from the Settings tab.';

// Name servers
$lang['OpenProvider.nameserver.ns1'] = 'Name Server 1';
$lang['OpenProvider.nameserver.ns2'] = 'Name Server 2';
$lang['OpenProvider.nameserver.ns3'] = 'Name Server 3';
$lang['OpenProvider.nameserver.ns4'] = 'Name Server 4';
$lang['OpenProvider.nameserver.ns5'] = 'Name Server 5';

// Domain Fields
$lang['OpenProvider.domain.domain']                                          = 'Domain Name';
$lang['OpenProvider.domain.identification_type']                             = 'Identification Type';
$lang['OpenProvider.domain.identification_type.passport_number']             = 'Passport Number';
$lang['OpenProvider.domain.identification_type.passport_series']             = 'Passport Series';
$lang['OpenProvider.domain.identification_type.company_registration_number'] = 'Company Registration Number';

// Domain transfer fields
$lang['OpenProvider.transfer.domain']  = 'Domain Name';
$lang['OpenProvider.transfer.EPPCode'] = 'EPP Code';

$lang['OpenProvider.tab_nameservers.title']        = 'Nameservers';
$lang['OpenProvider.tab_nameserver.field_ns']      = 'Name Server %1$s'; // %1$s is the name server number
$lang['OpenProvider.tab_nameservers.field_submit'] = 'Update Name Servers';

$lang['OpenProvider.tab_domain_contacts.title']                          = 'Domain Contacts';
$lang['OpenProvider.tab_domain_contacts.field_submit']                   = 'Update Domain Contacts';
$lang['OpenProvider.tab_domain_contacts.contact_type.admin']             = 'Admin';
$lang['OpenProvider.tab_domain_contacts.contact_type.billing']           = 'Billing';
$lang['OpenProvider.tab_domain_contacts.contact_type.tech']              = 'Tech';
$lang['OpenProvider.tab_domain_contacts.contact_type.owner']             = 'Owner';
$lang['OpenProvider.tab_domain_contacts.field.first_name']               = 'First name';
$lang['OpenProvider.tab_domain_contacts.field.last_name']                = 'Last name';
$lang['OpenProvider.tab_domain_contacts.field.middle_name']              = 'Middle name';
$lang['OpenProvider.tab_domain_contacts.field.email']                    = 'Email';
$lang['OpenProvider.tab_domain_contacts.field.phone_number']             = 'Phone';
$lang['OpenProvider.tab_domain_contacts.field.company_name']             = 'Company';
$lang['OpenProvider.tab_domain_contacts.field.address']                  = 'Address';
$lang['OpenProvider.tab_domain_contacts.field.city']                     = 'City';
$lang['OpenProvider.tab_domain_contacts.field.state']                    = 'State';
$lang['OpenProvider.tab_domain_contacts.field.country']                  = 'Country';
$lang['OpenProvider.tab_domain_contacts.field.zipcode']                  = 'Zipcode';
$lang['OpenProvider.tab_domain_contacts.field.vat']                      = 'Vat';
$lang['OpenProvider.tab_domain_contacts.field.company_or_individual_id'] = 'Company or Individual ID';

$lang['OpenProvider.tab_settings.title']                 = 'Settings';
$lang['OpenProvider.tab_settings.field.epp']             = 'EPP Code/Transfer Key';
$lang['OpenProvider.tab_settings.field.submit']          = 'Update Settings';
$lang['OpenProvider.tab_settings.message.epp_code']      = 'Epp code: %s'; // %s is epp code
$lang['OpenProvider.tab_settings.field.is_locked_true']  = 'Domain transfer lock is enabled. Switch to disable it.';
$lang['OpenProvider.tab_settings.field.is_locked_false'] = 'Domain transfer lock is disabled. Switch to enable it.';
$lang['OpenProvider.tab_settings.field.private_whois_true']  = 'ID Protection is enabled.';
$lang['OpenProvider.tab_settings.field.private_whois_false'] = 'ID Protection is disabled.';
$lang['OpenProvider.tab_settings.note.private_whois']        = 'ID Protection is an add-on of this service. To enable or disable it, change the service\'s configurable options.';

$lang['OpenProvider.tab_dns.title']        = 'DNS Records';
$lang['OpenProvider.tab_dns.title_list']   = 'DNS Records';
$lang['OpenProvider.tab_dns.title_add']    = 'Add DNS Record';
$lang['OpenProvider.tab_dns.help_text']    = 'Leave the name empty to create a record for the domain itself. Priority only applies to MX and SRV records.';
$lang['OpenProvider.tab_dns.no_zone']      = 'There is no DNS zone for this domain yet. Adding the first record will create one on OpenProvider\'s name servers.';
$lang['OpenProvider.tab_dns.nameserver_warning'] = 'This domain is not using OpenProvider\'s name servers (currently: %1$s). DNS records managed here will not take effect until the name servers are changed on the Nameservers tab.';
$lang['OpenProvider.tab_dns.nameserver_none']    = 'none';
$lang['OpenProvider.tab_dns.field.name']   = 'Name';
$lang['OpenProvider.tab_dns.field.type']   = 'Type';
$lang['OpenProvider.tab_dns.field.value']  = 'Value';
$lang['OpenProvider.tab_dns.field.prio']   = 'Priority';
$lang['OpenProvider.tab_dns.field.ttl']    = 'TTL';
$lang['OpenProvider.tab_dns.field.add']    = 'Add Record';
$lang['OpenProvider.tab_dns.field.delete'] = 'Delete';

// Errors add/update row
$lang['OpenProvider.!error.username.empty']            = 'Username field shouldn\'t be empty!';
$lang['OpenProvider.!error.password.empty']            = 'Password field shouldn\'t be empty!';
$lang['OpenProvider.!error.password.valid_connection'] = 'Oops, something wrong: The username, password and test mode combination appear to be invalid, or your OpenProvider account may not be configured to allow API access.';
$lang['OpenProvider.!error.client.not_exist']          = 'Client not exist!';
$lang['OpenProvider.!error.client.phone_not_exist']    = 'Client\'s phone number is empty!';
$lang['OpenProvider.!error.epp.empty']                 = 'Domain transfers require an EPP code to be entered.';
$lang['OpenProvider.!error.passport_number.empty']     = 'This tld require an passport number to be entered.';
$lang['OpenProvider.!error.passport_series.empty']     = 'This tld require an passport series to be entered.';
$lang['OpenProvider.!error.domain.not_exist']          = 'This domain does not exist in Openprovider.';
$lang['OpenProvider.!error.domain.contact_support']    = 'Please contact support for domain details.';
$lang['OpenProvider.!error.domain.name_undefined']     = 'Domain name undefined.';

$lang['OpenProvider.!error.dns.zone_retrieve_failed'] = 'The DNS records for this domain could not be retrieved from the registrar. Please try again later.';
$lang['OpenProvider.!error.dns.record_add_failed']    = 'The DNS record could not be added. Please check the record values and try again.';
$lang['OpenProvider.!error.dns.record_delete_failed'] = 'The DNS record could not be deleted. Please try again later.';
$lang['OpenProvider.!error.dns.zone_create_failed']   = 'The DNS zone could not be created. Please check the record values and try again.';
$lang['OpenProvider.!error.dns.see_module_log']       = 'The error returned by the registrar is in the module log.';
$lang['OpenProvider.!error.dns.name.format']          = 'The record name may only contain letters, numbers, hyphens, underscores, dots, asterisks and @.';
$lang['OpenProvider.!error.dns.type.valid']           = 'Please select a valid record type.';
$lang['OpenProvider.!error.dns.type.protected']       = 'Records of this type cannot be managed here.';
$lang['OpenProvider.!error.dns.value.empty']          = 'Please enter a value for the record.';
$lang['OpenProvider.!error.dns.ttl.format']           = 'The TTL must be a whole number of at least 60 seconds.';
$lang['OpenProvider.!error.dns.prio.format']          = 'The priority must be a whole number between 0 and 65535.';
$lang['OpenProvider.!error.dns.prio.empty']           = 'MX and SRV records require a priority.';

$lang['OpenProvider.!error.service.domain.status_not_active_in_blesta'] = 'That section is not accessible while the service is not in an Active state.';
