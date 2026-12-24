<?php

declare(strict_types=1);

use AcMarche\Agent\Enums\RolesEnum;
use AcMarche\Agent\Filament\Pages\IntegrityCheck;
use AcMarche\Agent\Models\Profile;
use AcMarche\Hrm\Models\Employee;
use AcMarche\Security\Models\Role;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('agent-panel'));
    $adminRole = Role::factory()->create(['name' => RolesEnum::ROLE_AGENT_ADMIN->value]);
    $adminUser = User::factory()->create(['is_administrator' => true]);
    $adminUser->roles()->attach($adminRole);
    $this->actingAs($adminUser);
});

it('copies the hrm last and first name onto the profile', function (): void {
    $employee = Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Marie']);
    $profile = Profile::factory()->create([
        'employee_id' => $employee->id,
        'last_name' => 'Dupond',
        'first_name' => 'Mari',
    ]);

    Livewire::test(IntegrityCheck::class)
        ->assertSee('Dupond')
        ->callAction(TestAction::make('syncNamesFromEmployee')->arguments(['profile' => $profile->id]))
        ->assertHasNoActionErrors()
        ->assertNotified('Nom et prénom repris de la GRH.')
        ->assertSee('Tous les profils sont cohérents avec la table GRH.');

    expect($profile->refresh())
        ->last_name->toBe('Dupont')
        ->first_name->toBe('Marie');
});

it('leaves the profile untouched when no hrm employee is linked', function (): void {
    $profile = Profile::factory()->create(['employee_id' => 999999, 'last_name' => 'Dupond']);

    Livewire::test(IntegrityCheck::class)
        ->callAction(TestAction::make('syncNamesFromEmployee')->arguments(['profile' => $profile->id]))
        ->assertNotified('Aucun employé GRH lié à ce profil.');

    expect($profile->refresh()->last_name)->toBe('Dupond');
});
