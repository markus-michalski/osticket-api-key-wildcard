<?php
require __DIR__ . '/bootstrap.php';
define('INCLUDE_DIR', __DIR__ . '/stubs/');
define('ROOT_DIR', tmpdir() . '/');
require __DIR__ . '/../class.ApiKeyWildcard.php';

ini_set('error_log', ROOT_DIR . 'error.log');
$version = (include __DIR__ . '/../plugin.php')['version'];

function logged($text)
{
    return substr_count((string) @file_get_contents(ROOT_DIR . 'error.log'), $text);
}

/**
 * The next request: osTicket bootstraps the plugin with the config of its
 * enabled instance side-loaded (PluginInstance::bootstrap()).
 */
function nextRequest(ApiKeyWildcardPlugin $installed)
{
    $plugin = new ApiKeyWildcardPlugin();
    $plugin->instances = $installed->instances;
    $plugin->getConfig($plugin->instances[0]);
    $plugin->bootstrap();

    return $plugin;
}

// Instance handling (#7)
$plugin = new ApiKeyWildcardPlugin();
check($plugin->isMultiInstance() === false, 'only one instance can be added');

$plugin->enable();
check($plugin->getNumInstances() === 1, 'enable() creates the instance');
check($plugin->instances[0]->getConfig()->get('installed_version') === $version, 'version stored in the instance config');
check(!isset(PluginConfig::$store['']['installed_version']),'version not stored without a namespace');

nextRequest($plugin);
check(logged('Installed v') === 1, 'no second update run after a fresh install');

$plugin->enable();
check($plugin->getNumInstances() === 1, 'enable() again: existing instance reused');

finish();
