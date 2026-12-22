<?php

/**
 * Install, instance handling, update check and error logging (#6, #7, #8).
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class LifecycleTest extends PluginTestCase
{
    protected function setUp(): void
    {
        $this->loadPlugin();
    }

    /** Value in the config table of the first instance */
    private function stored(string $key): ?string
    {
        return PluginConfig::$store['plugin.1.instance.1'][$key] ?? null;
    }

    /** Change a row behind the plugin's back */
    private function store(string $key, string $value): void
    {
        PluginConfig::$store['plugin.1.instance.1'][$key] = $value;
    }

    /**
     * The same installation as seen by a new request: osTicket loads plugin,
     * instances and their config rows again.
     */
    private function reload(ApiKeyWildcardPlugin $installed): ApiKeyWildcardPlugin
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
    private function nextRequest(ApiKeyWildcardPlugin $installed): void
    {
        $plugin = $this->reload($installed);
        $plugin->getConfig($plugin->instances[0]);
        $plugin->bootstrap();
    }

    private function installed(): ApiKeyWildcardPlugin
    {
        $plugin = new ApiKeyWildcardPlugin();
        $plugin->enable();

        return $plugin;
    }

    /** A rewrite rule of an old version the cleanup reports and does not edit */
    private function addChangedRule(): string
    {
        if (!is_dir(ROOT_DIR . 'api')) {
            mkdir(ROOT_DIR . 'api');
        }
        $htaccess = ROOT_DIR . 'api/.htaccess';
        file_put_contents($htaccess, "RewriteRule ^wildcard/(.*)$ wildcard.php/\$1 [L,QSA]\n");

        return $htaccess;
    }

    public function testOnlyOneInstance(): void
    {
        $this->assertFalse((new ApiKeyWildcardPlugin())->isMultiInstance());
    }

    public function testEnableCreatesTheInstance(): void
    {
        $plugin = new ApiKeyWildcardPlugin();
        $this->assertTrue($plugin->enable(), 'enable() reports success');
        $this->assertSame(1, $plugin->getNumInstances(), 'enable() creates the instance');
        $this->assertTrue($plugin->instances[0]->isEnabled(), 'enable() creates the instance enabled');
        $this->assertSame('1', $this->stored('log_wildcard_access'), 'enable() keeps access logging switched on');
        $this->assertSame(0, $this->logged('Failed to'), 'enable() logs no error on success');
        $this->assertSame($this->version(), $this->stored('installed_version'), 'version stored in the instance config');
        $this->assertFalse(isset(PluginConfig::$store['']['installed_version']), 'version not stored without a namespace');
        $this->assertSame(1, $this->logged('[API Key Wildcard] Installed v' . $this->version()), 'log lines share one prefix');

        $this->nextRequest($plugin);
        $this->assertSame(1, $this->logged('Installed v'), 'no second update run after a fresh install');
    }

    public function testEnableAgainReusesTheInstance(): void
    {
        $again = $this->reload($this->installed());
        $this->store('installed_version', '');
        $this->assertTrue($again->enable(), 'reports success');
        $this->assertSame(1, $again->getNumInstances(), 'existing instance reused');
        $this->assertSame($this->version(), $this->stored('installed_version'), 'version stored in its config');
        $this->assertFalse(isset(PluginConfig::$store['']['installed_version']), 'version not stored without a namespace');
    }

    public function testInstanceNotCreated(): void
    {
        $plugin = new ApiKeyWildcardPlugin();
        $plugin->addInstanceErrors = ['name' => 'Name already in use'];
        $this->assertFalse($plugin->enable(), 'enable() reports failure');
        $this->assertSame(1, $this->logged('[API Key Wildcard] Failed to auto-create instance: {"name":"Name already in use"}'), 'reason logged');
        $this->assertFalse(isset(PluginConfig::$store['']['installed_version']), 'no version stored');
    }

    public function testInstanceCreatedDisabled(): void
    {
        $plugin = new ApiKeyWildcardPlugin();
        $plugin->instanceUpdateErrors = ['err' => 'settings not saved'];
        $this->assertFalse($plugin->enable(), 'enable() reports failure');
        $this->assertSame(1, $this->logged('[API Key Wildcard] Failed to enable the auto-created instance, enable it in the admin panel: {"err":"settings not saved"}'), 'reason logged');
        $this->assertSame($this->version(), $this->stored('installed_version'), 'cleanup still done');
    }

    public function testInstanceDisabledWithoutAnError(): void
    {
        $plugin = new ApiKeyWildcardPlugin();
        $plugin->instanceStaysDisabled = true;
        $this->assertFalse($plugin->enable(), 'enable() reports failure');
        $this->assertSame(1, $this->logged('[API Key Wildcard] Failed to enable the auto-created instance, enable it in the admin panel: []'), 'logged');
    }

    public function testVersionNotWritableOnEnable(): void
    {
        PluginConfig::$failingKeys = ['installed_version'];
        $this->assertFalse((new ApiKeyWildcardPlugin())->enable(), 'enable() reports failure');
        $this->assertSame(1, $this->logged('[API Key Wildcard] Could not store the installed version v' . $this->version()), 'logged');
    }

    public function testFailedCleanupOnEnable(): void
    {
        $this->addChangedRule();
        $plugin = new ApiKeyWildcardPlugin();
        $plugin->enable();
        $this->assertFalse($this->reload($plugin)->enable(), 'enable() reports failure');
        $this->assertSame(2, $this->logged('[API Key Wildcard] Please remove the remaining rewrite rule'), 'logged on every enable()');
        $this->assertNull($this->stored('installed_version'), 'no version stored');
    }

    public function testUpdateCheckOnEveryRequest(): void
    {
        $plugin = $this->installed();

        $this->store('installed_version', '999.0.0');
        $this->nextRequest($plugin);
        $this->assertSame($this->version(), $this->stored('installed_version'), 'downgrade: update runs and stores the version');
        $this->assertSame(1, $this->logged('Version changed from v999.0.0 to v' . $this->version()), 'downgrade: logged');

        $runs = $this->logged('Version changed');
        $this->nextRequest($plugin);
        $this->assertSame($runs, $this->logged('Version changed'), 'same version: no update run');
    }

    /** Versions up to 2.0.1 saved the version field of the settings form empty */
    public function testEmptyVersionRunsTheUpdate(): void
    {
        $plugin = $this->installed();
        $this->store('installed_version', '');
        $this->nextRequest($plugin);
        $this->assertSame($this->version(), $this->stored('installed_version'));
    }

    public function testFailedUpdateIsRetried(): void
    {
        $plugin = $this->installed();
        $this->store('installed_version', '1.0.0');
        $htaccess = $this->addChangedRule();
        $this->nextRequest($plugin);
        $this->assertSame('1.0.0', $this->stored('installed_version'), 'version not saved');

        unlink($htaccess);
        $this->nextRequest($plugin);
        $this->assertSame($this->version(), $this->stored('installed_version'), 'retried on the next request');
    }

    public function testVersionNotWritableIsLoggedOncePerHour(): void
    {
        $plugin = $this->installed();
        $this->store('installed_version', '1.0.0');
        PluginConfig::$failingKeys = ['installed_version'];
        $before = $this->logged('Could not store the installed version');
        $this->nextRequest($plugin);
        $this->nextRequest($plugin);
        $this->assertSame($before + 1, $this->logged('Could not store the installed version'));
    }
}
