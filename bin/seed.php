<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Exhaust\Logging\CliLog;

error_reporting(-1);
ini_set('display_errors', '1');

require_once __DIR__ . "/guard.php";
guardDestructiveScript("bin/seed.php", destructive: false);

echo CliLog::warning("Check 'bin/seed.php' to review what data will be inserted");

$n_rows = 0;

function seed(array $modelData): void
{
    foreach ($modelData as $modelName => $data) {
        global $n_rows;
        $model = new $modelName();
        $tableName = $model->getTable();
        echo CliLog::info("Seeding table '{$tableName}'...");
        $n_rows += count($data);
        $model::insert($data);
    }
}

try {
    $modelData = [
        'App\Models\Gender' => [
            ['name' => 'Hombre'],
            ['name' => 'Mujer'],
            ['name' => 'Otro'],
        ],
        'App\Models\Person' => [
            [
                'created_at' => '2025-03-06 14:14:02',
                'updated_at' => '2025-03-06 14:14:02',
                'name' => 'Sebastián',
                'father_family_name' => 'Basilio',
                'mother_family_name' => 'Arenas',
                'birth_date' => '1985-05-21',
                'gender_id' => 1,
            ]
        ],
        'App\Models\UserProfile' => [
            ['name' => 'Developer'],
            ['name' => 'Admin'],
            ['name' => 'User'],
        ],
        'App\Models\User' => [
            [
                'created_at' => '2025-03-06 14:14:02',
                'updated_at' => '2025-03-06 14:14:02',
                'email' => 'sebastian.basilio.a@gmail.com',
                // plaintext is 'engeen' — hashed because User::checkCredentials() uses password_verify()
                'password' => \Exhaust\Security\Password::hash('engeen'),
                'person_id' => 1,
            ]
        ],
        'App\Models\UsersUserProfile' => [
            [
                'created_at' => '2025-03-06 14:14:02',
                'updated_at' => '2025-03-06 14:14:02',
                'user_id' => 1,
                'user_profile_id' => 1,
                'is_active' => true,
            ],
            [
                'created_at' => '2025-03-06 14:14:02',
                'updated_at' => '2025-03-06 14:14:02',
                'user_id' => 1,
                'user_profile_id' => 2,
                'is_active' => false,
            ],
            [
                'created_at' => '2025-03-06 14:14:02',
                'updated_at' => '2025-03-06 14:14:02',
                'user_id' => 1,
                'user_profile_id' => 3,
                'is_active' => false,
            ],
        ],
    ];

    seed($modelData);

    echo CliLog::success("Seeding finished — {$n_rows} rows inserted") . PHP_EOL;
} catch (\Exception $e) {
    if (str_contains($e->getMessage(), 'Unknown database')) {
        echo CliLog::error("Database does not exist. Run `php bin/engeen migrate` first.") . PHP_EOL;
    } else {
        echo CliLog::error($e->getMessage()) . PHP_EOL;
    }
}
