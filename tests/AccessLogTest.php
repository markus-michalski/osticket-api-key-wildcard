<?php
require __DIR__ . '/bootstrap.php';
define('INCLUDE_DIR', __DIR__ . '/stubs/');
define('ROOT_DIR', tmpdir() . '/');
require __DIR__ . '/stubs/class.osticket.php';
require __DIR__ . '/../class.ApiKeyWildcard.php';
require __DIR__ . '/../api.wildcard.inc.php';

$version = (include __DIR__ . '/../plugin.php')['version'];

// PHP notices and warnings count as failures
$phpErrors = [];
set_error_handler(function ($errno, $errstr) use (&$phpErrors) {
    $phpErrors[] = $errstr;
    return true;
});

API::$rows = [
    1 => ['apikey' => 'WILD', 'ipaddr' => '0.0.0.0', 'isactive' => 1],
    2 => ['apikey' => 'EXACT', 'ipaddr' => '203.0.113.7', 'isactive' => 1],
];

/**
 * One API request: osTicket bootstraps the plugin with the config of its
 * enabled instance side-loaded, then drops that config again
 * (PluginManager::bootstrap()). Returns the stored system log entries.
 *
 * @param string|null $setting Stored value of "Log Wildcard API Access",
 *     null when the row was never written
 */
function request($setting, $apiKey = 'WILD', $remoteAddr = '198.51.100.1')
{
    global $ost, $version;

    $rows = ['installed_version' => $version];
    if ($setting !== null) {
        $rows['log_wildcard_access'] = $setting;
    }
    PluginConfig::$store = ['plugin.1.instance.1' => $rows];

    $plugin = new ApiKeyWildcardPlugin();
    $instance = new PluginInstance(1, []);
    $instance->enabled = true;
    $plugin->instances[] = $instance;
    $plugin->getConfig($instance);
    $plugin->bootstrap();
    $plugin->config = null;

    $ost->log = [];
    ApiController::$apiKey = $apiKey;
    ApiController::$remoteAddr = $remoteAddr;
    (new WildcardRouteTicketApiController())->requireApiKey();

    return $ost->log;
}

$log = request('1');
check(count($log) === 1, 'setting on: entry stored with the default system log level');
check(($log[0][1] ?? '') === 'Wildcard API Key Used', 'setting on: entry title');
check(strpos($log[0][2] ?? '', 'from 198.51.100.1') !== false, 'setting on: entry names the source address');

check(($log[0][3] ?? null) === false, 'setting on: no alert e-mail');

$log = request('1', 'WILD', '<script>x</script>');
check(count($log) === 1 && strpos($log[0][2], '<script') === false, 'source address is escaped in the entry');

check(request('0') === [], 'setting off: no entry');
check(request('') === [], 'setting saved empty by older versions: off, no entry');
check(count(request(null)) === 1, 'setting never stored: its default, on');
check(request('1', 'EXACT', '203.0.113.7') === [], 'key with its own address: no entry');

// The instance config of the latest bootstrap counts, not one cached before
request('1');
check(request('0') === [], 'switching it off takes effect on the next request');
check(count(request('1')) === 1, 'switching it on again takes effect on the next request');

check($phpErrors === [], 'no PHP notice or warning');

restore_error_handler();
finish();
