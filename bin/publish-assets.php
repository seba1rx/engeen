<?php

declare(strict_types=1);

/**
 * Copies the framework frontend client (engeen.js + dialog drivers) from
 * vendor/seba1rx/exhaust/resources/js into public/assets/js.
 *
 * Run it after `composer update`: public/assets/js is committed, and
 * tests/AssetsTest.php fails when it differs from the installed vendor copy.
 * Standalone on purpose (no bootstrap): it works before .env exists, and a
 * missing dependency is reported but never aborts the run (exit code 0, so
 * it can sit in composer scripts).
 *
 * Also the browser clients of the optional packages, when they are installed:
 * seba1rx/exhaust-websocket (public/assets/js/exhaust-websocket/) and
 * seba1rx/tabmanager (public/assets/js/tabmanager/). Not installed: skipped.
 *
 * Third-party libraries (Bootstrap, SweetAlert2, centrifuge-js) are committed under
 * public/assets/libraries/ and are not touched here.
 */

$root = dirname(__DIR__);
$source = $root . '/vendor/seba1rx/exhaust/resources/js';
$target = $root . '/public/assets/js';

$say = static fn (string $level, string $text) => print("[{$level}] {$text}" . PHP_EOL);

if (!is_dir($source)) {
    $say('warn', "seba1rx/exhaust is not installed ({$source} not found): nothing published. Run `composer install` first.");
    exit(0);
}

if (!is_dir($target . '/drivers') && !mkdir($target . '/drivers', 0775, true) && !is_dir($target . '/drivers')) {
    $say('warn', "Could not create {$target}/drivers");
    exit(0);
}

$files = ['engeen.js' => $source . '/engeen.js'];
foreach (glob($source . '/drivers/*.js') ?: [] as $driver) {
    $files['drivers/' . basename($driver)] = $driver;
}

// optional packages (config "websocket" / "tabmanager"): published only when installed
foreach (optionalAssets($root) as $relative => $from) {
    if (is_file($from)) {
        $files[$relative] = $from;
    }
}
foreach (array_unique(array_map('dirname', array_keys($files))) as $dir) {
    if (!is_dir($target . '/' . $dir) && !mkdir($target . '/' . $dir, 0775, true) && !is_dir($target . '/' . $dir)) {
        $say('warn', "Could not create {$target}/{$dir}");
    }
}

$published = 0;
foreach ($files as $relative => $from) {
    if (!is_file($from)) {
        $say('warn', "Source not found, skipped: {$from}");
        continue;
    }
    if (@copy($from, $target . '/' . $relative)) {
        $say('ok', "Published {$relative}");
        $published++;
    } else {
        $say('warn', "Could not write {$target}/{$relative}");
    }
}

$say('info', "{$published} file(s) published.");
exit(0);

/**
 * Browser files of the optional packages, by target path under public/assets/js.
 * tests/AssetsTest.php checks the same files.
 *
 * @param string $root app root
 * @return array<string, string> relative target => source file
 */
function optionalAssets(string $root): array
{
    $ws = $root . '/vendor/seba1rx/exhaust-websocket/assets';

    return [
        'exhaust-websocket/exhaust-websocket.js' => $ws . '/exhaust-websocket.js',
        'exhaust-websocket/exhaust-websocket-engeen.js' => $ws . '/exhaust-websocket-engeen.js',
        'exhaust-websocket/exhaust-websocket-tabmanager.js' => $ws . '/exhaust-websocket-tabmanager.js',
        'tabmanager/seba1rx_tabmanagerclient.js' => $root . '/vendor/seba1rx/tabmanager/assets/seba1rx_tabmanagerclient.js',
    ];
}
