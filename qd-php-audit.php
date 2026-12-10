<?php
/**
 * qd-php-audit: a read-only PHP audit for one site.
 *
 * Prints the PHP version and the date its security fixes end, the loaded extensions, and for a
 * WordPress site its version, plugins and themes, and a composer.lock summary (Laravel, Symfony,
 * Magento and the PHP versions they require). It reads files only. It writes nothing and
 * makes no network calls.
 *
 *   php qd-php-audit.php [path-to-site] [--json]
 *   wp --require=qd-php-audit.php qd-audit [--json]     (also shows which plugins are active)
 *
 * Written in PHP 7.0 syntax so it runs on the old servers it is meant for.
 * MIT licence, Quantdesk Private Limited. https://github.com/QuantDesk-In/php-eol-audit
 */

// End of security support per PHP branch, from https://www.php.net/supported-versions.php
// and https://www.php.net/eol.php, checked on 2026-12-09.
const QD_EOL_SOURCE = 'https://www.php.net/supported-versions.php';
const QD_EOL_CHECKED = '2026-12-09';
function qd_php_eol()
{
    return array(
        '5.6' => '2018-12-31', '7.0' => '2019-01-10', '7.1' => '2019-12-01', '7.2' => '2020-11-30',
        '7.3' => '2021-12-06', '7.4' => '2022-11-28', '8.0' => '2023-11-26', '8.1' => '2025-12-31',
        '8.2' => '2026-12-31', '8.3' => '2027-12-31', '8.4' => '2028-12-31', '8.5' => '2029-12-31',
    );
}

function qd_php_info($today)
{
    $branch = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    $eol = qd_php_eol();
    $end = isset($eol[$branch]) ? $eol[$branch] : null;
    $ext = get_loaded_extensions();
    natcasesort($ext);
    return array(
        'version' => PHP_VERSION,
        'branch' => $branch,
        'security_fixes_end' => $end,
        'security_fixes_ended' => $end === null ? null : $end < $today,
        'eol_source' => QD_EOL_SOURCE,
        'eol_checked_on' => QD_EOL_CHECKED,
        'extensions' => array_values($ext),
    );
}

// "Plugin Name: x" style headers from the first 8 KB of a file, like WordPress reads them.
function qd_headers($file, $fields)
{
    $head = (string) @file_get_contents($file, false, null, 0, 8192);
    $out = array();
    foreach ($fields as $key => $label) {
        $out[$key] = preg_match('/^[ \t\/*#@]*' . preg_quote($label, '/') . ':(.*)$/mi', $head, $m) ? trim($m[1]) : null;
        if ($out[$key] === '') {
            $out[$key] = null;
        }
    }
    return $out;
}

// $active: list of active plugin files ("akismet/akismet.php"), or null when we can't know.
function qd_wordpress($root, $active)
{
    $version_file = $root . '/wp-includes/version.php';
    if (!is_file($version_file)) {
        return null;
    }
    $src = (string) file_get_contents($version_file);
    $wp = preg_match('/\$wp_version\s*=\s*[\'"]([^\'"]+)[\'"]/', $src, $m) ? $m[1] : null;
    $content = $root . '/wp-content';

    $plugins = array();
    $dir = $content . '/plugins';
    $entries = is_dir($dir) ? scandir($dir) : array();
    foreach ($entries as $e) {
        if ($e[0] === '.') {
            continue;
        }
        $files = is_dir("$dir/$e") ? glob("$dir/$e/*.php") : (substr($e, -4) === '.php' ? array("$dir/$e") : array());
        sort($files);
        foreach ($files as $f) {
            $h = qd_headers($f, array('name' => 'Plugin Name', 'version' => 'Version', 'requires_php' => 'Requires PHP'));
            if ($h['name'] === null) {
                continue;
            }
            $rel = substr($f, strlen($dir) + 1);
            $plugins[] = array(
                'slug' => is_dir("$dir/$e") ? $e : basename($e, '.php'),
                'name' => $h['name'],
                'version' => $h['version'],
                'requires_php' => $h['requires_php'],
                'active' => $active === null ? null : in_array($rel, $active, true),
            );
            break;
        }
    }

    $themes = array();
    $dir = $content . '/themes';
    $entries = is_dir($dir) ? scandir($dir) : array();
    foreach ($entries as $e) {
        if ($e[0] === '.' || !is_file("$dir/$e/style.css")) {
            continue;
        }
        $h = qd_headers("$dir/$e/style.css", array('name' => 'Theme Name', 'version' => 'Version', 'requires_php' => 'Requires PHP'));
        if ($h['name'] !== null) {
            $themes[] = array('slug' => $e, 'name' => $h['name'], 'version' => $h['version'], 'requires_php' => $h['requires_php']);
        }
    }
    return array('version' => $wp, 'plugins' => $plugins, 'themes' => $themes);
}

