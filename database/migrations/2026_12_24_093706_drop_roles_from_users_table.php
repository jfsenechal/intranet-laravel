<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Drop the legacy Symfony json column: roles are held in the role_user pivot.
     *
     * The column was empty for every user, and its name shadowed the roles() relation,
     * so $user->roles returned the null column instead of the related roles.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'roles')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('roles');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'roles')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->json('roles')->nullable()->after('confirmation_token');
        });
    }
};
