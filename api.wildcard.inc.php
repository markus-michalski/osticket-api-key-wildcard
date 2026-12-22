<?php
/**
 * Wildcard API Include
 *
 * Wildcard IP support (0.0.0.0) for the ticket API. Loaded by the route
 * the plugin registers on osTicket's API dispatcher, only when a request
 * below /api/wildcard/ arrives.
 *
 * SECURITY WARNING: Only use in development environments!
 */

require_once INCLUDE_DIR . 'class.api.php';
require_once INCLUDE_DIR . 'api.tickets.php';

// Load Format class for XSS prevention
require_once INCLUDE_DIR . 'class.format.php';

// Load plugin constants
require_once __DIR__ . '/class.PluginConstants.php';

/**
 * Get plugin configuration setting
 *
 * @param string $key Configuration key
 * @return mixed Configuration value or null
 */
function wildcard_getPluginConfig($key)
{
    // Find the plugin instance
    $pluginId = 'com.github.osticket:api-key-wildcard';
    $plugin = PluginManager::lookup($pluginId);

    if ($plugin && $plugin->isActive()) {
        $config = $plugin->getConfig();
        if ($config) {
            return $config->get($key);
        }
    }

    // Default values if plugin not found
    $defaults = [
        'log_wildcard_access' => true
    ];

    return $defaults[$key] ?? null;
}

/**
 * Id of the API key, whatever its IP address. osTicket keeps API keys
 * unique, so the address is checked once, by wildcard_isAuthorized().
 *
 * @param string $key Key sent in the X-API-Key header
 * @return int|null Id of the key, null if there is none
 */
function wildcard_getIdByKey($key)
{
    $id = null;
    $sql = 'SELECT id FROM ' . API_KEY_TABLE . ' WHERE apikey=' . db_input($key);

    if (($res = db_query($sql)) && db_num_rows($res)) {
        list($id) = db_fetch_row($res);
    }

    return $id;
}

/**
 * Whether a key with this IP address may be used from the remote address:
 * a wildcard key (0.0.0.0) from anywhere, any other key only from its own
 * address.
 *
 * @param string $keyIp IP address stored with the API key
 * @param string $remoteIp Address the request comes from
 */
function wildcard_isAuthorized($keyIp, $remoteIp): bool
{
    if ($keyIp === PluginConstants::WILDCARD_IP) {
        return true;
    }

    return $remoteIp !== '' && $keyIp === $remoteIp;
}

/**
 * Ticket API controller that validates the API key with wildcard support.
 *
 * Must not be named WildcardTicketApiController: api/wildcard.php of
 * versions up to 2.0.1 loads this file and declares that class itself.
 */
class WildcardRouteTicketApiController extends TicketApiController {

    /**
     * API key check that accepts wildcard keys (0.0.0.0) from any address.
     */
    function requireApiKey() {
        // Wildcard keys count only while the plugin and its instance are
        // active. Otherwise osTicket's own check applies (exact IP only).
        if (!class_exists('ApiKeyWildcardPlugin', false) || !ApiKeyWildcardPlugin::isRunning())
            return parent::requireApiKey();

        if (!($apiKey = $this->getApiKey()))
            return $this->exerr(401, __('Valid API key required'));

        $remoteIp = $this->getRemoteAddr();
        $key = API::lookup(wildcard_getIdByKey($apiKey));

        // One message for every refusal, the same as osTicket's
        if (!$key || !$key->isActive() || !wildcard_isAuthorized($key->getIPAddr(), $remoteIp))
            return $this->exerr(401, __('API key not found/active or source IP not authorized'));

        // Log wildcard usage for security auditing (respects plugin config)
        if ($key->getIPAddr() === PluginConstants::WILDCARD_IP
                && wildcard_getPluginConfig('log_wildcard_access')) {
            global $ost;
            // Sanitize remote IP to prevent XSS in admin logs
            $safeRemoteIp = Format::htmlchars(Format::sanitize($remoteIp));
            $ost->logDebug(
                'Wildcard API Key Used',
                sprintf('API key with wildcard IP (%s) was used from %s',
                    PluginConstants::WILDCARD_IP,
                    $safeRemoteIp
                )
            );
        }

        return $key;
    }
}
