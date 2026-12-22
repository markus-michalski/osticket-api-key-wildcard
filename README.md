# API Key Wildcard Plugin

[![CI](https://github.com/markus-michalski/osticket-api-key-wildcard/workflows/CI/badge.svg)](https://github.com/markus-michalski/osticket-api-key-wildcard/actions)
[![License: GPL v2 or later](https://img.shields.io/badge/License-GPL%20v2%2B-blue.svg)](./LICENSE)

📚 **[Documentation & FAQ (English)](https://faq.markus-michalski.net/en/osticket/api-key-wildcard)**

📚 **[Dokumentation & FAQ (Deutsch)](https://faq.markus-michalski.net/de/osticket/api-key-wildcard)**

The plugin adds a second ticket API endpoint to osTicket, `/api/wildcard/tickets.json`, where API keys with the IP address `0.0.0.0` are accepted from any IP address. The plugin itself does not change osTicket's standard API.

## ⚠️ Security Warning

**Only use wildcard API keys (0.0.0.0) in development environments!** In production, bind every API key to a specific IP address.

**With the API Endpoints plugin enabled, wildcard keys also work on the standard URLs** such as `/api/tickets.json`: API Endpoints takes over that route and uses the wildcard check.

## Requirements

- **osTicket**: 1.18.0–1.18.5
- **PHP**: 7.4, 8.0, 8.1, 8.2 or 8.3
- **Web server**: requests below `/api/wildcard/` must reach osTicket's `api/http.php`. On Apache, the `api/.htaccess` shipped with osTicket does this. On NGINX, check that the `location` or rewrite that passes the API to `api/http.php` also matches `/api/wildcard/`; one limited to paths such as `^/api/(?:tickets|tasks)` does not. The plugin changes no web server configuration.

## Installation

Install the plugin into the folder `include/plugins/api-key-wildcard`. Keep this folder name: the API Endpoints plugin loads the wildcard check from there.

```bash
# ZIP from the releases of this repository:
# https://github.com/markus-michalski/osticket-api-key-wildcard/releases
unzip api-key-wildcard-vX.Y.Z.zip
cp -r api-key-wildcard /path/to/osticket/include/plugins/

# or with git
git clone https://github.com/markus-michalski/osticket-api-key-wildcard.git \
    /path/to/osticket/include/plugins/api-key-wildcard
```

Then install and enable "API Key Wildcard Support" under **Admin Panel** → **Manage** → **Plugins**.

osTicket shows no message when the plugin's setup fails. Look in the PHP error log of your web server for lines starting with `[API Key Wildcard]`.

API keys, usage, configuration, updates and troubleshooting are described in the [documentation](https://faq.markus-michalski.net/en/osticket/api-key-wildcard).

## License

Released under the GNU General Public License, version 2 or (at your option) any later version. See [LICENSE](./LICENSE).

## Support

Questions and bug reports: [GitHub Issues](https://github.com/markus-michalski/osticket-api-key-wildcard/issues)

If the plugin saves you time, I'd appreciate a small donation: [![Donate](https://img.shields.io/badge/Donate-PayPal-blue.svg)](https://paypal.me/tondiar)

## Changelog

See [CHANGELOG.md](./CHANGELOG.md).
