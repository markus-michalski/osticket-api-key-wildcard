<?php
/**
 * Wildcard API Include
 *
 * Wildcard IP support (0.0.0.0) for the ticket API. Loaded by the plugin's
 * route when a request below /api/wildcard/ arrives, and by the API
 * Endpoints plugin (osticket-api-endpoints) for its own routes. Keep the
 * file name and path.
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
 * Id of the API key, whatever its IP address. osTicket keeps API keys
 * unique, so the address is checked once, by wildcard_isAuthorized().
 *
 * @param string $key Key sent in the X-API-Key header
 * @return int|null Id of the key, null if there is none
 */
function wildcard_findKeyId($key)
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
 * The API key check with wildcard support, for any osTicket API controller.
 */
trait WildcardKeyCheck {

    /**
     * API key check that accepts wildcard keys (0.0.0.0) from any address.
     *
     * @return mixed The API key, or what osTicket's check or exerr() returns
     */
    function requireApiKey() {
        // Wildcard keys count only while the plugin and its instance are
        // active. Otherwise osTicket's own check applies (exact IP only).
        if (!class_exists('ApiKeyWildcardPlugin', false) || !ApiKeyWildcardPlugin::isRunning())
            return parent::requireApiKey();

        if (!($apiKey = $this->getApiKey()))
            return $this->exerr(401, __('Valid API key required'));

        $remoteIp = $this->getRemoteAddr();
        $key = API::lookup(wildcard_findKeyId($apiKey));

        // One message for every refusal, the same as osTicket's
        if (!$key || !$key->isActive() || !wildcard_isAuthorized($key->getIPAddr(), $remoteIp))
            return $this->exerr(401, __('API key not found/active or source IP not authorized'));

        // Log wildcard usage for security auditing, as set in the instance.
        // A warning is stored with osTicket's default log level (Warning);
        // a debug entry would need log level Debug. No alert e-mail.
        if ($key->getIPAddr() === PluginConstants::WILDCARD_IP
                && ApiKeyWildcardPlugin::logsWildcardAccess()) {
            global $ost;
            // Sanitize remote IP to prevent XSS in admin logs
            $safeRemoteIp = Format::htmlchars(Format::sanitize($remoteIp));
            $ost->logWarning(
                'Wildcard API Key Used',
                sprintf('API key with wildcard IP (%s) was used from %s',
                    PluginConstants::WILDCARD_IP,
                    $safeRemoteIp
                ),
                false
            );
        }

        return $key;
    }
}

/**
 * Public entry point to the wildcard key check: the API Endpoints plugin
 * (osticket-api-endpoints) creates it for its own routes, and so does
 * api/wildcard.php of versions up to 2.0.1 until that file is removed. Keep
 * the class name and requireApiKey().
 */
class WildcardApiController extends ApiController {
    use WildcardKeyCheck;
}

/**
 * Ticket API controller that validates the API key with wildcard support.
 *
 * Must not be named WildcardTicketApiController: api/wildcard.php of
 * versions up to 2.0.1 loads this file and declares that class itself.
 */
class WildcardRouteTicketApiController extends TicketApiController {
    use WildcardKeyCheck;
}
