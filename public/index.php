<?php

declare(strict_types=1);

// Same root for the web server and for bin/engeen (Exhaust\Support\Paths reads it)
define('APP_ROOT', dirname(__DIR__));

// Only while booting (config, .env, DB, session): App::run() answers its own errors
// through ErrorResponder (reporters are registered in bootstrap.php).
set_exception_handler(static function (\Throwable $t): void {
    if (function_exists('globalExceptionHandler')) {
        globalExceptionHandler($t);
        return;
    }
    error_log('Bootstrap failed: ' . $t::class . ': ' . $t->getMessage());
    http_response_code(500);
    echo '<h1>500 Internal Server Error</h1>';
    // php -S is development only: say why the app did not boot (an invalid .env,
    // most of the time). Real web servers never get the message.
    if (PHP_SAPI === 'cli-server') {
        echo '<p>The app could not boot: <code>' . htmlspecialchars($t->getMessage(), ENT_QUOTES, 'UTF-8') . '</code></p>'
            . '<p>Check <code>.env</code> (see <code>.env.example</code>) and run <code>composer serve</code> again.</p>';
    }
});
require_once APP_ROOT . '/bootstrap.php';
restore_exception_handler();

// no Content-Type here: Exhaust sets the type of every response (html, json, redirect, curtains)
ini_set('display_errors', '0');

app()->run();
