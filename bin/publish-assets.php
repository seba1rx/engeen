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
 * jQuery, the admin theme (assets/tpl/), SweetAlert2 and Icomoon icons used by
 * resources/engeen_templates/ are third-party and are NOT published here.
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

$say('info', "{$published} file(s) published. jQuery, the admin theme, SweetAlert2 and Icomoon are third-party: supply them yourself or trim the templates that need them.");
exit(0);
