<?php

/*
 * Drupal's settings for this site, copied to sites/default/settings.php on the first start.
 * The database, the address and the secrets come from the container's environment.
 */

$databases['default']['default'] = [
    'driver' => 'mysql',
    'namespace' => 'Drupal\\mysql\\Driver\\Database\\mysql',
    'autoload' => 'core/modules/mysql/src/Driver/Database/mysql/',
    'host' => 'db',
    'port' => '3306',
    'database' => 'drupal',
    'username' => 'drupal',
    'password' => (string) getenv('DRUPAL_DB_PASSWORD'),
    'prefix' => '',
    'init_commands' => ['isolation_level' => 'SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED'],
];

$settings['hash_salt'] = (string) getenv('DRUPAL_HASH_SALT');
$settings['config_sync_directory'] = '../config/sync';
$settings['file_private_path'] = '/opt/drupal/private';
$settings['update_free_access'] = false;
$settings['entity_update_batch_size'] = 50;
$settings['file_scan_ignore_directories'] = ['node_modules', 'bower_components'];
$settings['container_yamls'][] = $app_root.'/'.$site_path.'/services.yml';

// Only this site's own domain is answered.
$settings['trusted_host_patterns'] = ['^'.preg_quote((string) parse_url((string) getenv('DRUPAL_URL'), PHP_URL_HOST)).'$', '^localhost$'];

// The container's port is published on this server's loopback address only, so the caller is always the panel's web server.
$settings['reverse_proxy'] = true;
$settings['reverse_proxy_addresses'] = [$_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'];

// Your own settings: create settings.local.php next to this file.
if (is_file($app_root.'/'.$site_path.'/settings.local.php')) {
    include $app_root.'/'.$site_path.'/settings.local.php';
}
