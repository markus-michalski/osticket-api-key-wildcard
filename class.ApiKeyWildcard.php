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
    var $config_class = 'ApiKeyWildcardConfig';

    /** @var bool bootstrap() ran in this request: plugin and instance are active */
    private static $running = false;

    /** @var bool The 'api' signal is being sent for the wildcard sub-dispatcher */
    private static $forwarding = false;

    /**
     * Only one instance of this plugin is needed: multiple instances would
     * all do the same thing. osTicket asks this before it adds an instance.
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
     * Bootstrap the plugin.
     * Registers the wildcard routes and runs the update check.
     */
    function bootstrap()
    {
        if (!self::$running) {
            Signal::connect('api', [$this, 'registerRoutes'], 'Dispatcher');
            self::$running = true;
        }

        // Get current plugin version from plugin.php file
        $pluginInfo = include(__DIR__ . '/plugin.php');
        $currentVersion = $pluginInfo['version'];

        // Get installed version from config
        $installedVersion = $this->getConfig()->get('installed_version');

        // First time activation or update needed?
        if (!$installedVersion || version_compare($installedVersion, $currentVersion, '<')) {
            $this->performUpdate($installedVersion, $currentVersion);
        }
    }

    /**
     * Handler of the 'api' signal: add everything below /api/wildcard/ to
     * the dispatcher.
     *
     * @param Dispatcher $dispatcher osTicket's API dispatcher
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
     * Called when plugin is enabled.
     * Creates the singleton instance and removes leftovers of older versions.
     */
    function enable()
    {
        $instance = null;
        foreach ($this->getInstances() as $existing) {
            $instance = $existing;
            break;
        }

        // Auto-create instance for singleton plugin
        if (!$instance) {
            $instanceVars = [
                'name' => $this->getName(),
                'isactive' => 1,
                'notes' => 'Auto-created singleton instance'
            ];

            $instance = $this->addInstance($instanceVars, $instanceErrors);
            if (!$instance) {
                error_log(sprintf(
                    '[API Key Wildcard] Failed to auto-create instance: %s',
                    json_encode($instanceErrors)
                ));
                return $instanceErrors;
            }

            error_log('[API Key Wildcard] Auto-created singleton instance');
        }

        // The version belongs in the instance config that bootstrap() reads
        $this->getConfig($instance);

        $pluginInfo = include(__DIR__ . '/plugin.php');

        return $this->performUpdate(null, $pluginInfo['version']);
    }

    /**
     * Remove what older versions left behind and remember the version.
     * The version is only saved after a complete cleanup, so a failed one is
     * retried on later requests.
     *
     * @param string|null $fromVersion Previously installed version
     * @param string $toVersion New version from plugin.php
     * @return bool|array True on success, array of errors on failure
     */
    function performUpdate($fromVersion, $toVersion)
    {
        $errors = (new LegacyCleanup(ROOT_DIR . 'api'))->run();

        if ($errors) {
            $this->logCleanupErrors($errors);
            return $errors;
        }

        $this->getConfig()->set('installed_version', $toVersion);

        if ($fromVersion) {
            error_log(sprintf(
                'API Key Wildcard Plugin: Updated from v%s to v%s',
                $fromVersion,
                $toVersion
            ));
        } else {
            error_log(sprintf('API Key Wildcard Plugin: Installed v%s', $toVersion));
        }

        return true;
    }

    /**
     * Log failed cleanup steps, at most once per hour: the cleanup is retried
     * on every request until it succeeds.
     */
    private function logCleanupErrors(array $errors)
    {
        $config = $this->getConfig();
        if (time() - (int) $config->get('cleanup_logged_at') < 3600) {
            return;
        }
        $config->set('cleanup_logged_at', time());

        foreach ($errors as $error) {
            error_log('[API Key Wildcard] ' . $error);
        }
    }
}

/**
 * Plugin configuration
 */
class ApiKeyWildcardConfig extends PluginConfig
{
    function getOptions()
    {
        return [
            'installed_version' => new TextboxField([
                'id' => 'installed_version',
                'label' => 'Installed Version',
                'configuration' => [
                    'desc' => 'Currently installed plugin version (auto-updated)',
                    'size' => 10,
                    'length' => 10
                ],
                'default' => '',
                'required' => false,
                'disabled' => true
            ]),
            'log_wildcard_access' => new BooleanField([
                'id' => 'log_wildcard_access',
                'label' => 'Log Wildcard API Access',
                'configuration' => [
                    'desc' => 'Log when a wildcard (0.0.0.0) API key is used via /api/wildcard/tickets.json'
                ],
                'default' => true
            ])
        ];
    }
}
