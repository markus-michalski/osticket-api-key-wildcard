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

    // Wildcard configuration
    const WILDCARD_IP = '0.0.0.0';

    // Route registered on osTicket's API dispatcher (path below /api)
    const ROUTE_PATTERN = '^/wildcard/tickets\.(?P<format>xml|json|email)$';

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
}
