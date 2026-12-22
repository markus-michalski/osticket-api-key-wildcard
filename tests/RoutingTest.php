<?php
require __DIR__ . '/bootstrap.php';
define('INCLUDE_DIR', __DIR__ . '/stubs/');
define('ROOT_DIR', tmpdir() . '/');
require __DIR__ . '/stubs/class.osticket.php';
require __DIR__ . '/../class.ApiKeyWildcard.php';
require __DIR__ . '/../api.wildcard.inc.php';

$_SERVER['REQUEST_METHOD'] = 'POST';

check((new WildcardRouteTicketApiController())->requireApiKey() === 'core key check', 'core key check applies while the plugin is not running');
check(!class_exists('WildcardTicketApiController', false), 'class name of the old api/wildcard.php stays free');

$version = (include __DIR__ . '/../plugin.php')['version'];
PluginConfig::$store[''] = ['installed_version' => $version];
$plugin = new ApiKeyWildcardPlugin();
$plugin->bootstrap();
$plugin->bootstrap();
check(ApiKeyWildcardPlugin::isRunning(), 'running after bootstrap');

function resolve($path)
{
    $api = patterns('');
    Signal::send('api', $api);

    return $api->resolve($path);
}

API::$rows = [
    1 => ['apikey' => 'WILD', 'ipaddr' => '0.0.0.0', 'isactive' => 1],
    2 => ['apikey' => 'EXACT', 'ipaddr' => '203.0.113.7', 'isactive' => 1],
];
ApiController::$remoteAddr = '198.51.100.1';
ApiController::$apiKey = 'EXACT';
check(resolve('/wildcard/tickets.json') === 401, 'wildcard ticket route: key of another address refused');
ApiController::$apiKey = 'WILD';
check(resolve('/wildcard/tickets.json') === 'created json', 'wildcard ticket route');
check(resolve('/wildcard.php/tickets.xml') === 'created xml', 'script URL of older versions');
check(resolve('/tickets.json') === 'URL not supported', 'standard route untouched');
check(resolve('/wildcard/tickets/5.json') === 'URL not supported', 'unknown wildcard path');

// Another plugin: takes over ticket creation and adds a route of its own
Signal::connect('api', function ($dispatcher) {
    array_unshift($dispatcher->urls, url_post('^/tickets\.(?P<format>json)$', function () {
        return 'other create';
    }));
    $dispatcher->append(url('^/stats$', function () {
        return 'other stats';
    }));
});

$_SERVER['REQUEST_METHOD'] = 'POST';
check(resolve('/wildcard/tickets.json') === 'other create', 'other plugin takes over ticket creation');
$_SERVER['REQUEST_METHOD'] = 'GET';
check(resolve('/wildcard/stats') === 'other stats', 'other plugin routes are served below /wildcard/');
check(resolve('/wildcard/wildcard/stats') === 'URL not supported', 'wildcard route is not nested in itself');

Signal::connect('api', function ($dispatcher) {
    $dispatcher->append(url('^/echo/(?P<value>.+)$', function ($value) {
        return $value;
    }));
});
check(resolve('/wildcard/echo/a%252Bb') === 'a%2Bb', 'path is decoded only once below /wildcard/');

// A failed cleanup is retried: the version is saved only after success
mkdir(ROOT_DIR . 'api');
$htaccess = ROOT_DIR . 'api/.htaccess';
file_put_contents($htaccess, "RewriteRule ^wildcard/(.*)$ wildcard.php/\$1 [L,QSA]\n");
ini_set('error_log', ROOT_DIR . 'error.log');
PluginConfig::$store['']['installed_version'] = '1.0.0';
// A new plugin object per request, so the config rows are loaded again
(new ApiKeyWildcardPlugin())->bootstrap();
(new ApiKeyWildcardPlugin())->bootstrap();
check(PluginConfig::$store['']['installed_version'] === '1.0.0', 'failed cleanup: version not saved');
check(substr_count(file_get_contents(ROOT_DIR . 'error.log'), 'remaining rewrite rule') === 1, 'failed cleanup: logged once per hour');
unlink($htaccess);
(new ApiKeyWildcardPlugin())->bootstrap();
check(PluginConfig::$store['']['installed_version'] === $version, 'cleanup retried and version saved');

finish();
