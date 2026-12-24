<?php

declare(strict_types=1);

use AcMarche\Agent\Ldap\FolderLdap;
use AcMarche\Agent\Models\Folder;
use AcMarche\Agent\Models\Profile;
use AcMarche\Security\Ldap\UserLdap;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LdapRecord\Laravel\Testing\DirectoryEmulator;

const AC_DN = 'OU=AC,OU=MGROUPS,DC=ad,DC=marche,DC=be';
const CPAS_DN = 'OU=CPAS,OU=MGROUPS,DC=ad,DC=marche,DC=be';
const USERS_DN = 'OU=AC,OU=MUSERS,DC=ad,DC=marche,DC=be';

beforeEach(function (): void {
    DirectoryEmulator::setup('default');
    config()->set('agent.ldap_folder_bases', [AC_DN, CPAS_DN]);
    makeAccount('amartin', 'Martin Alice');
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

/**
 * @param  array<int, string>  $memberDns
 */
function makeGroup(string $cn, string $description, string $branchDn, array $memberDns = []): FolderLdap
{
    $entry = new FolderLdap;
    $entry->objectclass = ['top', 'group'];
    $entry->cn = $cn;
    $entry->description = $description;
    if ($memberDns !== []) {
        $entry->member = $memberDns;
    }
    $entry->inside($branchDn)->save();

    return $entry;
}

function makeAccount(string $username, string $cn): UserLdap
{
    $account = new UserLdap;
    $account->samaccountname = $username;
    $account->cn = $cn;
    $account->inside(USERS_DN)->save();

    return $account;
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
    $account = makeAccount('jdupont', 'Dupont Jean');
    $group = makeGroup('travaux_cimetieres', 'M:\travaux\cimetieres', AC_DN, [$account->getDn()]);
    $profile = Profile::factory()->create(['username' => 'jdupont']);

    $this->artisan('agent:sync-folders')->assertSuccessful();

    $folder = Folder::query()->where('name', 'travaux_cimetieres')->sole();

    $group->description = 'M:\travaux\cimetieres-new';
    $group->save();

    $this->artisan('agent:sync-folders')->assertSuccessful();

    expect($folder->refresh()->description)->toBe('M:\travaux\cimetieres-new')
        ->and($profile->folders()->pluck('folders.id')->all())->toBe([$folder->id]);
});

it('deletes the folders gone from the directory and their profile links', function (): void {
    makeBranch('AC', AC_DN);
    makeBranch('CPAS', CPAS_DN);
    $account = makeAccount('jdupont', 'Dupont Jean');
    $group = makeGroup('travaux_cimetieres', 'M:\travaux\cimetieres', AC_DN, [$account->getDn()]);
    Profile::factory()->create(['username' => 'jdupont']);

    $this->artisan('agent:sync-folders')->assertSuccessful();

    $folder = Folder::query()->where('name', 'travaux_cimetieres')->sole();
    expect(DB::connection('maria-agent')->table('profile_folder')->where('folder_id', $folder->id)->exists())->toBeTrue();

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

describe('profile folders', function (): void {
    beforeEach(function (): void {
        makeBranch('AC', AC_DN);
        makeBranch('CPAS', CPAS_DN);
    });

    it('gives a profile the folders of the groups its account is a member of', function (): void {
        $account = makeAccount('jdupont', 'Dupont Jean');
        makeGroup('travaux_cimetieres', 'M:\travaux\cimetieres', AC_DN, [$account->getDn()]);
        makeGroup('cpas_accueil_commun', 'H:\accueil_cpas\commun', CPAS_DN, [$account->getDn()]);
        makeGroup('pcs_commun', 'M:\pcs\commun', AC_DN, ['CN=Martin Alice,'.USERS_DN]);
        $profile = Profile::factory()->create(['username' => 'JDupont']);

        $this->artisan('agent:sync-folders')->assertSuccessful();

        expect($profile->folders()->pluck('name')->sort()->values()->all())
            ->toBe(['cpas_accueil_commun', 'travaux_cimetieres']);
    });

    it('follows a group nested in another synced group', function (): void {
        $account = makeAccount('jdupont', 'Dupont Jean');
        $inner = makeGroup('media_animation', 'M:\media\animation', AC_DN, [$account->getDn()]);
        makeGroup('media_commun', 'M:\media\commun', AC_DN, [$inner->getDn()]);
        $profile = Profile::factory()->create(['username' => 'jdupont']);

        $this->artisan('agent:sync-folders')->assertSuccessful();

        expect($profile->folders()->pluck('name')->sort()->values()->all())
            ->toBe(['media_animation', 'media_commun']);
    });

    it('records the groups of the account a nested folder comes through', function (): void {
        $account = makeAccount('jdupont', 'Dupont Jean');
        $adl = makeGroup('adl_commun', 'M:\\adl\\commun', AC_DN, [$account->getDn()]);
        $pcs = makeGroup('pcs_commun', 'M:\\pcs\\commun', AC_DN, [$account->getDn()]);
        $animation = makeGroup('media_animation', 'M:\\media\\animation', AC_DN, [$adl->getDn()]);
        $square = makeGroup('media_e_square', 'M:\\media\\e_square', AC_DN, [$adl->getDn(), $pcs->getDn()]);
        makeGroup('media_commun', 'M:\\media\\commun', AC_DN, [$animation->getDn(), $square->getDn()]);
        makeGroup('media_direct', 'M:\\media\\direct', AC_DN, [$account->getDn(), $adl->getDn()]);
        $profile = Profile::factory()->create(['username' => 'jdupont']);

        $this->artisan('agent:sync-folders')->assertSuccessful();

        $ids = Folder::query()->pluck('id', 'name');
        $viaByName = $profile->grantedFolders()->withPivot('via')->get()
            ->mapWithKeys(fn (Folder $folder): array => [$folder->name => json_decode((string) $folder->pivot->via, true)])
            ->sortKeys()
            ->all();
        expect($viaByName)->toBe([
            'adl_commun' => null,
            'media_animation' => [$ids['adl_commun']],
            'media_commun' => [$ids['adl_commun'], $ids['pcs_commun']],
            'media_direct' => null,
            'media_e_square' => [$ids['adl_commun'], $ids['pcs_commun']],
            'pcs_commun' => null,
        ]);
    });

    it('updates the groups a folder comes through when the nesting changes', function (): void {
        $account = makeAccount('jdupont', 'Dupont Jean');
        $adl = makeGroup('adl_commun', 'M:\\adl\\commun', AC_DN, [$account->getDn()]);
        $media = makeGroup('media_animation', 'M:\\media\\animation', AC_DN, [$adl->getDn()]);
        $profile = Profile::factory()->create(['username' => 'jdupont']);
        $this->artisan('agent:sync-folders')->assertSuccessful();

        $media->member = [$adl->getDn(), $account->getDn()];
        $media->save();
        $this->artisan('agent:sync-folders')->assertSuccessful();

        expect($profile->grantedFolders()->withPivot('via')->where('name', 'media_animation')->sole()->pivot->via)->toBeNull();
    });

    it('survives groups nested in a loop', function (): void {
        $account = makeAccount('jdupont', 'Dupont Jean');
        $first = makeGroup('loop_a', 'M:\loop\a', AC_DN, [$account->getDn(), 'CN=loop_b,'.AC_DN]);
        makeGroup('loop_b', 'M:\loop\b', AC_DN, [$first->getDn()]);
        $profile = Profile::factory()->create(['username' => 'jdupont']);

        $this->artisan('agent:sync-folders')->assertSuccessful();

        expect($profile->folders()->pluck('name')->sort()->values()->all())->toBe(['loop_a', 'loop_b']);
    });

    it('removes the folders of a profile no longer in their group', function (): void {
        makeGroup('travaux_cimetieres', 'M:\travaux\cimetieres', AC_DN, ['CN=Martin Alice,'.USERS_DN]);
        $profile = Profile::factory()->create(['username' => 'jdupont']);

        $this->artisan('agent:sync-folders')->assertSuccessful();
        $profile->folders()->attach(Folder::query()->where('name', 'travaux_cimetieres')->sole());

        $this->artisan('agent:sync-folders')->assertSuccessful();

        expect($profile->folders()->count())->toBe(0);
    });

    it('gives no folder to a profile without username or without account', function (): void {
        makeGroup('travaux_cimetieres', 'M:\travaux\cimetieres', AC_DN, ['CN=Martin Alice,'.USERS_DN]);
        $this->artisan('agent:sync-folders')->assertSuccessful();
        $folder = Folder::query()->where('name', 'travaux_cimetieres')->sole();

        $withoutUsername = Profile::factory()->create(['username' => null]);
        $withoutAccount = Profile::factory()->create(['username' => 'gone']);
        $withoutUsername->folders()->attach($folder);
        $withoutAccount->folders()->attach($folder);

        $this->artisan('agent:sync-folders')->assertSuccessful();

        expect($withoutUsername->folders()->count())->toBe(0)
            ->and($withoutAccount->folders()->count())->toBe(0);
    });

    it('keeps a suggested folder the account is not a member of', function (): void {
        makeGroup('travaux_cimetieres', 'M:\travaux\cimetieres', AC_DN, ['CN=Martin Alice,'.USERS_DN]);
        $this->artisan('agent:sync-folders')->assertSuccessful();
        $folder = Folder::query()->where('name', 'travaux_cimetieres')->sole();

        $profile = Profile::factory()->create(['username' => 'jdupont']);
        $profile->suggestedFolders()->attach($folder);

        $this->artisan('agent:sync-folders')->assertSuccessful();

        expect($profile->suggestedFolders()->pluck('folders.id')->all())->toBe([$folder->id])
            ->and($profile->grantedFolders()->count())->toBe(0);
    });

    it('turns a suggested folder into a granted one once the account is a member', function (): void {
        $account = makeAccount('jdupont', 'Dupont Jean');
        $group = makeGroup('travaux_cimetieres', 'M:\travaux\cimetieres', AC_DN);
        $this->artisan('agent:sync-folders')->assertSuccessful();
        $folder = Folder::query()->where('name', 'travaux_cimetieres')->sole();

        $profile = Profile::factory()->create(['username' => 'jdupont']);
        $profile->suggestedFolders()->attach($folder);

        $group->member = [$account->getDn()];
        $group->save();
        $this->artisan('agent:sync-folders')->assertSuccessful();

        expect($profile->grantedFolders()->pluck('folders.id')->all())->toBe([$folder->id])
            ->and($profile->suggestedFolders()->count())->toBe(0);
    });

    it('changes nothing when no account is found in the directory', function (): void {
        UserLdap::query()->findBy('samaccountname', 'amartin')->delete();
        $profile = Profile::factory()->create(['username' => 'amartin']);
        $legacy = Folder::query()->create(['name' => 'legacy']);
        $profile->folders()->attach($legacy);

        $this->artisan('agent:sync-folders')->assertFailed();

        expect($profile->folders()->pluck('folders.id')->all())->toBe([$legacy->id]);
    });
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
