<?php

declare(strict_types=1);

namespace AcMarche\News\Enums;

use App\Models\User;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum DepartmentEnum: string implements HasColor, HasIcon, HasLabel
{
    case COMMON = 'COMMON';
    case CPAS = 'CPAS';
    case VILLE = 'VILLE';

    public static function toArray(): array
    {
        $values = [];
        foreach (self::cases() as $actionStateEnum) {
            $values[] = $actionStateEnum->value;
        }

        return $values;
    }

    /**
     * The departments whose news the given user may read: COMMON news reaches
     * everyone, other news the users belonging to that department, see
     * includes(). NewsNotification picks its recipients the same way. Guests
     * read COMMON and VILLE news, administrators and news admins read everything.
     *
     * @return list<string>
     */
    public static function visibleTo(?User $user): array
    {
        if (! $user instanceof User) {
            return [self::COMMON->value, self::VILLE->value];
        }

        if ($user->isAdministrator() || $user->hasOneOfThisRoles([RolesEnum::ROLE_NEWS_ADMIN->value])) {
            return self::toArray();
        }

        $departments = [self::COMMON->value];
        foreach ([self::VILLE, self::CPAS] as $department) {
            if ($department->includes($user)) {
                $departments[] = $department->value;
            }
        }

        return $departments;
    }

    /**
     * Whether the user belongs to this department: their email is on one of
     * its domains, or they hold its role, which lets a user of the other
     * department read its news too.
     */
    public function includes(User $user): bool
    {
        $email = mb_strtolower((string) $user->email);
        foreach ($this->emailDomains() as $domain) {
            if (str_ends_with($email, '@'.$domain)) {
                return true;
            }
        }

        $role = $this->role();

        return $role instanceof RolesEnum && $user->hasRole($role->value);
    }

    /**
     * The email domains of this department's staff. COMMON news reaches
     * everyone, so it has none.
     *
     * @return list<string>
     */
    public function emailDomains(): array
    {
        return match ($this) {
            self::COMMON => [],
            self::CPAS => ['cpas.marche.be'],
            self::VILLE => ['ac.marche.be', 'marche.be'],
        };
    }

    /**
     * The role whose holders read and receive this department's news on top of
     * the staff of its email domains. COMMON news reaches everyone, so it has none.
     */
    public function role(): ?RolesEnum
    {
        return match ($this) {
            self::COMMON => null,
            self::CPAS => RolesEnum::ROLE_NEWS_CPAS,
            self::VILLE => RolesEnum::ROLE_NEWS_VILLE,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::COMMON => 'Cpas et Ville',
            self::CPAS => 'Cpas',
            self::VILLE => 'Ville',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::COMMON => 'warning',
            self::CPAS => 'primary',
            self::VILLE => 'danger',
        };
    }

    public function getIcon(): ?string
    {
        return match ($this) {
            self::COMMON => 'tabler-cell-signal-4',
            self::CPAS => 'tabler-cell-signal-2',
            self::VILLE => 'tabler-cell-signal-5',
        };
    }
}
