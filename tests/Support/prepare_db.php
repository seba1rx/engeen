<?php

declare(strict_types=1);

/**
 * Rebuilds the schema of the TEST database and inserts the test users.
 * Run as a subprocess by ServerTestCase with the test environment.
 *
 * It DROPS the tables (Migration::down()), so it refuses to run on anything
 * that is not literally named engeen_test.
 */

require_once __DIR__ . '/../../bootstrap.php';

$database = app()->conf->DB->environment->{app()->conf->DB->use}->database;
if ($database !== 'engeen_test') {
    fwrite(STDERR, "Refusing to touch database '{$database}': tests only use 'engeen_test'\n");
    exit(2);
}

ob_start();
\Database\Migration::down();
\Database\Migration::up();
ob_end_clean();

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
        'password' => password_hash($password, PASSWORD_DEFAULT),
    ]);
}

echo "ok\n";
