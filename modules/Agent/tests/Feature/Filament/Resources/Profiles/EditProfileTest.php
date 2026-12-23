<?php

declare(strict_types=1);

use AcMarche\Agent\Enums\RolesEnum;
use AcMarche\Agent\Filament\Resources\Profiles\Pages\EditProfile;
use AcMarche\Agent\Filament\Resources\Profiles\RelationManagers\FoldersRelationManager;
use AcMarche\Agent\Models\Folder;
use AcMarche\Agent\Models\History;
use AcMarche\Agent\Models\Profile;
use AcMarche\Agent\Models\Share;
use AcMarche\Hrm\Models\Employee;
use AcMarche\Security\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use LdapRecord\Laravel\Testing\DirectoryEmulator;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('agent-panel'));
    $this->agentRole = Role::factory()->create(['name' => RolesEnum::ROLE_AGENT->value]);
});

function agentUser(Role $role, string $email): User
{
    $user = User::factory()->create(['is_administrator' => false, 'email' => $email]);
    $user->roles()->attach($role);

    return $user;
}

it('lets an agent administrator edit any profile', function (): void {
    $adminRole = Role::factory()->create(['name' => RolesEnum::ROLE_AGENT_ADMIN->value]);
    $admin = User::factory()->create(['is_administrator' => false]);
    $admin->roles()->attach($adminRole);

    expect($admin->can('update', Profile::factory()->create()))->toBeTrue();
});

it('lets a delegate edit the profile shared with them', function (): void {
    $delegate = agentUser($this->agentRole, 'delegate@marche.be');
    $profile = Profile::factory()->create();
    $profile->shares()->save(new Share(['shared_by' => 'admin', 'shared_for' => 'delegate@marche.be']));

    expect($delegate->can('update', $profile))->toBeTrue();
});

it('does not let a delegate edit a profile shared with somebody else', function (): void {
    $delegate = agentUser($this->agentRole, 'delegate@marche.be');
    $profile = Profile::factory()->create();
    $profile->shares()->save(new Share(['shared_by' => 'admin', 'shared_for' => 'other@marche.be']));

    expect($delegate->can('update', $profile))->toBeFalse();
});

it('does not let an agent without any share edit a profile', function (): void {
    $agent = agentUser($this->agentRole, 'agent@marche.be');

    expect($agent->can('update', Profile::factory()->create()))->toBeFalse();
});

it('keeps record-less update checks reserved to administrators', function (): void {
    $agent = agentUser($this->agentRole, 'agent@marche.be');
    $profile = Profile::factory()->create();
    $profile->shares()->save(new Share(['shared_by' => 'admin', 'shared_for' => 'agent@marche.be']));

    expect($agent->can('update', Profile::class))->toBeFalse();
});

it('opens the edit page for a delegate', function (): void {
    $delegate = agentUser($this->agentRole, 'delegate@marche.be');
    $profile = Profile::factory()->create();
    $profile->shares()->save(new Share(['shared_by' => 'admin', 'shared_for' => 'delegate@marche.be']));

    $this->actingAs($delegate)
        ->get(EditProfile::getUrl(['record' => $profile->getKey()], panel: 'agent-panel'))
        ->assertSuccessful();
});

it('forbids the edit page for an agent the profile was not shared with', function (): void {
    $agent = agentUser($this->agentRole, 'agent@marche.be');
    $profile = Profile::factory()->create();

    $this->actingAs($agent)
        ->get(EditProfile::getUrl(['record' => $profile->getKey()], panel: 'agent-panel'))
        ->assertForbidden();
});

describe('supervisors', function (): void {
    beforeEach(function (): void {
        $adminRole = Role::factory()->create(['name' => RolesEnum::ROLE_AGENT_ADMIN->value]);
        $admin = User::factory()->create(['is_administrator' => true]);
        $admin->roles()->attach($adminRole);
        $this->actingAs($admin);
    });

    it('preselects the supervising employees and drops empty legacy entries', function (): void {
        $supervisor = Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Marie']);
        $profile = Profile::factory()->create(['supervisors' => [(string) $supervisor->getKey(), null]]);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->assertSchemaStateSet(['supervisors' => [(string) $supervisor->getKey()]])
            ->assertSee('Dupont Marie');
    });

    it('saves the selected employee ids as supervisors', function (): void {
        $supervisor = Employee::factory()->create();
        $profile = Profile::factory()->create(['supervisors' => [], 'username' => null, 'emails' => []]);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->fillForm(['supervisors' => [$supervisor->getKey()]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($profile->refresh()->supervisors)->toEqual([$supervisor->getKey()]);
    });
});

describe('folders', function (): void {
    beforeEach(function (): void {
        $admin = User::factory()->create(['is_administrator' => true]);
        $admin->roles()->attach(Role::factory()->create(['name' => RolesEnum::ROLE_AGENT_ADMIN->value]));
        $this->actingAs($admin);
    });

    it('records the share path of the granted folders in the history', function (): void {
        $folder = Folder::query()->create(['name' => 'travaux_cimetieres', 'description' => 'M:\travaux\cimetieres']);
        $profile = Profile::factory()->create(['supervisors' => [], 'username' => null, 'emails' => []]);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->fillForm(['folders' => [$folder->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        $history = History::query()->where('profile_id', $profile->id)->where('name', 'dossiers')->sole();

        expect($history->old_value)->toBe([])
            ->and($history->new_value)->toBe(['M:\travaux\cimetieres']);
    });

    it('lists the share path of the granted folders in the folders tab', function (): void {
        $folder = Folder::query()->create(['name' => 'travaux_cimetieres', 'description' => 'M:\travaux\cimetieres']);
        $profile = Profile::factory()->create();
        $profile->folders()->attach($folder);

        Livewire::test(FoldersRelationManager::class, ['ownerRecord' => $profile, 'pageClass' => EditProfile::class])
            ->loadTable()
            ->assertCanSeeTableRecords([$folder])
            ->assertTableColumnStateSet('description', 'M:\travaux\cimetieres', $folder);
    });
});

describe('shared mailboxes', function (): void {
    beforeEach(function (): void {
        DirectoryEmulator::setup('default');
        $admin = User::factory()->create(['is_administrator' => true]);
        $admin->roles()->attach(Role::factory()->create(['name' => RolesEnum::ROLE_AGENT_ADMIN->value]));
        $this->actingAs($admin);
    });

    afterEach(function (): void {
        DirectoryEmulator::tearDown();
    });

    it('keeps a saved mailbox that no longer exists in the LDAP selectable and savable', function (): void {
        $profile = Profile::factory()->create([
            'supervisors' => [],
            'username' => null,
            'emails' => ['removed.mailbox@marche.be'],
        ]);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->assertSee('removed.mailbox@marche.be')
            ->call('save')
            ->assertHasNoFormErrors();

        expect($profile->refresh()->emails)->toBe(['removed.mailbox@marche.be']);
    });

    it('lets the user uncheck a mailbox that no longer exists in the LDAP', function (): void {
        $profile = Profile::factory()->create([
            'supervisors' => [],
            'username' => null,
            'emails' => ['removed.mailbox@marche.be'],
        ]);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->fillForm(['emails' => []])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($profile->refresh()->emails)->toBe([]);
    });
});
