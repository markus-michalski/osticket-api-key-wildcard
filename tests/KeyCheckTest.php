<?php
require __DIR__ . '/bootstrap.php';
define('INCLUDE_DIR', __DIR__ . '/stubs/');
define('ROOT_DIR', tmpdir() . '/');
require __DIR__ . '/stubs/class.osticket.php';
require __DIR__ . '/../class.ApiKeyWildcard.php';
require __DIR__ . '/../api.wildcard.inc.php';

// PHP notices and warnings count as failures
$phpErrors = [];
set_error_handler(function ($errno, $errstr) use (&$phpErrors) {
    $phpErrors[] = $errstr;
    return true;
});

// The decision itself (#10)
check(wildcard_isAuthorized('0.0.0.0', '203.0.113.7'), 'wildcard key: any address');
check(wildcard_isAuthorized('0.0.0.0', ''), 'wildcard key: also without an address');
check(wildcard_isAuthorized('203.0.113.7', '203.0.113.7'), 'exact key: same address');
check(!wildcard_isAuthorized('203.0.113.7', '203.0.113.8'), 'exact key: other address refused');
check(!wildcard_isAuthorized('', ''), 'empty key address and no remote address refused');
check(!wildcard_isAuthorized('0.0.0.00', '203.0.113.7'), 'only the exact wildcard address counts');

API::$rows = [
    1 => ['apikey' => 'WILD', 'ipaddr' => '0.0.0.0', 'isactive' => 1],
    2 => ['apikey' => 'EXACT', 'ipaddr' => '203.0.113.7', 'isactive' => 1],
    3 => ['apikey' => 'OFF', 'ipaddr' => '0.0.0.0', 'isactive' => 0],
];

/** requireApiKey() of the route controller for one request */
function keyCheck($apiKey, $remoteAddr)
{
    ApiController::$apiKey = $apiKey;
    ApiController::$remoteAddr = $remoteAddr;
    ApiController::$lastError = null;

    return (new WildcardRouteTicketApiController())->requireApiKey();
}

check(keyCheck('WILD', '198.51.100.1') === 'core key check', 'plugin not running: osTicket\'s own check applies');

$version = (include __DIR__ . '/../plugin.php')['version'];
PluginConfig::$store[''] = ['installed_version' => $version];
(new ApiKeyWildcardPlugin())->bootstrap();

$key = keyCheck('WILD', '198.51.100.1');
check($key instanceof API && $key->getIPAddr() === '0.0.0.0', 'wildcard key accepted from any address');
$key = keyCheck('EXACT', '203.0.113.7');
check($key instanceof API && $key->getIPAddr() === '203.0.113.7', 'exact key accepted from its address');

$queries = [];
check(keyCheck(null, '198.51.100.1') === 401, 'no key: 401');
check(ApiController::$lastError === '401 Valid API key required', 'no key: osTicket\'s message');
check($queries === [], 'no key: no query');
check(keyCheck('EXACT', '198.51.100.1') === 401, 'exact key from another address: 401');
$refused = ApiController::$lastError;
check(keyCheck('OFF', '198.51.100.1') === 401, 'inactive key: 401');
check(ApiController::$lastError === $refused, 'inactive key: same message as a refused address');

$queries = [];
$phpErrors = [];
check(keyCheck('UNKNOWN', '198.51.100.1') === 401, 'unknown key: 401');
check($phpErrors === [], 'unknown key: no PHP notice or warning');
check(ApiController::$lastError === $refused, 'unknown key: same message as a refused address');

check(count($queries) === 1, 'one key lookup query of the plugin per key check');
check(strpos($queries[0], '"') === false, 'no double-quoted SQL literal (sql_mode=ANSI_QUOTES)');
check(strpos($queries[0], 'ipaddr') === false, 'address checked once, in PHP, not also in SQL');

$queries = [];
keyCheck("x' OR '1'='1", '198.51.100.1');
check(strpos($queries[0], "apikey='x\\' OR \\'1\\'=\\'1'") !== false, 'key goes through db_input()');

// osticket-api-endpoints, and api/wildcard.php of versions up to 2.0.1,
// check keys through this class
check(class_exists('WildcardApiController', false), 'WildcardApiController stays available');
if (class_exists('WildcardApiController', false)) {
    ApiController::$apiKey = 'WILD';
    ApiController::$remoteAddr = '198.51.100.1';
    $key = (new WildcardApiController())->requireApiKey();
    check($key instanceof API, 'WildcardApiController: wildcard key accepted from any address');
    ApiController::$apiKey = 'EXACT';
    check((new WildcardApiController())->requireApiKey() === 401, 'WildcardApiController: key of another address refused');
}

restore_error_handler();
finish();
