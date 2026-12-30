<?php
/**
 * Salesforce Integration: the words on its own pages.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */

$txt['bssf_overview_desc'] = 'Where the connection between your forum and Salesforce stands.';
$txt['bssf_settings_desc'] = 'Choose how your forum works with Salesforce.';

// Status
$txt['bssf_status'] = 'Status';
$txt['bssf_status_unsupported'] = 'Not available on this server';
$txt['bssf_status_unsupported_help'] = 'Something the integration needs is missing. The Overview page shows what.';
$txt['bssf_status_off'] = 'Switched off';
$txt['bssf_status_off_help'] = 'Your server is ready. You can switch the integration on in the settings.';
$txt['bssf_status_waiting'] = 'On, but not connected';
$txt['bssf_status_waiting_help'] = 'This version can\'t connect to Salesforce yet, so nothing is sent or received.';

// What the server needs
$txt['bssf_server'] = 'Server check';
$txt['bssf_need_curl'] = 'cURL';
$txt['bssf_need_curl_help'] = 'The PHP extension used to contact Salesforce.';
$txt['bssf_need_openssl'] = 'OpenSSL with AES-256-GCM';
$txt['bssf_need_openssl_help'] = 'The PHP extension used to encrypt the connection details.';
$txt['bssf_need_https'] = 'Secure forum address';
$txt['bssf_need_https_help'] = 'The forum\'s address has to start with https://.';
$txt['bssf_met'] = 'Ready';
$txt['bssf_missing'] = 'Missing';
$txt['bssf_version'] = 'Version %s';

// Settings
$txt['bssf_enabled'] = 'Switch on Salesforce Integration';
$txt['bssf_enabled_help'] = 'This version can\'t connect yet, so switching it on sends nothing.';
