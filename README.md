# php-eol-audit

One read-only PHP file that tells you what a server and the site on it are running, so you know where you stand before PHP 8.2 security fixes end on 31 December 2026 and your host moves you on its own date.

It prints:

- the PHP version, and the date security fixes for that branch end (table from php.net, with the date we checked it)
- the loaded PHP extensions
- for WordPress: the core version, every plugin and theme with its version and its declared minimum PHP, and with WP-CLI, which plugins are active
- for Composer projects: Laravel, Symfony and Magento package versions from `composer.lock`, with the PHP version each one requires

What it never does: write a file, change a setting, open a network connection, or read your database (WP-CLI reads one option, the active plugin list). It runs on PHP 7.0 and newer, because the servers that need it most are the old ones. Read the code first; it is one file.

## Run it

```bash
curl -O https://raw.githubusercontent.com/QuantDesk-In/php-eol-audit/main/qd-php-audit.php
php qd-php-audit.php /path/to/site
```

With WP-CLI, from the WordPress root:

```bash
wp --require=qd-php-audit.php qd-audit
```

Add `--json` to either for machine-readable output. Then delete the file.

## Sample output

```
PHP 8.2.29
  Security fixes end: 2026-12-31 (https://www.php.net/supported-versions.php, checked 2026-12-09)
  Extensions: Core, curl, date, dom, json, mbstring, mysqli, openssl, ...

WordPress 6.4.3
  Plugins (3):
    akismet 5.3.1  requires PHP 7.2+
    hello 1.7.2
    old-slider 1.0
  Themes (1):
    twentytwentyfour 1.0
```

A plugin's `Requires PHP` is a minimum. Plugins don't declare a maximum, so a plugin that worked on 8.2 may still need fixes on 8.3 or 8.4. Test on a staging copy first.

## Tests

`tests/run.sh` runs the script on each fixture in `tests/fixtures/` and compares the JSON with `tests/expected/`. CI runs it on PHP 7.0, 7.4, 8.0, 8.2, 8.4 and 8.5.

## Who made it

Quantdesk upgrades PHP and WordPress sites for agencies at fixed prices: <https://quantdeskhq.com/php/agencies/>. Host dates for PHP 8.2: <https://quantdeskhq.com/tools/php-host-deadlines/>.

MIT licence.
