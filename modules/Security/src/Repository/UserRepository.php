<?php

declare(strict_types=1);

namespace AcMarche\Security\Repository;

use AcMarche\App\Enums\DepartmentEnum;
use AcMarche\Security\Ldap\UserLdap;
use App\Models\User;

final class UserRepository
{
    public static string $department_selected_key = 'department_selected';

    public static function listLocalUsersForSelect(): array
    {
        return User::query()
            ->orderBy('last_name')
            ->get()
            ->mapWithKeys(fn(User $user): array => [
                $user->id => "{$user->last_name} $user->first_name",
            ])
            ->all();
    }

    /**
     * Same list as {@see self::listLocalUsersForSelect()}, keyed by username.
     *
     * For selects whose state is a username rather than a user id, such as
     * sharing, where the underlying rows reference users by username.
     *
     * @return array<string, string>
     */
    public static function listLocalUsersForSelectByUsername(): array
    {
        return User::query()
            ->orderBy('last_name')
            ->get()
            ->mapWithKeys(fn(User $user): array => [
                $user->username => "{$user->last_name} $user->first_name",
            ])
            ->all();
    }

    public static function find(int $userId): ?User
    {
        return User::find($userId);
    }

    /**
     * For module rows that reference their owner by username rather than by id.
     */
    public static function findByUsername(string $username): ?User
    {
        return User::query()->where('username', $username)->first();
    }

    public static function listLdapUsersForSelect(bool $withoutMail = false): array
    {
        $users = [];
        foreach (LdapRepository::allUsers() as $userLdap) {
            if (!$withoutMail) {
                if (!$userLdap->getFirstAttribute('mail')) {
                    continue;
                }
            }
            if (!self::isActif($userLdap)) {
                continue;
            }
            $username = $userLdap->getFirstAttribute('samaccountname');
            $users[$username] = $userLdap->getFirstAttribute('sn').' '.$userLdap->getFirstAttribute('givenname');
        }

        asort($users, SORT_LOCALE_STRING);

        return $users;
    }

    public static function departmentSelected(): string
    {
        $department = session(self::$department_selected_key);
        if ($department) {
            return $department;
        }

        if (auth()->user() && auth()->user()->pstDepartments() !== []) {
            return auth()->user()->pstDepartments()[0];
        }

        return DepartmentEnum::VILLE->value;
    }

    private static function isActif(UserLdap $userLdap): bool
    {
        return $userLdap->getFirstAttribute('userAccountControl') !== 66050;
    }
}
