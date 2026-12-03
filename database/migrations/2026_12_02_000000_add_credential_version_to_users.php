<?php

declare(strict_types=1);

use Exhaust\DB\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * credential_version grows on every password change or reset; sessions opened
 * with an older value are ended by the `credentials` middleware
 * (Exhaust\Security\CredentialVersion).
 */
return new class extends Migration {
    public function up(): void
    {
        $this->schema()->table('users', function (Blueprint $table) {
            $table->unsignedInteger('credential_version')->default(1)->after('password');
        });
    }

    public function down(): void
    {
        $this->schema()->table('users', function (Blueprint $table) {
            $table->dropColumn('credential_version');
        });
    }
};
