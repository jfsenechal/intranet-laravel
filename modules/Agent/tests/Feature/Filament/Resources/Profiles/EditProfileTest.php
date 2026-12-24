<?php

declare(strict_types=1);

use AcMarche\Agent\Enums\RolesEnum;
use AcMarche\Agent\Filament\Forms\Components\FolderBrowser;
use AcMarche\Agent\Filament\Resources\Profiles\Pages\EditProfile;
use AcMarche\Agent\Filament\Resources\Profiles\RelationManagers\FoldersRelationManager;
use AcMarche\Agent\Models\Folder;
use AcMarche\Agent\Models\History;
use AcMarche\Agent\Models\Profile;
use AcMarche\Agent\Models\Share;
use AcMarche\Agent\Models\SharedMailbox;
use AcMarche\Hrm\Models\Employee;
use AcMarche\Security\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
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

    it('saves the suggested folders without touching the folders from the directory', function (): void {
        $granted = Folder::query()->create(['name' => 'pcs_commun', 'description' => 'M:\pcs\commun']);
        $suggested = Folder::query()->create(['name' => 'travaux_cimetieres', 'description' => 'M:\travaux\cimetieres']);
        $profile = Profile::factory()->create(['supervisors' => [], 'username' => null, 'emails' => []]);
        $profile->grantedFolders()->attach($granted);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->assertFormFieldDoesNotExist('folders')
            ->fillForm(['suggestedFolders' => [$suggested->id, $granted->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($profile->suggestedFolders()->pluck('folders.id')->all())->toBe([$suggested->id])
            ->and($profile->grantedFolders()->pluck('folders.id')->all())->toBe([$granted->id]);

        $history = History::query()->where('profile_id', $profile->id)->where('name', 'dossiers suggérés')->sole();

        expect($history->old_value)->toBe([])
            ->and($history->new_value)->toBe(['M:\travaux\cimetieres']);
    });

    it('shows the folders the account already has in the directory as locked', function (): void {
        $granted = Folder::query()->create(['name' => 'pcs_commun', 'description' => 'M:\pcs\commun']);
        $suggested = Folder::query()->create(['name' => 'travaux_cimetieres', 'description' => 'M:\travaux\cimetieres']);
        $profile = Profile::factory()->create(['supervisors' => [], 'username' => null]);
        $profile->grantedFolders()->attach($granted);
        $profile->suggestedFolders()->attach($suggested);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->assertFormFieldExists('suggestedFolders', fn (FolderBrowser $field): bool => $field->getLockedIds() === [$granted->id]
                && $field->getState() === [$suggested->id])
            ->assertSee('Déjà membre dans l\'Active Directory', false)
            ->call('save')
            ->assertHasNoFormErrors();

        expect($profile->grantedFolders()->pluck('folders.id')->all())->toBe([$granted->id])
            ->and($profile->suggestedFolders()->pluck('folders.id')->all())->toBe([$suggested->id]);
    });

    it('lists the share path of the granted folders in the folders tab', function (): void {
        $folder = Folder::query()->create(['name' => 'travaux_cimetieres', 'description' => 'M:\travaux\cimetieres']);
        $profile = Profile::factory()->create();
        $suggested = Folder::query()->create(['name' => 'pcs_commun', 'description' => 'M:\pcs\commun']);
        $profile->grantedFolders()->attach($folder);
        $profile->suggestedFolders()->attach($suggested);

        Livewire::test(FoldersRelationManager::class, ['ownerRecord' => $profile, 'pageClass' => EditProfile::class])
            ->loadTable()
            ->assertCanSeeTableRecords([$folder, $suggested])
            ->assertTableColumnStateSet('description', 'M:\travaux\cimetieres', $folder)
            ->assertTableColumnStateSet('suggestion', 'Active Directory', $folder)
            ->assertTableColumnStateSet('suggestion', 'Suggéré', $suggested)
            ->assertTableActionDoesNotExist('detach')
            ->assertTableActionDoesNotExist('attach');
    });

    it('shows the folders of the account a nested folder comes through', function (): void {
        $profile = Profile::factory()->create();
        $adl = Folder::query()->create(['name' => 'adl_commun', 'description' => 'M:\\adl\\commun']);
        $media = Folder::query()->create(['name' => 'media_animation', 'description' => '\\\\media\\animation']);
        $profile->grantedFolders()->attach([$adl->id => ['via' => null], $media->id => ['via' => json_encode([$adl->id])]]);

        Livewire::test(FoldersRelationManager::class, ['ownerRecord' => $profile, 'pageClass' => EditProfile::class])
            ->loadTable()
            ->assertTableColumnStateSet('via', ['M:\\adl\\commun'], $media)
            ->assertTableColumnStateSet('via', null, $adl);
    });
});

describe('shared mailboxes', function (): void {
    beforeEach(function (): void {
        $admin = User::factory()->create(['is_administrator' => true]);
        $admin->roles()->attach(Role::factory()->create(['name' => RolesEnum::ROLE_AGENT_ADMIN->value]));
        $this->actingAs($admin);
    });

    it('saves the suggested mailboxes without touching the ones from the directory', function (): void {
        $granted = SharedMailbox::query()->create(['email' => 'travaux@marche.be']);
        $suggested = SharedMailbox::query()->create(['email' => 'urbanisme@marche.be']);
        $profile = Profile::factory()->create(['supervisors' => [], 'username' => null]);
        $profile->grantedMailboxes()->attach($granted);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->fillForm(['suggestedMailboxes' => [$suggested->id, $granted->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($profile->suggestedMailboxes()->pluck('email')->all())->toBe(['urbanisme@marche.be'])
            ->and($profile->grantedMailboxes()->pluck('email')->all())->toBe(['travaux@marche.be']);

        $history = History::query()->where('profile_id', $profile->id)->where('name', 'mailboxes suggérées')->sole();

        expect($history->old_value)->toBe([])
            ->and($history->new_value)->toBe(['urbanisme@marche.be']);
    });

    it('checks and locks the mailboxes the account already has in the directory', function (): void {
        $granted = SharedMailbox::query()->create(['email' => 'travaux@marche.be']);
        $suggested = SharedMailbox::query()->create(['email' => 'urbanisme@marche.be']);
        $profile = Profile::factory()->create(['supervisors' => [], 'username' => null]);
        $profile->grantedMailboxes()->attach($granted);
        $profile->suggestedMailboxes()->attach($suggested);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->assertFormFieldExists('suggestedMailboxes', fn (CheckboxList $field): bool => array_map(intval(...), $field->getState()) === [$granted->id, $suggested->id]
                && $field->isOptionDisabled($granted->id, '')
                && ! $field->isOptionDisabled($suggested->id, ''))
            ->call('save')
            ->assertHasNoFormErrors();

        expect($profile->grantedMailboxes()->pluck('email')->all())->toBe(['travaux@marche.be'])
            ->and($profile->suggestedMailboxes()->pluck('email')->all())->toBe(['urbanisme@marche.be'])
            ->and(History::query()->where('profile_id', $profile->id)->where('name', 'mailboxes suggérées')->exists())->toBeFalse();
    });

    it('rejects a mailbox that does not exist', function (): void {
        $profile = Profile::factory()->create(['supervisors' => [], 'username' => null]);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->fillForm(['suggestedMailboxes' => [999]])
            ->call('save')
            ->assertHasFormErrors(['suggestedMailboxes.0']);
    });

    it('saves the service mailboxes and the suggested lists independently', function (): void {
        $list = SharedMailbox::query()->create(['email' => 'travaux@marche.be']);
        $service = SharedMailbox::query()->create(['email' => 'info@marche.be', 'is_service' => true]);
        $profile = Profile::factory()->create(['supervisors' => [], 'username' => null]);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->fillForm(['serviceMailboxes' => [$service->id], 'suggestedMailboxes' => [$list->id]])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($profile->serviceMailboxes()->pluck('email')->all())->toBe(['info@marche.be'])
            ->and($profile->suggestedMailboxes()->pluck('email')->all())->toBe(['travaux@marche.be'])
            ->and(History::query()->where('profile_id', $profile->id)->where('name', 'mailboxes de service')->sole()->new_value)
            ->toBe(['info@marche.be']);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->fillForm(['serviceMailboxes' => []])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($profile->serviceMailboxes()->count())->toBe(0)
            ->and($profile->suggestedMailboxes()->count())->toBe(1);
    });

    it('keeps the saved suggestions when the form is saved unchanged, and removes an unchecked one', function (): void {
        $suggested = SharedMailbox::query()->create(['email' => 'urbanisme@marche.be']);
        $profile = Profile::factory()->create(['supervisors' => [], 'username' => null]);
        $profile->suggestedMailboxes()->attach($suggested);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($profile->suggestedMailboxes()->count())->toBe(1);

        Livewire::test(EditProfile::class, ['record' => $profile->getKey()])
            ->fillForm(['suggestedMailboxes' => []])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($profile->suggestedMailboxes()->count())->toBe(0);
    });
});
