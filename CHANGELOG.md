# Changelog

All notable changes to this plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Nothing yet

### Changed
- **BREAKING:** `wildcard.php` is gone. The endpoint is now registered on osTicket's API dispatcher through the `api` signal, so nothing is copied into `api/` and `api/.htaccess` is not edited. The URLs `/api/wildcard/...` (and `/api/wildcard.php/...`) keep working with osTicket's standard API rewrite (#2). Check before updating:
  - NGINX: remove a `location` or rewrite that points to `api/wildcard.php` and make sure requests below `/api/` reach `http.php`
  - `api/` not writable for PHP: delete `api/wildcard.php` and the plugin's rules in `api/.htaccess` by hand
  - Plugin or instance inactive: the old files are removed only once it is active again
- The wildcard endpoint answers every refused key with osTicket's own message, `API key not found/active or source IP not authorized` (#10)

### Removed
- `wildcard.php`, `PluginInstaller`, `HtaccessManager` and the sample `.htaccess` (#2)

### Fixed
- After the update the plugin removes what older versions left behind: `api/wildcard.php` (only the plugin's own copy) and the blocks the plugin added to `api/.htaccess`. A failed step is retried and logged (#2)
- Enabling the plugin on PHP 8 no longer fails with an undefined `PREG_OFFSET_MATCH` constant, because the `.htaccess` editing is gone (#2)
- Only one instance of the plugin can be added: it now tells osTicket through `isMultiInstance()`, which osTicket asks, instead of `isSingleton()`, which it never asked. Instances added before are kept; one is enough, delete the others in the admin panel (#7)
- Enabling the plugin stores the installed version in the config of its instance, where the plugin reads it, so the first request after installing no longer runs the update a second time (#7)
- The instance the plugin creates on install is enabled again. On PHP 8, osTicket failed to save its settings and left it disabled, so the endpoint did not work until it was enabled by hand. The update does not change existing installs: if the instance is shown as disabled, enable it under Admin Panel → Manage → Plugins (#7)
- The installed version is no longer a field of the plugin settings. Saving the settings, and creating the instance on install, overwrote it with an empty value (#7)
- Every error while installing the plugin is written to the PHP error log, also when the same cleanup error was logged less than an hour ago. All log lines start with `[API Key Wildcard]`; the README says where to look (#6)
- From this version on, a later downgrade to this or a newer version also runs the update check, so cleanup and stored version follow any version change. Going back to 2.0.x needs uninstalling and installing the plugin again (#8)
- A failure to store the installed version is written to the PHP error log (#6)
- The key check of the wildcard endpoint works with MySQL's `sql_mode=ANSI_QUOTES` and no longer raises a PHP warning for an unknown key. It looks the key up once and checks the source address once. The global function `wildcard_getIdByKey($key, $ip)` is replaced by `wildcard_findKeyId($key)`, which does not check the address; `WildcardApiController` stays for the API Endpoints plugin (#10)
- Installing the plugin stores "Log Wildcard API Access" as on, its default; an install from the admin panel could save it as off. Existing installs keep their stored value, so check the setting after the update (#5, #7)
- The setting "Log Wildcard API Access" takes effect: switched off, requests with a wildcard key are no longer logged. Before, the plugin never found its own settings and always logged (#5)
- The log entry "Wildcard API Key Used" is a warning now and is stored in the system log (Admin Panel → Dashboard → System Logs) with osTicket's default log level; as a debug entry it needed log level Debug. It sends no alert e-mail. Every request with a wildcard key adds one entry, also requests of the API Endpoints plugin; switch the setting off if you do not want them. If several instances exist, the setting of the last enabled one counts, so delete the others (#5)

## [2.0.1] - 2025-12-16

### Fixed
- set installed_version in enable() method

## [2.0.0] - 2025-12-16

### Changed
- added zip-files to gitignore, deleted zip files
- refactor!: modular architecture with security fixes
- Auto-sync from Markus-PC
- Auto-sync from RTY-9618531788

## [1.1.0] - 2025-12-16

### Security
- Fixed XSS vulnerability in wildcard access logging (sanitize remote IP with Format::sanitize + Format::htmlchars)

### Added
- New PluginInstaller class for file operations (SRP)
- New HtaccessManager class for .htaccess modifications (SRP)
- New PluginConstants class to eliminate magic strings

### Changed
- Refactored main plugin class into modular components
- Eliminated ~100 lines of code duplication between enable() and performUpdate()
- Use __DIR__ constant instead of hardcoded plugin paths
- Config option log_wildcard_access is now properly respected
- Version bump to 1.1.0

### Fixed
- disable() now properly removes ALL .htaccess modifications (including MultiViews directive)
- Error handling improved (no more @ error suppression operator)

## [1.0.2] - 2025-11-08

### Changed
- added CC project instructions

### Fixed
- replace VisibilityConstraint with disabled field for installed_version
- Remove README-de.md check from CI

## [1.0.1] - 2025-11-05

### Changed
- Add CI and License badges to README
- Add GitHub Actions CI workflow
- Add release configuration files
## [1.0.0] - 2025-11-05

### Added
- Initial release of API Key Wildcard Plugin

### Changed
- Reset CHANGELOG for fresh 1.0.0 release
- Revise support and contributing sections in README
- Update links for documentation in README.md
