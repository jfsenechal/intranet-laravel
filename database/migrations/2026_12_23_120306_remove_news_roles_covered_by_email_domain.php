<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * News role => email domains whose staff already read that department's
     * news, see DepartmentEnum::includes(). Spelled out so the migration keeps
     * working if the enum changes later.
     *
     * @var array<string, list<string>>
     */
    private const ROLE_DOMAINS = [
        'ROLE_NEWS_VILLE' => ['ac.marche.be', 'marche.be'],
        'ROLE_NEWS_CPAS' => ['cpas.marche.be'],
    ];

    /**
     * Detach the news roles that only repeat the access the user's email
     * domain grants. A role of the other department is kept: those are the
     * deliberate exceptions.
     *
     * A user left with no role of the role's module loses the module too, so
     * the user page does not show an empty module attached by
     * 2026_12_23_110055_attach_news_module_to_news_role_holders.
     */
    public function up(): void
    {
        foreach (self::ROLE_DOMAINS as $roleName => $domains) {
            $role = DB::table('roles')->where('name', $roleName)->first(['id', 'module_id']);
            if ($role === null) {
                continue;
            }

            $userIds = DB::table('role_user')
                ->join('users', 'users.id', '=', 'role_user.user_id')
                ->where('role_user.role_id', $role->id)
                ->where(function ($query) use ($domains): void {
                    foreach ($domains as $domain) {
                        $query->orWhereRaw('LOWER(users.email) LIKE ?', ['%@'.$domain]);
                    }
                })
                ->pluck('role_user.user_id')
                ->all();

            if ($userIds === []) {
                continue;
            }

            DB::table('role_user')
                ->where('role_id', $role->id)
                ->whereIn('user_id', $userIds)
                ->delete();

            if ($role->module_id !== null) {
                $this->detachEmptyModule((int) $role->module_id, $userIds);
            }
        }
    }

    /**
     * Irreversible: the roles removed here only repeated what the email domain
     * grants, so they need no restoring.
     */
    public function down(): void
    {
        //
    }

    /**
     * Detach the module from those of the given users who no longer hold any
     * of its roles.
     *
     * @param  list<int>  $userIds
     */
    private function detachEmptyModule(int $moduleId, array $userIds): void
    {
        $stillHoldingARole = DB::table('role_user')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('roles.module_id', $moduleId)
            ->whereIn('role_user.user_id', $userIds)
            ->pluck('role_user.user_id')
            ->all();

        DB::table('module_user')
            ->where('module_id', $moduleId)
            ->whereIn('user_id', array_diff($userIds, $stillHoldingARole))
            ->delete();
    }
};
