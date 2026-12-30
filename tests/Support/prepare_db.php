<?php

declare(strict_types=1);

/**
 * Rebuilds the schema of the TEST database and inserts the test users.
 * Run as a subprocess by ServerTestCase with the test environment.
 *
 * It DROPS the tables (dropAllTables()), so it refuses to run on anything
 * that is not literally named engeen_test.
 */

require_once __DIR__ . '/../../bootstrap.php';

$database = app()->conf->DB->environment->{app()->conf->DB->use}->database;
if ($database !== 'engeen_test') {
    fwrite(STDERR, "Refusing to touch database '{$database}': tests only use 'engeen_test'\n");
    exit(2);
}

// start from an empty database, then the same migrations an app runs
\Illuminate\Database\Capsule\Manager::schema()->dropAllTables();
exec(escapeshellarg(PHP_BINARY) . " " . escapeshellarg(APP_ROOT . "/bin/engeen") . " migrate 2>&1", $out, $code);
if ($code !== 0) {
    fwrite(STDERR, "migrate failed: " . implode("\n", $out) . "\n");
    exit(3);
}

// the optional websocket package keeps its state in five tables (an app creates them with
// `php bin/engeen websocket:table` + migrate); the tests of the "on" mode need them
if (class_exists(\ExhaustWebsocket\Pdo\Schema::class)) {
    foreach (\ExhaustWebsocket\Pdo\Schema::create('ws_') as $sql) {
        \Illuminate\Database\Capsule\Manager::connection()->statement($sql);
    }
}

$users = [
    'alice@engeen.test' => 'correct horse',
    'num@engeen.test' => '123456',
    'zero@engeen.test' => '007',
    'bool@engeen.test' => 'TRUE',
    'dec@engeen.test' => '1.50',
];

foreach ($users as $email => $password) {
    \App\Models\User::insert([
        'email' => $email,
        'password' => \Exhaust\Security\Password::hash($password),
    ]);
}

echo "ok\n";