// Framework packages from composer.lock, with the PHP constraint each one declares.
function qd_composer($root)
{
    $file = $root . '/composer.lock';
    if (!is_file($file)) {
        return null;
    }
    $lock = json_decode((string) file_get_contents($file), true);
    if (!is_array($lock)) {
        return array('error' => 'composer.lock could not be read as JSON');
    }
    $out = array();
    $all = array_merge(isset($lock['packages']) ? $lock['packages'] : array(),
        isset($lock['packages-dev']) ? $lock['packages-dev'] : array());
    foreach ($all as $p) {
        $name = isset($p['name']) ? $p['name'] : '';
        if ($name === 'laravel/framework' || strpos($name, 'symfony/') === 0 || strpos($name, 'magento/') === 0) {
            $out[] = array(
                'name' => $name,
                'version' => isset($p['version']) ? $p['version'] : null,
                'requires_php' => isset($p['require']['php']) ? $p['require']['php'] : null,
            );
        }
    }
    usort($out, function ($a, $b) { return strcmp($a['name'], $b['name']); });
    $platform = isset($lock['platform']['php']) ? $lock['platform']['php'] : null;
    return array('requires_php' => $platform, 'packages' => $out);
}

function qd_audit($path, $active = null)
{
    return array(
        'tool' => 'qd-php-audit',
        'path' => $path,
        'php' => qd_php_info(date('Y-m-d')),
        'wordpress' => qd_wordpress($path, $active),
        'composer' => qd_composer($path),
    );
}

function qd_text($r)
{
    $p = $r['php'];
    $out = array();
    $out[] = 'PHP ' . $p['version'];
    if ($p['security_fixes_end'] === null) {
        $out[] = '  Security fixes end: not in our table (checked ' . $p['eol_checked_on'] . ')';
    } else {
        $out[] = '  Security fixes ' . ($p['security_fixes_ended'] ? 'ended' : 'end') . ': ' . $p['security_fixes_end']
            . ' (' . $p['eol_source'] . ', checked ' . $p['eol_checked_on'] . ')';
    }
    $out[] = '  Extensions: ' . implode(', ', $p['extensions']);
    $wp = $r['wordpress'];
    if ($wp !== null) {
        $out[] = '';
        $out[] = 'WordPress ' . ($wp['version'] === null ? '(version not found)' : $wp['version']);
        $out[] = '  Plugins (' . count($wp['plugins']) . '):';
        foreach ($wp['plugins'] as $pl) {
            $state = $pl['active'] === null ? '' : ($pl['active'] ? '  active' : '  inactive');
            $req = $pl['requires_php'] === null ? '' : '  requires PHP ' . $pl['requires_php'] . '+';
            $out[] = '    ' . $pl['slug'] . ' ' . ($pl['version'] === null ? '?' : $pl['version']) . $state . $req;
        }
        $out[] = '  Themes (' . count($wp['themes']) . '):';
        foreach ($wp['themes'] as $t) {
            $out[] = '    ' . $t['slug'] . ' ' . ($t['version'] === null ? '?' : $t['version']);
        }
    }
    $c = $r['composer'];
    if ($c !== null) {
        $out[] = '';
        if (isset($c['error'])) {
            $out[] = 'composer.lock: ' . $c['error'];
        } else {
            $out[] = 'composer.lock' . ($c['requires_php'] === null ? '' : ' (project requires PHP ' . $c['requires_php'] . ')');
            foreach ($c['packages'] as $p) {
                $out[] = '    ' . $p['name'] . ' ' . $p['version'] . ($p['requires_php'] === null ? '' : '  requires PHP ' . $p['requires_php']);
            }
            if (!$c['packages']) {
                $out[] = '    no Laravel, Symfony or Magento packages';
            }
        }
    }
    return implode("\n", $out) . "\n";
}

function qd_main($argv)
{
    $json = false;
    $path = null;
    foreach (array_slice($argv, 1) as $a) {
        if ($a === '--json') {
            $json = true;
        } elseif ($a === '-h' || $a === '--help') {
            fwrite(STDOUT, "Usage: php qd-php-audit.php [path-to-site] [--json]\n");
            return 0;
        } else {
            $path = $a;
        }
    }
    $path = $path === null ? getcwd() : $path;
    if (!is_dir($path)) {
        fwrite(STDERR, "Not a directory: $path\n");
        return 1;
    }
    $r = qd_audit(rtrim($path, '/'));
    fwrite(STDOUT, $json ? json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n" : qd_text($r));
    return 0;
}

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    WP_CLI::add_command('qd-audit', function ($args, $assoc) {
        $r = qd_audit(rtrim(ABSPATH, '/'), (array) get_option('active_plugins', array()));
        WP_CLI::line(isset($assoc['json']) ? json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : rtrim(qd_text($r)));
    });
} elseif (PHP_SAPI === 'cli' && isset($argv) && realpath($argv[0]) === __FILE__) {
    exit(qd_main($argv));
}
