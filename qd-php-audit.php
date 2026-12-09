<?php
/**
 * qd-php-audit: a read-only PHP audit for one site.
 *
 * Prints the PHP version and the date its security fixes end, and the loaded extensions.
 * It reads files only. It writes nothing and makes no network calls.
 *
 *   php qd-php-audit.php [path-to-site] [--json]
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

function qd_audit($path)
{
    return array(
        'tool' => 'qd-php-audit',
        'path' => $path,
        'php' => qd_php_info(date('Y-m-d')),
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

if (PHP_SAPI === 'cli' && isset($argv) && realpath($argv[0]) === __FILE__) {
    exit(qd_main($argv));
}
