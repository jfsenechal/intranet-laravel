<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Role name => module id, to recreate the rows on rollback.
     *
     * @var array<string, int>
     */
    private const ROLE_MODULES = [
        'ROLE_AGENT_CHEF' => 40,
        'ROLE_DOCUMENT_UTILE_ADMIN' => 9,
        'ROLE_ORGANIGRAMME' => 42,
        'ROLE_TRAVAUX_LINK' => 14,
    ];

    /**
     * Drop the roles that no module RolesEnum declares, and their assignments.
     *
     * No code checks them, so no access is lost. The module_user rows are left
     * untouched, so users keep the modules they were attached to.
     */
    public function up(): void
    {
        $roleIds = DB::table('roles')
            ->whereIn('name', array_keys(self::ROLE_MODULES))
            ->pluck('id')
            ->all();

        if ($roleIds === []) {
            return;
        }

        DB::table('role_user')->whereIn('role_id', $roleIds)->delete();
        DB::table('roles')->whereIn('id', $roleIds)->delete();
    }

    /**
     * Recreate the role rows. The user assignments are not restored: nothing
     * read them.
     */
    public function down(): void
    {
        foreach (self::ROLE_MODULES as $name => $moduleId) {
            DB::table('roles')->updateOrInsert(
                ['name' => $name],
                ['module_id' => $moduleId],
            );
        }
    }
};
