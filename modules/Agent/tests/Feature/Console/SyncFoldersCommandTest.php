<?php

declare(strict_types=1);

use AcMarche\Agent\Ldap\FolderLdap;
use AcMarche\Agent\Models\Folder;
use AcMarche\Agent\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LdapRecord\Laravel\Testing\DirectoryEmulator;

const AC_DN = 'OU=AC,OU=MGROUPS,DC=ad,DC=marche,DC=be';
const CPAS_DN = 'OU=CPAS,OU=MGROUPS,DC=ad,DC=marche,DC=be';

beforeEach(function (): void {
    DirectoryEmulator::setup('default');
    config()->set('agent.ldap_folder_bases', [AC_DN, CPAS_DN]);
});

afterEach(function (): void {
    DirectoryEmulator::tearDown();
});

function makeBranch(string $ou, string $dn): FolderLdap
{
    $entry = new FolderLdap;
    $entry->objectclass = ['top', 'organizationalUnit'];
    $entry->ou = $ou;
    $entry->setDn($dn)->save();

    return $entry;
}

function makeGroup(string $cn, string $description, string $branchDn): FolderLdap
{
    $entry = new FolderLdap;
    $entry->objectclass = ['top', 'group'];
    $entry->cn = $cn;
    $entry->description = $description;
    $entry->inside($branchDn)->save();

    return $entry;
}

it('creates a root folder per branch with its groups as children', function (): void {
    makeBranch('AC', AC_DN);
    makeBranch('CPAS', CPAS_DN);
    makeGroup('travaux_cimetieres', 'M:\travaux\cimetieres', AC_DN);
    makeGroup('cpas_accueil_commun', 'H:\accueil_cpas\commun', CPAS_DN);

    $this->artisan('agent:sync-folders')->assertSuccessful();

    $ac = Folder::query()->where('name', 'AC')->sole();
    $group = Folder::query()->where('name', 'travaux_cimetieres')->sole();

    expect($ac->parent_id)->toBeNull()
        ->and($group->parent_id)->toBe($ac->id)
        ->and($group->description)->toBe('M:\travaux\cimetieres')
        ->and($group->ldap_guid)->not->toBeNull()
        ->and(Folder::query()->where('name', 'cpas_accueil_commun')->sole()->parent->name)->toBe('CPAS')
        ->and(Folder::query()->count())->toBe(4);
});

it('updates a folder whose group changed and keeps its profiles', function (): void {
    makeBranch('AC', AC_DN);
    makeBranch('CPAS', CPAS_DN);
    $group = makeGroup('travaux_cimetieres', 'M:\travaux\cimetieres', AC_DN);

    $this->artisan('agent:sync-folders')->assertSuccessful();

    $folder = Folder::query()->where('name', 'travaux_cimetieres')->sole();
    $profile = Profile::factory()->create();
    $profile->folders()->attach($folder);

    $group->description = 'M:\travaux\cimetieres-new';
    $group->save();

    $this->artisan('agent:sync-folders')->assertSuccessful();

    expect($folder->refresh()->description)->toBe('M:\travaux\cimetieres-new')
        ->and($profile->folders()->pluck('folders.id')->all())->toBe([$folder->id]);
});

it('deletes the folders gone from the directory and their profile links', function (): void {
    makeBranch('AC', AC_DN);
    makeBranch('CPAS', CPAS_DN);
    $group = makeGroup('travaux_cimetieres', 'M:\travaux\cimetieres', AC_DN);

    $this->artisan('agent:sync-folders')->assertSuccessful();

    $folder = Folder::query()->where('name', 'travaux_cimetieres')->sole();
    $profile = Profile::factory()->create();
    $profile->folders()->attach($folder);

    $group->delete();

    $this->artisan('agent:sync-folders')->assertSuccessful();

    expect(Folder::query()->whereKey($folder->id)->exists())->toBeFalse()
        ->and(DB::connection('maria-agent')->table('profile_folder')->where('folder_id', $folder->id)->exists())->toBeFalse();
});

it('deletes the folders not coming from the directory', function (): void {
    makeBranch('AC', AC_DN);
    makeBranch('CPAS', CPAS_DN);
    $legacy = Folder::query()->create(['name' => 'legacy']);
    Folder::query()->create(['name' => 'legacy child', 'parent_id' => $legacy->id]);

    $this->artisan('agent:sync-folders')->assertSuccessful();

    expect(Folder::query()->pluck('name')->sort()->values()->all())->toBe(['AC', 'CPAS']);
});

it('changes nothing when a branch is missing from the directory', function (): void {
    makeBranch('AC', AC_DN);
    $legacy = Folder::query()->create(['name' => 'legacy']);

    $this->artisan('agent:sync-folders')->assertFailed();

    expect(Folder::query()->pluck('id')->all())->toBe([$legacy->id]);
});

it('writes nothing in dry-run mode', function (): void {
    makeBranch('AC', AC_DN);
    makeBranch('CPAS', CPAS_DN);
    makeGroup('travaux_cimetieres', 'M:\travaux\cimetieres', AC_DN);
    $legacy = Folder::query()->create(['name' => 'legacy']);

    $this->artisan('agent:sync-folders', ['--dry-run' => true])->assertSuccessful();

    expect(Folder::query()->pluck('id')->all())->toBe([$legacy->id]);
});

it('forbids even an administrator to create, edit or delete a folder', function (): void {
    $user = User::factory()->create(['is_administrator' => true]);
    $folder = Folder::query()->create(['name' => 'AC']);

    expect($user->can('create', Folder::class))->toBeFalse()
        ->and($user->can('update', $folder))->toBeFalse()
        ->and($user->can('delete', $folder))->toBeFalse()
        ->and($user->can('viewAny', Folder::class))->toBeTrue();
});
