<?php

require_once INCLUDE_DIR . 'class.plugin.php';
require_once __DIR__ . '/class.PluginConstants.php';
require_once __DIR__ . '/class.LegacyCleanup.php';

/**
 * API Key Wildcard Plugin
 *
 * Adds a separate API endpoint (/api/wildcard/tickets.json) that allows
 * API keys with IP address 0.0.0.0 to accept requests from any IP.
 *
 * This is useful for development environments where IP addresses change.
 *
 * SECURITY WARNING: Never use 0.0.0.0 API keys in production!
 *
 * The routes are registered on osTicket's API dispatcher through the 'api'
 * signal, which api/http.php sends for every API request. No file outside
 * the plugin directory is needed; osTicket's own api/.htaccess already
 * forwards /api/wildcard/... to http.php.
 *
 * Usage:
 *   POST /api/wildcard/tickets.json
 *   (instead of /api/tickets.json)
 */
class ApiKeyWildcardPlugin extends Plugin
{
    /** @var string */
    var $config_class = 'ApiKeyWildcardConfig';

    /** @var bool bootstrap() ran in this request: plugin and instance are active */
    private static $running = false;

    /** @var bool The 'api' signal is being sent for the wildcard sub-dispatcher */
    private static $forwarding = false;

    /**
     * @var PluginConfig|null Config of the bootstrapped instance. osTicket
     *     drops the plugin's side-loaded config right after bootstrap(), so
     *     it is kept here for the requests that follow.
     */
    private static $instanceConfig;

    /**
     * Only one instance of this plugin is needed: multiple instances would
     * all do the same thing. osTicket asks this before it adds an instance.
     *
     * @return bool
     */
    function isMultiInstance()
    {
        return false;
    }

    /**
     * Whether an active instance of this plugin was bootstrapped. osTicket
     * only bootstraps active plugins with an enabled instance.
     */
    static function isRunning(): bool
    {
        return self::$running;
    }

    /**
     * Setting "Log Wildcard API Access" of the bootstrapped instance. A value
     * that was never stored counts as its default, on. With several enabled
     * instances (added by versions up to 2.0.1) the last bootstrapped one
     * counts.
     */
    static function logsWildcardAccess(): bool
    {
        $value = self::$instanceConfig ? self::$instanceConfig->get('log_wildcard_access') : null;

        return $value === null ? true : (bool) $value;
    }

    /**
     * Bootstrap the plugin.
     * Registers the wildcard routes and runs the update check.
     *
     * @return void
     */
    function bootstrap()
    {
        if (!self::$running) {
            Signal::connect('api', [$this, 'registerRoutes'], 'Dispatcher');
            self::$running = true;
        }
        self::$instanceConfig = $this->getConfig();

        // Get current plugin version from plugin.php file
        $pluginInfo = include(__DIR__ . '/plugin.php');
        $currentVersion = $pluginInfo['version'];

        // Get installed version from config
        $installedVersion = $this->getConfig()->get('installed_version');

        // First activation, update or downgrade: any difference counts
        if ($installedVersion !== $currentVersion) {
            $this->performUpdate($installedVersion, $currentVersion);
        }
    }

    /**
     * Handler of the 'api' signal: add everything below /api/wildcard/ to
     * the dispatcher.
     *
     * @param Dispatcher $dispatcher osTicket's API dispatcher
     * @return void
     */
    function registerRoutes($dispatcher)
    {
        // Our own sub-dispatcher gets the other plugins' routes, not this one
        if (self::$forwarding) {
            return;
        }

        $dispatcher->append(url(PluginConstants::ROUTE_PATTERN, function ($path) {
            return $this->dispatchWildcard($path);
        }));
    }

    /**
     * Resolve a path below /api/wildcard/: the wildcard ticket route plus
     * whatever other plugins register through the 'api' signal, which may
     * also take over ticket creation. The dispatcher is only built for
     * wildcard requests, after all plugins are bootstrapped.
     *
     * @param string $path Path below /api/wildcard, with leading slash
     * @return mixed What the matched route returns
     */
    private function dispatchWildcard($path)
    {
        require_once __DIR__ . '/api.wildcard.inc.php';

        $routes = patterns('', url_post(PluginConstants::TICKET_PATTERN, function ($format) {
            $controller = new WildcardRouteTicketApiController();
            return $controller->create($format);
        }));

        self::$forwarding = true;
        Signal::send('api', $routes);
        self::$forwarding = false;

        // $path is already decoded and resolve() decodes once more
        return $routes->resolve(urlencode($path));
    }

