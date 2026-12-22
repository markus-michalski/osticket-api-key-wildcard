<?php

/**
 * The API key check of the wildcard endpoint (#10). PHP notices and
 * warnings fail a test (phpunit.xml.dist).
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class KeyCheckTest extends PluginTestCase
{
    protected function setUp(): void
    {
        $this->loadPlugin();
        API::$rows = [
            1 => ['apikey' => 'WILD', 'ipaddr' => '0.0.0.0', 'isactive' => 1],
            2 => ['apikey' => 'EXACT', 'ipaddr' => '203.0.113.7', 'isactive' => 1],
            3 => ['apikey' => 'OFF', 'ipaddr' => '0.0.0.0', 'isactive' => 0],
        ];
    }

    private function startPlugin(): void
    {
        PluginConfig::$store[''] = ['installed_version' => $this->version()];
        (new ApiKeyWildcardPlugin())->bootstrap();
    }

    /**
     * requireApiKey() of the route controller for one request
     *
     * @return mixed
     */
    private function keyCheck(?string $apiKey, string $remoteAddr)
    {
        ApiController::$apiKey = $apiKey;
        ApiController::$remoteAddr = $remoteAddr;
        ApiController::$lastError = null;

        return (new WildcardRouteTicketApiController())->requireApiKey();
    }

    public function testDecision(): void
    {
        $this->assertTrue(wildcard_isAuthorized('0.0.0.0', '203.0.113.7'), 'wildcard key: any address');
        $this->assertTrue(wildcard_isAuthorized('0.0.0.0', ''), 'wildcard key: also without an address');
        $this->assertTrue(wildcard_isAuthorized('203.0.113.7', '203.0.113.7'), 'exact key: same address');
        $this->assertFalse(wildcard_isAuthorized('203.0.113.7', '203.0.113.8'), 'exact key: other address refused');
        $this->assertFalse(wildcard_isAuthorized('', ''), 'empty key address and no remote address refused');
        $this->assertFalse(wildcard_isAuthorized('0.0.0.00', '203.0.113.7'), 'only the exact wildcard address counts');
    }

    public function testCoreCheckWhilePluginNotRunning(): void
    {
        $this->assertSame('core key check', $this->keyCheck('WILD', '198.51.100.1'));
    }

    public function testAcceptedKeys(): void
    {
        $this->startPlugin();

        $key = $this->keyCheck('WILD', '198.51.100.1');
        $this->assertInstanceOf(API::class, $key, 'wildcard key accepted from any address');
        $this->assertSame('0.0.0.0', $key->getIPAddr());

        $key = $this->keyCheck('EXACT', '203.0.113.7');
        $this->assertInstanceOf(API::class, $key, 'exact key accepted from its address');
        $this->assertSame('203.0.113.7', $key->getIPAddr());
    }

    public function testRefusedKeys(): void
    {
        $this->startPlugin();

        $GLOBALS['queries'] = [];
        $this->assertSame(401, $this->keyCheck(null, '198.51.100.1'), 'no key: 401');
        $this->assertSame('401 Valid API key required', ApiController::$lastError, 'no key: osTicket\'s message');
        $this->assertSame([], $GLOBALS['queries'], 'no key: no query');

        $this->assertSame(401, $this->keyCheck('EXACT', '198.51.100.1'), 'exact key from another address: 401');
        $refused = ApiController::$lastError;
        $this->assertSame('401 API key not found/active or source IP not authorized', $refused);

        $this->assertSame(401, $this->keyCheck('OFF', '198.51.100.1'), 'inactive key: 401');
        $this->assertSame($refused, ApiController::$lastError, 'inactive key: same message as a refused address');

        // A PHP notice or warning here fails the test
        $GLOBALS['queries'] = [];
        $this->assertSame(401, $this->keyCheck('UNKNOWN', '198.51.100.1'), 'unknown key: 401');
        $this->assertSame($refused, ApiController::$lastError, 'unknown key: same message as a refused address');

        $this->assertCount(1, $GLOBALS['queries'], 'one key lookup query of the plugin per key check');
        $this->assertStringNotContainsString('"', $GLOBALS['queries'][0], 'no double-quoted SQL literal (sql_mode=ANSI_QUOTES)');
        $this->assertStringNotContainsString('ipaddr', $GLOBALS['queries'][0], 'address checked once, in PHP, not also in SQL');
    }

    public function testKeyIsEscaped(): void
    {
        $this->startPlugin();

        $GLOBALS['queries'] = [];
        $this->keyCheck("x' OR '1'='1", '198.51.100.1');
        $this->assertStringContainsString("apikey='x\\' OR \\'1\\'=\\'1'", $GLOBALS['queries'][0], 'key goes through db_input()');
    }

    /**
     * osticket-api-endpoints, and api/wildcard.php of versions up to 2.0.1,
     * check keys through this class
     */
    public function testWildcardApiControllerStays(): void
    {
        $this->startPlugin();

        $this->assertTrue(class_exists('WildcardApiController', false), 'WildcardApiController stays available');

        ApiController::$apiKey = 'WILD';
        ApiController::$remoteAddr = '198.51.100.1';
        $this->assertInstanceOf(API::class, (new WildcardApiController())->requireApiKey(), 'wildcard key accepted from any address');

        ApiController::$apiKey = 'EXACT';
        $this->assertSame(401, (new WildcardApiController())->requireApiKey(), 'key of another address refused');
    }
}
