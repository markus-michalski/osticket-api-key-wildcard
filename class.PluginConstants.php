<?php
/**
 * Plugin Constants
 *
 * Centralizes all magic strings and configuration values.
 * Eliminates hardcoded strings throughout the plugin.
 */
class PluginConstants
{
    // Plugin identification
    const PLUGIN_SLUG = 'api-key-wildcard';

    // Prefix of every line the plugin writes to the PHP error log
    const LOG_PREFIX = '[API Key Wildcard] ';

    // Wildcard configuration
    const WILDCARD_IP = '0.0.0.0';

    // Routes on osTicket's API dispatcher (paths below /api). wildcard.php
    // was the script name used by versions up to 2.0.1 and keeps working.
    const ROUTE_PATTERN = '^/wildcard(?:\.php)?(?P<path>/.*)$';
    const TICKET_PATTERN = '^/tickets\.(?P<format>xml|json|email)$';

    // Leftovers of plugin versions up to 2.0.1, removed by LegacyCleanup
    const LEGACY_ENDPOINT_FILE = 'wildcard.php';
    const LEGACY_ENDPOINT_MARKER = 'Part of: API Key Wildcard Plugin';
    const LEGACY_MULTIVIEWS_COMMENT = '# Disable MultiViews for wildcard endpoint (prevents mod_negotiation)';
    const LEGACY_MULTIVIEWS = 'Options -MultiViews';
    const LEGACY_WILDCARD_COMMENTS = [
        '# Wildcard API endpoint (must come BEFORE the default rule)',
        '# Rewrites: /api/wildcard/tickets.json -> /api/wildcard.php/tickets.json',
    ];
    const LEGACY_DEFAULT_COMMENT = '# Default API endpoint (standard osTicket)';
    const LEGACY_SAMPLE_PATH_INFO = [
        '# Enable PATH_INFO for wildcard.php',
        '# This is needed so Apache accepts URLs like wildcard.php/tickets.json',
        'AcceptPathInfo On',
    ];
}
