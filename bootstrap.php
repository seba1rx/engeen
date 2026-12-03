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

// route middleware aliases (here, not in routes.php: route:cache skips routes.php)
\Exhaust\Http\Pipeline::alias('auth', \App\Middlewares\RequireAuth::class);
\Exhaust\Http\Pipeline::alias('credentials', \App\Middlewares\RequireCurrentCredentials::class);

$app = app();
$app->loadConfiguration($conf);

$isCLI = PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';

include APP_ROOT . '/config/eloquent.php';

date_default_timezone_set(env("APP_TIMEZONE", "America/Santiago"));

// One error funnel. Warnings and notices become exceptions (silenced @ is respected),
// every error line carries the user, and trackers are added as reporters (they run
// after the error_log default). Do not use set_exception_handler()/reportUsing().
\Exhaust\Exceptions\ErrorResponder::convertPhpErrors();
\Exhaust\Exceptions\ErrorResponder::withContext(static fn (): array => ['user' => \App\Support\AuthSession::userId()]);
// \Exhaust\Exceptions\ErrorResponder::addReporter(fn (\Throwable $e, \Exhaust\Request\Request $r, array $ctx) => \Sentry\captureException($e));

if ($isCLI) {
    // quiet by default so bin/engeen output stays clean (ENGEEN_VERBOSE=1 to see it)
    if (getenv("ENGEEN_VERBOSE")) {
        echo \Exhaust\Logging\CliLog::info("Bootstrapping from CLI — skipping session and template engine");
    }
} else {
    $app->init();

    // BEFORE activateSession(), via ini_set: sessionadmin/exhaust send the one session
    // cookie and take these parameters from PHP. Do not call setcookie()/header() for it.
    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");
    ini_set("session.cookie_samesite", "Lax");
    // ini_set("session.cookie_secure", "1"); // sessionadmin sets Secure by itself under HTTPS

    $engineSessionAdmin = new \Exhaust\Session\ExhaustSessionAdmin([
        'sessionLifetime' => $app->conf->session->sessionLifetime,
    ]);
    $engineSessionAdmin->activateSession();
    $app->sessionManager = $engineSessionAdmin;

    // Headers on every answer, errors included. No CSP here: the bundled templates
    // and engeen.js rely on inline scripts and eval; add one that fits your pages.
    $app->onResponse(static function (\Exhaust\Response\Response $response): void {
        $response->withHeaders([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ]);
    });
}
