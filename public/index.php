<?php

declare(strict_types=1);

// Same root for the web server and for bin/engeen (Exhaust\Support\Paths reads it)
define('APP_ROOT', dirname(__DIR__));

require_once APP_ROOT . '/bootstrap.php';

// Only for errors raised while booting (config, DB, session): the errors of
// App::run() are answered by Exhaust's ErrorResponder, see bootstrap.php to report them.
set_exception_handler('globalExceptionHandler');

// no Content-Type here: Exhaust sets the type of every response (html, json, redirect, curtains)
ini_set('display_errors', '0');

app()->run();
