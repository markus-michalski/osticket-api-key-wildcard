<?php
require __DIR__ . '/bootstrap.php';
define('INCLUDE_DIR', __DIR__ . '/stubs/');
define('ROOT_DIR', tmpdir() . '/');
require __DIR__ . '/../class.ApiKeyWildcard.php';
require __DIR__ . '/../api.wildcard.inc.php';

$_SERVER['REQUEST_METHOD'] = 'POST';

check((new WildcardApiController())->requireApiKey() === 401, 'key check rejects while the plugin is not running');
check(!class_exists('WildcardTicketApiController', false), 'class name of the old api/wildcard.php stays free');

$plugin = new ApiKeyWildcardPlugin();
$plugin->getConfig()->set('installed_version', '999.0.0');
$plugin->bootstrap();
$plugin->bootstrap();
check(ApiKeyWildcardPlugin::isRunning(), 'running after bootstrap');

function resolve($path)
{
    $api = patterns('');
    Signal::send('api', $api);

    return $api->resolve($path);
}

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

finish();
