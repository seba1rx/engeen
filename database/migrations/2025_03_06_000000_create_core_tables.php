<?php

declare(strict_types=1);

use Exhaust\DB\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * Core tables of the skeleton. Run with `php bin/engeen migrate` (additive and
 * tracked: it never drops anything that already ran, unlike bin/migrate.php).
 */
return new class extends Migration {
    public function up(): void
    {
        $this->schema()->create('genders', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 30);
        });

        $this->schema()->create('people', function (Blueprint $table) {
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

        $this->schema()->create('users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->timestamps();
            $table->string('email', 100)->unique();
            // password_hash() output: 255 leaves room for future algorithms (60 only fits bcrypt)
            $table->string('password', 255);
            $table->string('user_image')->default('male_avatar.png');
            $table->bigInteger('person_id')->unsigned()->nullable();

            $table->foreign('person_id')->references('id')->on('people')->onUpdate('cascade')->onDelete('restrict');
        });

        $this->schema()->create('user_profiles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 50);
            $table->string('description', 250)->nullable();
        });

        $this->schema()->create('users_user_profiles', function (Blueprint $table) {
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
    }

    public function down(): void
    {
        $this->schema()->dropIfExists('users_user_profiles');
        $this->schema()->dropIfExists('users');
        $this->schema()->dropIfExists('people');
        $this->schema()->dropIfExists('user_profiles');
        $this->schema()->dropIfExists('genders');
    }
};
