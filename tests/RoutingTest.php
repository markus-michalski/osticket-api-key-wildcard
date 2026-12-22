<?php

/**
 * Routes below /api/wildcard/, registered through the 'api' signal (#2).
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class RoutingTest extends PluginTestCase
{
    protected function setUp(): void
    {
        $this->loadPlugin();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        API::$rows = [
            1 => ['apikey' => 'WILD', 'ipaddr' => '0.0.0.0', 'isactive' => 1],
            2 => ['apikey' => 'EXACT', 'ipaddr' => '203.0.113.7', 'isactive' => 1],
        ];
        ApiController::$remoteAddr = '198.51.100.1';
        ApiController::$apiKey = 'WILD';
    }

    private function startPlugin(): void
    {
        PluginConfig::$store[''] = ['installed_version' => $this->version()];
        $plugin = new ApiKeyWildcardPlugin();
        $plugin->bootstrap();
        $plugin->bootstrap();
    }

    /**
     * What osTicket's API dispatcher returns for a path
     *
     * @return mixed
     */
    private function resolve(string $path)
    {
        $api = patterns('');
        Signal::send('api', $api);

        return $api->resolve($path);
    }

    public function testNothingRegisteredWhilePluginNotRunning(): void
    {
        $this->assertSame('core key check', (new WildcardRouteTicketApiController())->requireApiKey(), 'core key check applies while the plugin is not running');
        $this->assertFalse(class_exists('WildcardTicketApiController', false), 'class name of the old api/wildcard.php stays free');
        $this->assertFalse(ApiKeyWildcardPlugin::isRunning());
        $this->assertSame('URL not supported', $this->resolve('/wildcard/tickets.json'), 'no wildcard route before bootstrap');
    }

    public function testWildcardRoutes(): void
    {
        $this->startPlugin();
        $this->assertTrue(ApiKeyWildcardPlugin::isRunning(), 'running after bootstrap');

        ApiController::$apiKey = 'EXACT';
        $this->assertSame(401, $this->resolve('/wildcard/tickets.json'), 'wildcard ticket route: key of another address refused');
        ApiController::$apiKey = 'WILD';
        $this->assertSame('created json', $this->resolve('/wildcard/tickets.json'), 'wildcard ticket route');
        $this->assertSame('created xml', $this->resolve('/wildcard.php/tickets.xml'), 'script URL of older versions');
        $this->assertSame('URL not supported', $this->resolve('/tickets.json'), 'standard route untouched');
        $this->assertSame('URL not supported', $this->resolve('/wildcard/tickets/5.json'), 'unknown wildcard path');
    }

    public function testRoutesOfOtherPlugins(): void
    {
        $this->startPlugin();

        // Another plugin: takes over ticket creation and adds a route of its own
        Signal::connect('api', function ($dispatcher) {
            array_unshift($dispatcher->urls, url_post('^/tickets\.(?P<format>json)$', function () {
                return 'other create';
            }));
            $dispatcher->append(url('^/stats$', function () {
                return 'other stats';
            }));
        });

        $this->assertSame('other create', $this->resolve('/wildcard/tickets.json'), 'other plugin takes over ticket creation');
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assertSame('other stats', $this->resolve('/wildcard/stats'), 'other plugin routes are served below /wildcard/');
        $this->assertSame('URL not supported', $this->resolve('/wildcard/wildcard/stats'), 'wildcard route is not nested in itself');
    }

    public function testPathIsDecodedOnce(): void
    {
        $this->startPlugin();
        Signal::connect('api', function ($dispatcher) {
            $dispatcher->append(url('^/echo/(?P<value>.+)$', function ($value) {
                return $value;
            }));
        });

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assertSame('a%2Bb', $this->resolve('/wildcard/echo/a%252Bb'));
    }

    /** A failed cleanup is retried: the version is saved only after success */
    public function testFailedCleanupIsRetried(): void
    {
        mkdir(ROOT_DIR . 'api');
        $htaccess = ROOT_DIR . 'api/.htaccess';
        file_put_contents($htaccess, "RewriteRule ^wildcard/(.*)$ wildcard.php/\$1 [L,QSA]\n");
        PluginConfig::$store[''] = ['installed_version' => '1.0.0'];

        // A new plugin object per request, so the config rows are loaded again
        (new ApiKeyWildcardPlugin())->bootstrap();
        (new ApiKeyWildcardPlugin())->bootstrap();
        $this->assertSame('1.0.0', PluginConfig::$store['']['installed_version'], 'failed cleanup: version not saved');
        $this->assertSame(1, $this->logged('remaining rewrite rule'), 'failed cleanup: logged once per hour');

        unlink($htaccess);
        (new ApiKeyWildcardPlugin())->bootstrap();
        $this->assertSame($this->version(), PluginConfig::$store['']['installed_version'], 'cleanup retried and version saved');
    }
}
