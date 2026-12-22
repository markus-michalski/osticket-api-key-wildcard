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

/** Value in the config table of the first instance */
function stored($key)
{
    return PluginConfig::$store['plugin.1.instance.1'][$key] ?? null;
}

/** Change a row behind the plugin's back */
function store($key, $value)
{
    PluginConfig::$store['plugin.1.instance.1'][$key] = $value;
}

/**
 * The same installation as seen by a new request: osTicket loads plugin,
 * instances and their config rows again.
 */
function reload(ApiKeyWildcardPlugin $installed)
{
    $plugin = new ApiKeyWildcardPlugin();
    foreach ($installed->instances as $instance) {
        $copy = new PluginInstance($instance->id, $instance->vars);
        $copy->enabled = $instance->enabled;
        $plugin->instances[] = $copy;
    }

    return $plugin;
}

/**
 * The next request: osTicket bootstraps the plugin with the config of its
 * enabled instance side-loaded (PluginInstance::bootstrap()).
 */
function nextRequest(ApiKeyWildcardPlugin $installed)
{
    $plugin = reload($installed);
    $plugin->getConfig($plugin->instances[0]);
    $plugin->bootstrap();
}

// Instance handling (#7)
$plugin = new ApiKeyWildcardPlugin();
check($plugin->isMultiInstance() === false, 'only one instance can be added');

check($plugin->enable() === true, 'enable() reports success');
check($plugin->getNumInstances() === 1, 'enable() creates the instance');
check($plugin->instances[0]->isEnabled(), 'enable() creates the instance enabled');
check(stored('log_wildcard_access') === '1', 'enable() keeps access logging switched on');
check(logged('Failed to') === 0, 'enable() logs no error on success');
check(stored('installed_version') === $version, 'version stored in the instance config');
check(!isset(PluginConfig::$store['']['installed_version']), 'version not stored without a namespace');

nextRequest($plugin);
check(logged('Installed v') === 1, 'no second update run after a fresh install');

$again = reload($plugin);
check($again->enable() === true, 'enable() again: reports success');
check($again->getNumInstances() === 1, 'enable() again: existing instance reused');
check(!isset(PluginConfig::$store['']['installed_version']), 'existing instance: version stored in its config');

// Errors of enable() end up in the PHP error log (#6)
PluginConfig::$store = [];
$plugin = new ApiKeyWildcardPlugin();
$plugin->addInstanceErrors = ['name' => 'Name already in use'];
check($plugin->enable() === false, 'instance not created: enable() reports failure');
check(logged('[API Key Wildcard] Failed to auto-create instance: {"name":"Name already in use"}') === 1, 'instance not created: reason logged');
check(!isset(PluginConfig::$store['']['installed_version']), 'instance not created: no version stored');

PluginConfig::$store = [];
$plugin = new ApiKeyWildcardPlugin();
$plugin->instanceUpdateErrors = ['err' => 'settings not saved'];
check($plugin->enable() === false, 'instance created disabled: enable() reports failure');
check(logged('[API Key Wildcard] Failed to enable the auto-created instance, enable it in the admin panel: {"err":"settings not saved"}') === 1, 'instance created disabled: reason logged');
check(stored('installed_version') === $version, 'instance created disabled: cleanup still done');

PluginConfig::$store = [];
$plugin = new ApiKeyWildcardPlugin();
$plugin->instanceStaysDisabled = true;
check($plugin->enable() === false, 'disabled without an error: enable() reports failure');
check(logged('[API Key Wildcard] Failed to enable the auto-created instance, enable it in the admin panel: []') === 1, 'disabled without an error: logged');

PluginConfig::$store = [];
PluginConfig::$failingKeys = ['installed_version'];
$plugin = new ApiKeyWildcardPlugin();
check($plugin->enable() === false, 'version not writable: enable() reports failure');
check(logged('[API Key Wildcard] Could not store the installed version v' . $version) === 1, 'version not writable: logged');
PluginConfig::$failingKeys = [];

PluginConfig::$store = [];
mkdir(ROOT_DIR . 'api');
$htaccess = ROOT_DIR . 'api/.htaccess';
file_put_contents($htaccess, "RewriteRule ^wildcard/(.*)$ wildcard.php/\$1 [L,QSA]\n");
$plugin = new ApiKeyWildcardPlugin();
$plugin->enable();
check(reload($plugin)->enable() === false, 'failed cleanup: enable() reports failure');
check(logged('[API Key Wildcard] Please remove the remaining rewrite rule') === 2, 'failed cleanup: logged on every enable()');
check(stored('installed_version') === null, 'failed cleanup: no version stored');
unlink($htaccess);

check(logged('[API Key Wildcard] Installed v' . $version) >= 1, 'log lines share one prefix');

// Update check on every request (#8)
PluginConfig::$store = [];
$plugin = new ApiKeyWildcardPlugin();
$plugin->enable();

store('installed_version', '999.0.0');
nextRequest($plugin);
check(stored('installed_version') === $version, 'downgrade: update runs and stores the version');
check(logged('Version changed from v999.0.0 to v' . $version) === 1, 'downgrade: logged');

$runs = logged('Version changed');
nextRequest($plugin);
check(logged('Version changed') === $runs, 'same version: no update run');

// Versions up to 2.0.1 saved the version field of the settings form empty
store('installed_version', '');
nextRequest($plugin);
check(stored('installed_version') === $version, 'empty version: update runs');

store('installed_version', '1.0.0');
file_put_contents($htaccess, "RewriteRule ^wildcard/(.*)$ wildcard.php/\$1 [L,QSA]\n");
nextRequest($plugin);
check(stored('installed_version') === '1.0.0', 'failed update: version not saved');
unlink($htaccess);
nextRequest($plugin);
check(stored('installed_version') === $version, 'failed update: retried on the next request');

// Fresh rows: no throttle time left over from the failed cleanup above
PluginConfig::$store = [];
$plugin = new ApiKeyWildcardPlugin();
$plugin->enable();
store('installed_version', '1.0.0');
PluginConfig::$failingKeys = ['installed_version'];
$before = logged('Could not store the installed version');
nextRequest($plugin);
nextRequest($plugin);
check(logged('Could not store the installed version') === $before + 1, 'version not writable: logged once per hour on requests');
PluginConfig::$failingKeys = [];

finish();
