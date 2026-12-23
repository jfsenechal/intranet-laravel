<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The values of the News RolesEnum department roles, spelled out so the
     * migration keeps working if the enum changes later.
     *
     * @var list<string>
     */
    private const NEWS_ROLES = ['ROLE_NEWS_VILLE', 'ROLE_NEWS_CPAS'];

    /**
     * Attach the module of their news role to every holder who lacks it.
     *
     * The department roles migration and UserHandler::assignNewsRole() gave
     * these roles without attaching the module, so the security user page,
     * which lists roles under the user's modules, neither showed nor let an
     * admin edit them.
     */
    public function up(): void
    {
        DB::table('module_user')->insertOrIgnoreUsing(
            ['user_id', 'module_id'],
            DB::table('role_user')
                ->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->whereIn('roles.name', self::NEWS_ROLES)
                ->whereNotNull('roles.module_id')
                ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                    ->from('module_user')
                    ->whereColumn('module_user.user_id', 'role_user.user_id')
                    ->whereColumn('module_user.module_id', 'roles.module_id'))
                ->distinct()
                ->select(['role_user.user_id', 'roles.module_id']),
        );
    }

    /**
     * Irreversible: the attachments made here cannot be told apart from the
     * ones an admin made.
     */
    public function down(): void
    {
        //
    }
};
