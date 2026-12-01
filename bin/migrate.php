<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Database\Migration;
use Exhaust\Logging\CliLog;

error_reporting(-1);
ini_set('display_errors', '1');

require_once __DIR__ . "/guard.php";
guardDestructiveScript("bin/migrate.php", destructive: true);

try {
    $use = app()->conf->DB->use;
    $exists = Migration::checkDB(app()->conf->DB->environment->{$use}->database);

    if ($exists) {
        Migration::down();
        Migration::up();
    } else {
        echo CliLog::error("Database does not exist. Create it first.") . PHP_EOL;
    }
} catch (\Exception $e) {
    if (str_contains($e->getMessage(), 'Unknown database')) {
        echo CliLog::error("Database does not exist. Create it first.") . PHP_EOL;
    } else {
        echo CliLog::error("Exception: " . $e->getMessage()) . PHP_EOL;
    }
}
