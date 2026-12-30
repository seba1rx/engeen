<?php

declare(strict_types=1);

defined('APP_ROOT') || define('APP_ROOT', realpath(__DIR__));

// seba1rx/tabmanager (optional) answers /tabmanager/* from Composer's autoloader, with a native
// PHP session outside this app's session and middlewares. The app serves its tab routes itself
// (/tabs/*, App\Controllers\TabsController), so those stay off. Must run before the autoloader.
defined('TABMANAGER_ENDPOINTS') || define('TABMANAGER_ENDPOINTS', false);

require_once APP_ROOT . '/vendor/autoload.php';

// .env (and the process environment). Optional: without DB_* the app still boots
// (landing, documentation, login form, /health); data routes need a database.
\Exhaust\Config\Env::load(APP_ROOT);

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

$app = app();
$app->loadConfiguration($conf);

$isCLI = PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';

// Eloquent only with a database configured (DB_DATABASE): without it /ready has no
// database to check and the demo login answers 503 "Database not configured".
if (\App\Support\Database::isConfigured()) {
    include APP_ROOT . '/config/eloquent.php';
}

// Optional real time (config "websocket" and "tabmanager", both off by default): with a switch
// on and its package missing, this stops the boot with a message that says what to install.
try {
    \App\Support\Realtime::boot();
} catch (\App\Support\RealtimeNotReady $e) {
    if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
    throw $e;   // public/index.php answers 500 (and says why under php -S)
}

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

    // Cookie options (config/config.php "session"): Secure and SameSite are decided by
    // sessionadmin (^3.0.5). Secure: the request is HTTPS, or a proxy listed in
    // request.trusted_proxies (TRUSTED_PROXIES) sent X-Forwarded-Proto: https.
    $engineSessionAdmin = new \Exhaust\Session\ExhaustSessionAdmin([
        'sessionLifetime' => $app->conf->session->sessionLifetime,
        'secure' => $app->conf->session->secure ?? null,
        'sameSite' => $app->conf->session->sameSite ?? 'Lax',
        'trustedProxies' => array_values(array_filter((array) config('request.trusted_proxies', []), 'is_string')),
    ]);
    // tabmanager on: per-tab session data, cleaned up after cleanup_seconds of inactivity (with
    // websocket on, a tab still connected counts as alive). Set before activateSession(), which
    // runs the cleanup.
    $tabHandler = \App\Support\Realtime::tabHandler();
    if ($tabHandler !== null) {
        $engineSessionAdmin->setTabHandler($tabHandler);
        $engineSessionAdmin->autoCleanupTabs = max(0, (int) config('tabmanager.cleanup_seconds', 1800));
    }
    // not under request.api_prefixes: API clients get no session cookie
    if (\Exhaust\App::usesSession($app->request)) {
        $engineSessionAdmin->activateSession();
    }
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
    // inside the app, the dialog of a 401 goes to /login however it is closed
    $app->onResponse(new \App\Support\UnauthorizedLeadsToLogin());
}
