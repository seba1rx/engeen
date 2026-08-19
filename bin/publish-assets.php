<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Exhaust\Logging\CliLog;

error_reporting(-1);
ini_set('display_errors', '1');

/**
 * Copies the framework-provided frontend client (engeen.js + dialog drivers)
 * from vendor/seba1rx/exhaust/resources/js into public/assets/js.
 *
 * public/assets/* ships empty in this scaffold — everything else referenced
 * by resources/engeen_templates/ (jQuery, the Bootstrap admin theme under
 * assets/tpl/, SweetAlert2, Icomoon icons) is third-party and NOT published
 * by this script; supply those yourself or trim the templates that need them.
 */

$sourceJsFile   = APP_ROOT . '/vendor/seba1rx/exhaust/resources/js/engeen.js';
$sourceDrivers  = APP_ROOT . '/vendor/seba1rx/exhaust/resources/js/drivers';
$targetJsDir    = APP_ROOT . '/public/assets/js';
$targetDrivers  = $targetJsDir . '/drivers';

function copyOne(string $from, string $to): void
{
    if (!is_file($from)) {
        echo CliLog::error("Source file not found: {$from}") . PHP_EOL;
        return;
    }
    copy($from, $to);
    echo CliLog::success('Published ' . basename($to)) . PHP_EOL;
}

if (!is_dir($targetDrivers)) {
    mkdir($targetDrivers, 0775, true);
}

copyOne($sourceJsFile, $targetJsDir . '/engeen.js');

foreach (glob($sourceDrivers . '/*.js') as $driverFile) {
    copyOne($driverFile, $targetDrivers . '/' . basename($driverFile));
}

echo CliLog::warning(
    'Reminder: jQuery, the admin theme (assets/tpl/), SweetAlert2 and Icomoon icons ' .
    'referenced by resources/engeen_templates/ are third-party and were NOT published — ' .
    'supply them yourself or trim the templates that reference them.'
) . PHP_EOL;
