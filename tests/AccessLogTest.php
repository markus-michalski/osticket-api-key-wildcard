<?php

/**
 * Setting "Log Wildcard API Access" and the system log entry (#5). PHP
 * notices and warnings fail a test (phpunit.xml.dist).
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class AccessLogTest extends PluginTestCase
{
    protected function setUp(): void
    {
        $this->loadPlugin();
        API::$rows = [
            1 => ['apikey' => 'WILD', 'ipaddr' => '0.0.0.0', 'isactive' => 1],
            2 => ['apikey' => 'EXACT', 'ipaddr' => '203.0.113.7', 'isactive' => 1],
        ];
    }

    /**
     * One API request: osTicket bootstraps the plugin with the config of its
     * enabled instance side-loaded, then drops that config again
     * (PluginManager::bootstrap()). Returns the stored system log entries.
     *
     * @param string|null $setting Stored value of "Log Wildcard API Access",
     *     null when the row was never written
     * @return array<int, array{0: int, 1: string, 2: string, 3: bool}>
     */
    private function request(?string $setting, string $apiKey = 'WILD', string $remoteAddr = '198.51.100.1'): array
    {
        $rows = ['installed_version' => $this->version()];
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

        $GLOBALS['ost']->log = [];
        ApiController::$apiKey = $apiKey;
        ApiController::$remoteAddr = $remoteAddr;
        (new WildcardRouteTicketApiController())->requireApiKey();

        return $GLOBALS['ost']->log;
    }

    public function testSettingOn(): void
    {
        $log = $this->request('1');
        $this->assertCount(1, $log, 'entry stored with the default system log level');
        $this->assertSame('Wildcard API Key Used', $log[0][1], 'entry title');
        $this->assertStringContainsString('from 198.51.100.1', $log[0][2], 'entry names the source address');
        $this->assertFalse($log[0][3], 'no alert e-mail');
    }

    public function testSourceAddressIsEscaped(): void
    {
        $log = $this->request('1', 'WILD', '<script>x</script>');
        $this->assertCount(1, $log);
        $this->assertStringNotContainsString('<script', $log[0][2]);
    }

    public function testSettingOff(): void
    {
        $this->assertSame([], $this->request('0'), 'setting off: no entry');
        $this->assertSame([], $this->request(''), 'setting saved empty by older versions: off, no entry');
    }

    public function testSettingNeverStoredIsOn(): void
    {
        $this->assertCount(1, $this->request(null));
    }

    public function testKeyWithItsOwnAddressIsNotLogged(): void
    {
        $this->assertSame([], $this->request('1', 'EXACT', '203.0.113.7'));
    }

    /** The instance config of the latest bootstrap counts, not one cached before */
    public function testChangedSettingTakesEffectOnTheNextRequest(): void
    {
        $this->request('1');
        $this->assertSame([], $this->request('0'), 'switched off');
        $this->assertCount(1, $this->request('1'), 'switched on again');
    }
}
