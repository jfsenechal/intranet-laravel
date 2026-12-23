<?php

declare(strict_types=1);

use AcMarche\Agent\Filament\Resources\SharedMailboxes\Pages\ListSharedMailboxes;
use AcMarche\Agent\Filament\Resources\SharedMailboxes\Pages\ViewSharedMailbox;
use AcMarche\Agent\Models\Profile;
use AcMarche\Agent\Models\SharedMailbox;
use AcMarche\Security\Ldap\EntryLdap;
use AcMarche\Security\Ldap\UserLdap;
use App\Models\User;
use Filament\Facades\Filament;
use LdapRecord\Laravel\Testing\DirectoryEmulator;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('agent-panel'));
    DirectoryEmulator::setup('default');
    config()->set('security.ldap.lists_dn', 'OU=LISTS,OU=MUSERS,DC=ad,DC=marche,DC=be');
    config()->set('security.ldap.services_dn', 'OU=SERVICES,OU=MUSERS,DC=ad,DC=marche,DC=be');
    $this->actingAs(User::factory()->create(['is_administrator' => true]));
});

afterEach(function (): void {
    DirectoryEmulator::tearDown();
});

it('syncs the mailboxes with the directory on demand', function (): void {
    $account = new UserLdap;
    $account->samaccountname = 'amartin';
    $account->cn = 'Martin Alice';
    $account->mail = 'alice.martin@marche.be';
    $account->inside('OU=AC,OU=MUSERS,DC=ad,DC=marche,DC=be')->save();

    $list = new EntryLdap;
    $list->objectclass = ['top', 'group'];
    $list->cn = 'travaux';
    $list->mail = 'travaux@marche.be';
    $list->inside('OU=LISTS,OU=MUSERS,DC=ad,DC=marche,DC=be')->save();

    $service = new EntryLdap;
    $service->objectclass = ['top', 'user'];
    $service->cn = 'info';
    $service->mail = 'info@marche.be';
    $service->inside('OU=SERVICES,OU=MUSERS,DC=ad,DC=marche,DC=be')->save();

    Livewire::test(ListSharedMailboxes::class)
        ->callAction('sync')
        ->assertNotified('Mailboxes synchronisées')
        ->loadTable()
        ->assertCanSeeTableRecords(SharedMailbox::query()->get());

    expect(SharedMailbox::query()->orderBy('email')->pluck('is_service', 'email')->all())
        ->toBe(['info@marche.be' => true, 'travaux@marche.be' => false]);
});

it('reports a failed sync', function (): void {
    Livewire::test(ListSharedMailboxes::class)
        ->callAction('sync')
        ->assertNotified('Synchronisation impossible');
});

it('lists the profiles linked to the mailbox with their status', function (): void {
    $mailbox = SharedMailbox::query()->create(['email' => 'travaux@marche.be']);
    $mailbox->profiles()->attach(Profile::factory()->create(['last_name' => 'Martin', 'first_name' => 'Alice', 'username' => 'amartin']));
    $mailbox->profiles()->attach(Profile::factory()->create(['username' => 'cleroy']), ['suggestion' => true]);
    Profile::factory()->create(['username' => 'bdupont']);

    Livewire::test(ViewSharedMailbox::class, ['record' => $mailbox->getKey()])
        ->assertSee('Martin Alice')
        ->assertSee('cleroy')
        ->assertSee('Suggéré')
        ->assertDontSee('bdupont');
});

it('shows the profiles of a service mailbox as managed by hand', function (): void {
    $mailbox = SharedMailbox::query()->create(['email' => 'info@marche.be', 'is_service' => true]);
    Profile::factory()->create(['username' => 'amartin'])->syncServiceMailboxes([$mailbox->id]);

    Livewire::test(ViewSharedMailbox::class, ['record' => $mailbox->getKey()])
        ->assertSee('amartin')
        ->assertSee('Géré manuellement')
        ->assertDontSee('Suggéré');
});

it('is forbidden to non-administrators', function (): void {
    $mailbox = SharedMailbox::query()->create(['email' => 'travaux@marche.be']);
    $this->actingAs(User::factory()->create(['is_administrator' => false]));

    Livewire::test(ListSharedMailboxes::class)->assertForbidden();
    Livewire::test(ViewSharedMailbox::class, ['record' => $mailbox->getKey()])->assertForbidden();
});

it('forbids even an administrator to create, edit or delete a mailbox', function (): void {
    $mailbox = SharedMailbox::query()->create(['email' => 'travaux@marche.be']);
    $user = auth()->user();

    expect($user->can('create', SharedMailbox::class))->toBeFalse()
        ->and($user->can('update', $mailbox))->toBeFalse()
        ->and($user->can('delete', $mailbox))->toBeFalse()
        ->and($user->can('viewAny', SharedMailbox::class))->toBeTrue();
});
