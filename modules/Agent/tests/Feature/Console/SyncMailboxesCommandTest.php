<?php

declare(strict_types=1);

use AcMarche\Agent\Models\Profile;
use AcMarche\Agent\Models\SharedMailbox;
use AcMarche\Security\Ldap\EntryLdap;
use AcMarche\Security\Ldap\UserLdap;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LdapRecord\Laravel\Testing\DirectoryEmulator;

const MAILBOX_LISTS_DN = 'OU=LISTS,OU=MUSERS,DC=ad,DC=marche,DC=be';

beforeEach(function (): void {
    DirectoryEmulator::setup('default');
    config()->set('security.ldap.lists_dn', MAILBOX_LISTS_DN);

    $account = new UserLdap;
    $account->samaccountname = 'jdupont';
    $account->cn = 'Dupont Jean';
    $account->mail = 'Jean.Dupont@marche.be';
    $account->inside('OU=AC,OU=MUSERS,DC=ad,DC=marche,DC=be')->save();
});

afterEach(function (): void {
    DirectoryEmulator::tearDown();
});

/**
 * @param  array<int, string>  $members
 */
function makeMailList(string $cn, array $members = []): EntryLdap
{
    $entry = new EntryLdap;
    $entry->objectclass = ['top', 'group'];
    $entry->cn = $cn;
    $entry->mail = $cn.'@marche.be';
    if ($members !== []) {
        $entry->proxyaddresses = $members;
    }
    $entry->inside(MAILBOX_LISTS_DN)->save();

    return $entry;
}

it('links a profile to the lists holding the address of its account', function (string $member): void {
    makeMailList('travaux', ['someone@gmail.com', $member]);
    makeMailList('urbanisme', ['someone@gmail.com']);
    $profile = Profile::factory()->create(['username' => 'JDupont']);

    $this->artisan('agent:sync-mailboxes')->assertSuccessful();

    expect($profile->grantedMailboxes()->pluck('email')->all())->toBe(['travaux@marche.be'])
        ->and(SharedMailbox::query()->count())->toBe(2);
})->with([
    'bare address' => 'jean.dupont@marche.be',
    'other case' => 'JEAN.DUPONT@MARCHE.BE',
    'with a display name' => 'Jean Dupont <jean.dupont@marche.be>',
]);

it('follows a list nested in another list, loops included', function (): void {
    makeMailList('voirie', ['jean.dupont@marche.be', 'travaux@marche.be']);
    makeMailList('travaux', ['voirie@marche.be']);
    $profile = Profile::factory()->create(['username' => 'jdupont']);

    $this->artisan('agent:sync-mailboxes')->assertSuccessful();

    expect($profile->grantedMailboxes()->pluck('email')->sort()->values()->all())
        ->toBe(['travaux@marche.be', 'voirie@marche.be']);
});

it('keeps the mailbox of a list whose address changed and deletes the one of a removed list', function (): void {
    $renamed = makeMailList('travaux', ['jean.dupont@marche.be']);
    $removed = makeMailList('urbanisme', ['jean.dupont@marche.be']);
    $profile = Profile::factory()->create(['username' => 'jdupont']);
    $this->artisan('agent:sync-mailboxes')->assertSuccessful();
    $mailbox = SharedMailbox::query()->where('email', 'travaux@marche.be')->sole();

    $renamed->mail = 'voirie@marche.be';
    $renamed->save();
    $removed->delete();
    $this->artisan('agent:sync-mailboxes')->assertSuccessful();

    expect(SharedMailbox::query()->sole()->id)->toBe($mailbox->id)
        ->and($mailbox->refresh()->email)->toBe('voirie@marche.be')
        ->and($profile->sharedMailboxes()->pluck('shared_mailboxes.id')->all())->toBe([$mailbox->id]);
});