    /**
     * Called when plugin is installed.
     * Creates the singleton instance and removes leftovers of older versions.
     *
     * osTicket ignores the return value and shows no message, so every
     * error goes to the PHP error log.
     *
     * @return bool Whether instance, cleanup and saving the version succeeded
     */
    function enable()
    {
        $instance = null;
        foreach ($this->getInstances() as $existing) {
            $instance = $existing;
            break;
        }

        // Auto-create instance for singleton plugin
        $complete = true;
        if (!$instance) {
            // log_wildcard_access must be named: the install request saves
            // the settings form, where a missing checkbox means "off"
            $instanceVars = [
                'name' => $this->getName(),
                'isactive' => 1,
                'notes' => 'Auto-created singleton instance',
                'log_wildcard_access' => 1
            ];

            // Must be an array: osTicket counts it while saving the instance
            // config, and on PHP 8 a null leaves the instance disabled
            $instanceErrors = [];
            $instance = $this->addInstance($instanceVars, $instanceErrors);
            if (!$instance) {
                error_log(PluginConstants::LOG_PREFIX . sprintf(
                    'Failed to auto-create instance: %s',
                    json_encode($instanceErrors)
                ));
                return false;
            }

            // osTicket returns the instance even when saving its settings failed
            if ($instanceErrors || !$instance->isEnabled()) {
                error_log(PluginConstants::LOG_PREFIX . sprintf(
                    'Failed to enable the auto-created instance, enable it in the admin panel: %s',
                    json_encode($instanceErrors)
                ));
                $complete = false;
            } else {
                error_log(PluginConstants::LOG_PREFIX . 'Auto-created singleton instance');
            }
        }

        // The version belongs in the instance config that bootstrap() reads
        $this->getConfig($instance);

        $pluginInfo = include(__DIR__ . '/plugin.php');

        return $this->performUpdate(null, $pluginInfo['version'], false) && $complete;
    }

    /**
     * Remove what older versions left behind and remember the version.
     * The version is only saved after a complete cleanup, so a failed one is
     * retried on later requests.
     *
     * @param string|null $fromVersion Previously installed version
     * @param string $toVersion New version from plugin.php
     * @param bool $throttleLog Log failed steps at most once per hour, for
     *     the retries on every request
     * @return bool Whether cleanup and saving succeeded; failures are logged
     */
    function performUpdate($fromVersion, $toVersion, $throttleLog = true)
    {
        $errors = (new LegacyCleanup(ROOT_DIR . 'api'))->run();

        if ($errors) {
            $this->logUpdateErrors($errors, $throttleLog);
            return false;
        }

        // set() returns null when the row could not be written
        if ($this->getConfig()->set('installed_version', $toVersion) === null) {
            $this->logUpdateErrors(
                [sprintf('Could not store the installed version v%s', $toVersion)],
                $throttleLog
            );
            return false;
        }

        if ($fromVersion) {
            error_log(PluginConstants::LOG_PREFIX . sprintf(
                'Version changed from v%s to v%s',
                $fromVersion,
                $toVersion
            ));
        } else {
            error_log(PluginConstants::LOG_PREFIX . sprintf('Installed v%s', $toVersion));
        }

        return true;
    }

    /**
     * Log failed update steps. Throttled to once per hour for the retries
     * on every request until the update succeeds. The throttle time is kept
     * in the config table, so it cannot hold while that table is unwritable.
     *
     * @param string[] $errors
     * @param bool $throttle
     * @return void
     */
    private function logUpdateErrors(array $errors, $throttle)
    {
        $config = $this->getConfig();
        if ($throttle && time() - (int) $config->get('cleanup_logged_at') < 3600) {
            return;
        }
        $config->set('cleanup_logged_at', time());

        foreach ($errors as $error) {
            error_log(PluginConstants::LOG_PREFIX . $error);
        }
    }
}

/**
 * Plugin configuration
 *
 * installed_version and cleanup_logged_at are kept in the same config, but
 * are no form fields: saving the form would overwrite them with the field
 * value, and when the instance is created osTicket writes them in a way
 * that makes the plugin's own set() fail in the same request.
 */
class ApiKeyWildcardConfig extends PluginConfig
{
    /**
     * @return array<string, FormField>
     */
    function getOptions()
    {
        return [
            'log_wildcard_access' => new BooleanField([
                'id' => 'log_wildcard_access',
                'label' => 'Log Wildcard API Access',
                'configuration' => [
                    'desc' => 'Write a warning to the system log for every request with a wildcard (0.0.0.0) API key, also for requests of the API Endpoints plugin'
                ],
                'default' => true
            ])
        ];
    }
}
