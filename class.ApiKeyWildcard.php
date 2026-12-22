<?php

require_once INCLUDE_DIR . 'class.plugin.php';
require_once __DIR__ . '/class.PluginConstants.php';
require_once __DIR__ . '/class.LegacyCleanup.php';

/**
 * API Key Wildcard Plugin
 *
 * Adds a separate API route (/api/wildcard/tickets.json) that allows
 * API keys with IP address 0.0.0.0 to accept requests from any IP.
 *
 * This is useful for development environments where IP addresses change.
 *
 * SECURITY WARNING: Never use 0.0.0.0 API keys in production!
 *
 * The route is registered on osTicket's API dispatcher through the 'api'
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

    /** @var bool Route already connected in this request */
    private static $routeConnected = false;

    /**
     * Only one instance of this plugin is needed.
     * Multiple instances would all do the same thing.
     */
    function isSingleton()
    {
        return true;
    }

    /**
     * Get the LegacyCleanup instance for osTicket's api/ directory
     */
    private function getLegacyCleanup(): LegacyCleanup
    {
        return new LegacyCleanup(ROOT_DIR . 'api');
    }

    /**
     * Bootstrap the plugin.
     * Registers the wildcard route and runs the update check.
     */
    function bootstrap()
    {
        if (!self::$routeConnected) {
            Signal::connect('api', [$this, 'registerRoutes'], 'Dispatcher');
            self::$routeConnected = true;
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
     * Handler of the 'api' signal: add the wildcard route to the dispatcher.
     *
     * @param Dispatcher $dispatcher osTicket's API dispatcher
     */
    function registerRoutes($dispatcher)
    {
        $dispatcher->append(url_post(PluginConstants::ROUTE_PATTERN, function ($format) {
            require_once __DIR__ . '/api.wildcard.inc.php';
            $controller = new WildcardTicketApiController();
            return $controller->create($format);
        }));
    }

    /**
     * Called when plugin is enabled.
     * Creates the singleton instance and removes leftovers of older versions.
     */
    function enable()
    {
        // Auto-create instance for singleton plugin
        if ($this->isSingleton() && $this->getNumInstances() === 0) {
            $instanceVars = [
                'name' => $this->getName(),
                'isactive' => 1,
                'notes' => 'Auto-created singleton instance'
            ];

            if (!$this->addInstance($instanceVars, $instanceErrors)) {
                error_log(sprintf(
                    '[API Key Wildcard] Failed to auto-create instance: %s',
                    json_encode($instanceErrors)
                ));
                return $instanceErrors;
            }

            error_log('[API Key Wildcard] Auto-created singleton instance');
        }

        $errors = $this->getLegacyCleanup()->run();

        // Save current version in config
        $pluginInfo = include(__DIR__ . '/plugin.php');
        $this->getConfig()->set('installed_version', $pluginInfo['version'] ?? '1.0.0');

        return count($errors) === 0 ? true : $errors;
    }

    /**
     * Disable hook.
     * The route is registered in bootstrap(), so there is nothing to
     * unregister. Removes leftovers of older versions.
     */
    function disable()
    {
        foreach ($this->getLegacyCleanup()->run() as $error) {
            error_log('[API Key Wildcard] ' . $error);
        }

        return true;
    }

    /**
     * Perform update from old version to new version.
     * This is called automatically when bootstrap() detects a version change.
     *
     * @param string|null $fromVersion Previously installed version
     * @param string $toVersion New version from plugin.php
     * @return bool|array True on success, array of errors on failure
     */
    function performUpdate($fromVersion, $toVersion)
    {
        $errors = $this->getLegacyCleanup()->run();

        // Save installed version in config
        $this->getConfig()->set('installed_version', $toVersion);

        // Log update
        if (count($errors) === 0) {
            if ($fromVersion) {
                error_log(sprintf(
                    'API Key Wildcard Plugin: Updated from v%s to v%s',
                    $fromVersion,
                    $toVersion
                ));
            } else {
                error_log(sprintf('API Key Wildcard Plugin: Installed v%s', $toVersion));
            }
        } else {
            foreach ($errors as $error) {
                error_log('[API Key Wildcard] ' . $error);
            }
        }

        return count($errors) === 0 ? true : $errors;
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