it('removes the mailboxes the account is no longer a member of', function (): void {
    $list = makeMailList('travaux', ['jean.dupont@marche.be']);
    $profile = Profile::factory()->create(['username' => 'jdupont']);
    $this->artisan('agent:sync-mailboxes')->assertSuccessful();

    $list->proxyaddresses = ['someone@gmail.com'];
    $list->save();
    $this->artisan('agent:sync-mailboxes')->assertSuccessful();

    expect($profile->sharedMailboxes()->count())->toBe(0);
});

it('keeps a suggestion until the account is a member of the list', function (): void {
    $list = makeMailList('travaux', ['someone@gmail.com']);
    $this->artisan('agent:sync-mailboxes')->assertSuccessful();
    $profile = Profile::factory()->create(['username' => 'jdupont']);
    $profile->suggestedMailboxes()->attach(SharedMailbox::query()->sole());

    $this->artisan('agent:sync-mailboxes')->assertSuccessful();
    expect($profile->suggestedMailboxes()->count())->toBe(1)
        ->and($profile->grantedMailboxes()->count())->toBe(0);

    $list->proxyaddresses = ['jean.dupont@marche.be'];
    $list->save();
    $this->artisan('agent:sync-mailboxes')->assertSuccessful();
    expect($profile->suggestedMailboxes()->count())->toBe(0)
        ->and($profile->grantedMailboxes()->count())->toBe(1);
});

it('changes nothing when the directory returns no list', function (): void {
    $mailbox = SharedMailbox::query()->create(['email' => 'travaux@marche.be']);

    $this->artisan('agent:sync-mailboxes')->assertFailed();

    expect($mailbox->exists())->toBeTrue()
        ->and(SharedMailbox::query()->count())->toBe(1);
});

it('changes nothing when no account has an address', function (): void {
    makeMailList('travaux', ['jean.dupont@marche.be']);
    UserLdap::query()->findBy('samaccountname', 'jdupont')->delete();
    $profile = Profile::factory()->create(['username' => 'jdupont']);
    $profile->grantedMailboxes()->attach(SharedMailbox::query()->create(['email' => 'travaux@marche.be']));

    $this->artisan('agent:sync-mailboxes')->assertFailed();

    expect($profile->grantedMailboxes()->count())->toBe(1);
});

it('writes nothing in dry-run mode', function (): void {
    makeMailList('travaux', ['jean.dupont@marche.be']);
    makeMailList('urbanisme');
    $carriedOver = SharedMailbox::query()->create(['email' => 'travaux@marche.be']);

    $this->artisan('agent:sync-mailboxes', ['--dry-run' => true])
        ->expectsOutputToContain('1 created, 1 updated, 0 deleted.')
        ->assertSuccessful();

    expect(SharedMailbox::query()->sole()->ldap_guid)->toBeNull()
        ->and($carriedOver->profiles()->count())->toBe(0);
});

it('carries the mailboxes ticked by hand over to suggestions, then to links on the first sync', function (): void {
    makeMailList('travaux', ['jean.dupont@marche.be']);
    makeMailList('urbanisme', ['someone@gmail.com']);
    $profile = Profile::factory()->create([
        'username' => 'jdupont',
        'emails' => ['Travaux@marche.be', 'urbanisme@marche.be', 'removed@marche.be'],
    ]);

    $migration = require dirname(__DIR__, 3).'/database/migrations/2026_12_23_140000_create_shared_mailboxes_tables.php';
    Schema::connection('maria-agent')->drop('profile_shared_mailbox');
    Schema::connection('maria-agent')->drop('shared_mailboxes');
    $migration->up();

    expect($profile->suggestedMailboxes()->count())->toBe(3);

    $this->artisan('agent:sync-mailboxes')->assertSuccessful();

    expect($profile->grantedMailboxes()->pluck('email')->all())->toBe(['travaux@marche.be'])
        ->and($profile->suggestedMailboxes()->pluck('email')->all())->toBe(['urbanisme@marche.be'])
        ->and(DB::connection('maria-agent')->table('shared_mailboxes')->where('email', 'removed@marche.be')->exists())->toBeFalse()
        ->and($profile->refresh()->emails)->toContain('removed@marche.be');
});
