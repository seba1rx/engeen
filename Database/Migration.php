<?php

namespace Database;

use Illuminate\Database\Capsule\Manager;
use Exhaust\Logging\CliLog;

class Migration
{

    public static function checkDB(string $db_name): bool
    {
        $statement = "
            SELECT IF((
                SELECT EXISTS(
                    SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '{$db_name}'
                ) = 1
            ), 1, 0) AS EXISTE;
        ";

        $row = Manager::selectOne($statement);
        return $row->EXISTE == 1;
    }

    public static function up(): void
    {
        Manager::schema()->create('genders', function ($table) {
            $table->bigIncrements('id');
            $table->string('name', 30);
        });
        echo CliLog::success("Table 'genders' migrated");

        Manager::schema()->create('people', function ($table) {
            $table->bigIncrements('id');
            $table->timestamps();
            $table->string('name', 30);
            $table->string('other_names', 50)->nullable();
            $table->string('father_family_name', 30)->nullable();
            $table->string('mother_family_name', 30)->nullable();
            $table->date('birth_date')->nullable();
            $table->bigInteger('gender_id')->unsigned()->nullable();
            $table->string('address', 200)->nullable();

            $table->foreign('gender_id')->references('id')->on('genders')->onUpdate('cascade')->onDelete('restrict');
        });
        echo CliLog::success("Table 'people' migrated");

        Manager::schema()->create('users', function ($table) {
            $table->bigIncrements('id');
            $table->timestamps();
            $table->string('email', 100)->unique();
            $table->string('password', 60);
            $table->string('user_image')->default('male_avatar.png');
            $table->bigInteger('person_id')->unsigned()->nullable();

            $table->foreign('person_id')->references('id')->on('people')->onUpdate('cascade')->onDelete('restrict');
        });
        echo CliLog::success("Table 'users' migrated");

        Manager::schema()->create('user_profiles', function ($table) {
            $table->bigIncrements('id');
            $table->string('name', 50);
            $table->string('description', 250)->nullable();
        });
        echo CliLog::success("Table 'user_profiles' migrated");

        Manager::schema()->create('users_user_profiles', function ($table) {
            $table->bigIncrements('id');
            $table->timestamps();
            $table->bigInteger('user_id')->unsigned();
            $table->bigInteger('user_profile_id')->unsigned();
            $table->boolean('is_active')->default(true);

            $table->index('is_active');
            $table->unique(['user_id', 'user_profile_id']);
            $table->foreign('user_id')->references('id')->on('users')->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('user_profile_id')->references('id')->on('user_profiles')->onUpdate('cascade')->onDelete('restrict');
        });
        echo CliLog::success("Table 'users_user_profiles' migrated");

        echo "Remember to run seed.php to populate the DB" . PHP_EOL;
    }

    public static function down(): void
    {
        echo CliLog::warning("Running down(), dropping all tables") . PHP_EOL;

        Manager::schema()->dropIfExists('users_user_profiles');
        Manager::schema()->dropIfExists('users');
        Manager::schema()->dropIfExists('people');
        Manager::schema()->dropIfExists('user_profiles');
        Manager::schema()->dropIfExists('genders');
    }
}
