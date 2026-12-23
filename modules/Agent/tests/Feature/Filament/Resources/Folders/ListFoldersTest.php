<?php

declare(strict_types=1);

use AcMarche\Agent\Filament\Resources\Folders\Pages\ListFolders;
use AcMarche\Agent\Ldap\FolderLdap;
use AcMarche\Agent\Models\Folder;
use AcMarche\Security\Ldap\UserLdap;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use LdapRecord\Laravel\Testing\DirectoryEmulator;
use Livewire\Livewire;

const SYNC_AC_DN = 'OU=AC,OU=MGROUPS,DC=ad,DC=marche,DC=be';

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('agent-panel'));
    DirectoryEmulator::setup('default');
    config()->set('agent.ldap_folder_bases', [SYNC_AC_DN]);

    $this->actingAs(User::factory()->create(['is_administrator' => true]));

    $account = new UserLdap;
    $account->samaccountname = 'amartin';
    $account->cn = 'Martin Alice';
    $account->inside('OU=AC,OU=MUSERS,DC=ad,DC=marche,DC=be')->save();
});

afterEach(function (): void {
    DirectoryEmulator::tearDown();
});

it('syncs the folders with the directory on demand', function (): void {
    $branch = new FolderLdap;
    $branch->objectclass = ['top', 'organizationalUnit'];
    $branch->ou = 'AC';
    $branch->setDn(SYNC_AC_DN)->save();

    $group = new FolderLdap;
    $group->objectclass = ['top', 'group'];
    $group->cn = 'travaux_cimetieres';
    $group->description = 'M:\travaux\cimetieres';
    $group->inside(SYNC_AC_DN)->save();

    Livewire::test(ListFolders::class)
        ->callAction('sync')
        ->assertNotified('Dossiers synchronisés');

    expect(Folder::query()->pluck('name')->sort()->values()->all())->toBe(['AC', 'travaux_cimetieres']);
});

/**
 * Module commands are only registered in the console: a web request that goes through
 * Artisan::call() gets a CommandNotFoundException, which the console-run tests cannot see.
 */
it('syncs without going through Artisan', function (): void {
    Artisan::spy();

    Livewire::test(ListFolders::class)->callAction('sync');

    Artisan::shouldNotHaveReceived('call');
});

it('reports a failed sync and changes nothing', function (): void {
    $legacy = Folder::query()->create(['name' => 'legacy']);

    Livewire::test(ListFolders::class)
        ->callAction('sync')
        ->assertNotified('Synchronisation impossible');

    expect(Folder::query()->pluck('id')->all())->toBe([$legacy->id]);
});
