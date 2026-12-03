<?php

// Development router for `php -S` (see `composer serve`): existing files under
// public/ are served as they are, everything else goes to public/index.php.
// php -S is for development only, never for production.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = $_SERVER['DOCUMENT_ROOT'] . $path;

if ($path !== '/' && is_file($file)) {
    return false;
}

require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
