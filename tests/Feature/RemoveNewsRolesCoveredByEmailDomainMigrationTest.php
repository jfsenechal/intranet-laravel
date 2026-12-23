<?php

declare(strict_types=1);

use AcMarche\News\Enums\RolesEnum as NewsRolesEnum;
use AcMarche\Security\Models\Module;
use AcMarche\Security\Models\Role;
use App\Models\User;

function newsUser(string $email, Module $module, Role ...$roles): User
{
    $user = User::factory()->create(['email' => $email]);
    $user->roles()->attach(array_map(fn (Role $role): int => $role->id, $roles));
    $user->modules()->attach($module);

    return $user;
}

/**
 * @return list<string>
 */
function newsRoleNamesOf(User $user): array
{
    return $user->roles()->pluck('name')->all();
}

it('removes the news roles that repeat the email domain and keeps the exceptions', function (): void {
    $module = Module::factory()->create();
    $ville = Role::query()->updateOrCreate(['name' => NewsRolesEnum::ROLE_NEWS_VILLE->value], ['module_id' => $module->id]);
    $cpas = Role::query()->updateOrCreate(['name' => NewsRolesEnum::ROLE_NEWS_CPAS->value], ['module_id' => $module->id]);
    $admin = Role::query()->updateOrCreate(['name' => NewsRolesEnum::ROLE_NEWS_ADMIN->value], ['module_id' => $module->id]);

    $villeStaff = newsUser('Staff@AC.marche.be', $module, $ville);
    $cpasStaff = newsUser('staff@cpas.marche.be', $module, $cpas);
    $crossDepartment = newsUser('cross@ac.marche.be', $module, $ville, $cpas);
    $marcheStaff = newsUser('staff@marche.be', $module, $ville);
    $otherDomain = newsUser('other@example.com', $module, $ville);
    $newsAdmin = newsUser('admin@ac.marche.be', $module, $ville, $admin);

    (require base_path('database/migrations/2026_12_23_120306_remove_news_roles_covered_by_email_domain.php'))->up();

    expect(newsRoleNamesOf($villeStaff))->toBe([])
        ->and($villeStaff->modules()->exists())->toBeFalse()
        ->and(newsRoleNamesOf($cpasStaff))->toBe([])
        ->and($cpasStaff->modules()->exists())->toBeFalse()
        ->and(newsRoleNamesOf($marcheStaff))->toBe([])
        ->and($marcheStaff->modules()->exists())->toBeFalse()
        ->and(newsRoleNamesOf($crossDepartment))->toBe([NewsRolesEnum::ROLE_NEWS_CPAS->value])
        ->and($crossDepartment->modules()->exists())->toBeTrue()
        ->and(newsRoleNamesOf($otherDomain))->toBe([NewsRolesEnum::ROLE_NEWS_VILLE->value])
        ->and($otherDomain->modules()->exists())->toBeTrue()
        ->and(newsRoleNamesOf($newsAdmin))->toBe([NewsRolesEnum::ROLE_NEWS_ADMIN->value])
        ->and($newsAdmin->modules()->exists())->toBeTrue();
});
