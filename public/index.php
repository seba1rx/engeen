<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

set_exception_handler('globalExceptionHandler');

date_default_timezone_set('America/Santiago');
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');

app()->run();
