<?php

declare(strict_types=1);

defined('APP_ROOT') || define('APP_ROOT', realpath(__DIR__));

require_once APP_ROOT . '/vendor/autoload.php';

// .env (and the process environment): fails early listing what is missing
\Exhaust\Config\Env::load(APP_ROOT, required: ['DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD']);

include APP_ROOT . '/vendor/seba1rx/exhaust/src/Exceptions/handler.php';

include APP_ROOT . '/config/constants.php';

$conf = require APP_ROOT . '/config/config.php';

/**
 * Global accessor for the singleton App instance.
 *
 * @return \Exhaust\App
 */
function app(): \Exhaust\App
{
    return \Exhaust\App::getInstance();
}

/**
 * Shortcut to the loaded configuration object.
 *
 * @return object
 */
function conf(): object
{
    return app()->conf;
}

\Exhaust\Http\Pipeline::alias('auth', \App\Middlewares\RequireAuth::class);

$app = app();
$app->loadConfiguration($conf);

$isCLI = PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';

include APP_ROOT . '/config/eloquent.php';

if ($isCLI) {
    echo \Exhaust\Logging\CliLog::info("Bootstrapping from CLI — skipping session and template engine");
} else {
    $app->init();

    $engineSessionAdmin = new \Exhaust\Session\ExhaustSessionAdmin([
        'sessionLifetime' => $app->conf->session->sessionLifetime,
    ]);
    $engineSessionAdmin->activateSession();
    $app->sessionManager = $engineSessionAdmin;
}
