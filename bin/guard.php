<?php

declare(strict_types=1);

/**
 * Safety net of the legacy destructive scripts (bin/migrate.php, bin/seed.php).
 * Prefer `php bin/engeen migrate`, which is additive and tracked.
 *
 * - refuses to run in production (APP_ENV missing counts as production);
 * - names the database and asks you to type its name before going on.
 */

use Exhaust\Config\Env;
use Exhaust\Logging\CliLog;

function guardDestructiveScript(string $script, bool $destructive): void
{
    $use = app()->conf->DB->use;
    $database = (string) app()->conf->DB->environment->{$use}->database;
    $host = (string) app()->conf->DB->environment->{$use}->host;

    if (Env::isProduction()) {
        echo CliLog::error("{$script} refuses to run with APP_ENV=" . Env::environment() . " (set APP_ENV=local/development/testing, never on a real database).") . PHP_EOL;
        exit(1);
    }

    $what = $destructive ? 'DROP and re-create every table of' : 'insert seed rows into';
    echo CliLog::warning("{$script} will {$what} database '{$database}' on {$host}.") . PHP_EOL;

    if (!function_exists('posix_isatty') || !posix_isatty(STDIN)) {
        echo CliLog::error('It needs an interactive terminal to confirm.') . PHP_EOL;
        exit(1);
    }

    echo "Type the database name to confirm: ";
    if (trim((string) fgets(STDIN)) !== $database) {
        echo CliLog::error('Confirmation does not match, nothing was done.') . PHP_EOL;
        exit(1);
    }
}
