<?php

declare(strict_types=1);

define('APP_ROOT', realpath(__DIR__));

require_once APP_ROOT . '/vendor/autoload.php';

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
