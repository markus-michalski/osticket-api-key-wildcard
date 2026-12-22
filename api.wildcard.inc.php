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
 * Wildcard-aware API key lookup
 * 
 * This function wraps the standard API::getIdByKey() with wildcard support
 */
function wildcard_getIdByKey($key, $ip='') {
    $sql='SELECT id FROM '.API_KEY_TABLE.' WHERE apikey='.db_input($key);
    
    // WILDCARD SUPPORT: Allow either exact IP match OR wildcard (0.0.0.0)
    if ($ip) {
        $sql .= ' AND (ipaddr=' . db_input($ip) . ' OR ipaddr="' . PluginConstants::WILDCARD_IP . '")';
    }

    if(($res=db_query($sql)) && db_num_rows($res))
        list($id) = db_fetch_row($res);

    return $id;
}

/**
 * Extended ApiController with wildcard support
 * 
 * This extends the core ApiController to support 0.0.0.0 as wildcard IP
 */
class WildcardApiController extends ApiController {
    
    /**
     * Require API key with wildcard support
     */
    function requireApiKey() {
        // Wildcard keys count only while the plugin and its instance are
        // active. Otherwise osTicket's own check applies (exact IP only).
        if (!class_exists('ApiKeyWildcardPlugin', false) || !ApiKeyWildcardPlugin::isRunning())
            return parent::requireApiKey();

        // Get API key from header
        if (!($api_key=$this->getApiKey()))
            return $this->exerr(401, __('Valid API key required'));
        
        // Use our wildcard-aware lookup
        $key_id = wildcard_getIdByKey($api_key, $this->getRemoteAddr());
        
        if (!$key_id) {
            return $this->exerr(401, __('API key not found or IP not authorized'));
        }
        
        // Load the API key object
        $key = API::lookup($key_id);
        
        if (!$key || !$key->isActive()) {
            return $this->exerr(401, __('API key not active'));
        }
        
        // Check IP - allow wildcard (0.0.0.0) as catch-all
        $keyIp = $key->getIPAddr();
        $remoteIp = $this->getRemoteAddr();

        if ($keyIp !== PluginConstants::WILDCARD_IP && $keyIp !== $remoteIp) {
            return $this->exerr(401, __('Source IP not authorized'));
        }

        // Log wildcard usage for security auditing (respects plugin config)
        if ($keyIp === PluginConstants::WILDCARD_IP) {
            // Check if logging is enabled in plugin config
            if (wildcard_getPluginConfig('log_wildcard_access')) {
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
        }
        
        return $key;
    }
}

/**
 * Ticket API controller that validates the API key with wildcard support.
 *
 * Must not be named WildcardTicketApiController: api/wildcard.php of
 * versions up to 2.0.1 loads this file and declares that class itself.
 */
class WildcardRouteTicketApiController extends TicketApiController {
    function requireApiKey() {
        $validator = new WildcardApiController();
        return $validator->requireApiKey();
    }
}
