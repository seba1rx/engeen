<?php

declare(strict_types=1);

/** Saves a Person through Eloquent in the test database. Run by ModelsTest. */

require_once __DIR__ . '/../../bootstrap.php';

$database = app()->conf->DB->environment->{app()->conf->DB->use}->database;
if ($database !== 'engeen_test') {
    fwrite(STDERR, "Refusing to touch database '{$database}': tests only use 'engeen_test'\n");
    exit(2);
}

$person = \App\Models\Person::create(['name' => 'Ada'])->fresh();

echo $person->created_at->format('Y-m-d H:i:s'), "\n";
