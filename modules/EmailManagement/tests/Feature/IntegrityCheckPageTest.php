<?php

declare(strict_types=1);

use AcMarche\EmailManagement\Enums\IntegrityIssueEnum;
use AcMarche\EmailManagement\Enums\RolesEnum;
use AcMarche\EmailManagement\Filament\Pages\IntegrityCheckPage;
use AcMarche\EmailManagement\Ldap\EmployeLdap;
use AcMarche\EmailManagement\Ldap\ListAliasLdap;
use AcMarche\EmailManagement\Models\Citoyen;
use AcMarche\EmailManagement\Models\VirtualUser;
use AcMarche\EmailManagement\Service\EmailIntegrityChecker;
use AcMarche\Security\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use LdapRecord\Laravel\Testing\DirectoryEmulator;

use function Pest\Livewire\livewire;

const INTEGRITY_EMPLOYES_DN = 'OU=AC,OU=MUSERS,dc=ad,DC=marche,DC=be';
const INTEGRITY_LISTS_DN = 'OU=LISTS,OU=MUSERS,dc=ad,DC=marche,DC=be';
const INTEGRITY_SERVICES_DN = 'OU=SERVICES,OU=MUSERS,dc=ad,DC=marche,DC=be';

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('email-management-panel'));

    config()->set('email-management.ldap.bases.employes', INTEGRITY_EMPLOYES_DN);
    config()->set('email-management.ldap.bases.lists', INTEGRITY_LISTS_DN);
    config()->set('email-management.ldap.bases.services', INTEGRITY_SERVICES_DN);

    DirectoryEmulator::setup('default');

    $role = Role::factory()->create(['name' => RolesEnum::ROLE_EMAIL_ADMIN->value]);
    $user = User::factory()->create(['is_administrator' => false]);
    $user->roles()->attach($role);

    $this->actingAs($user);
});

afterEach(function (): void {
    DirectoryEmulator::tearDown();
});

function integrityEmploye(string $samAccountName, string $mail, bool $disabled = false): void
{
    $entry = new EmployeLdap;
    $entry->cn = $samAccountName;
    $entry->samaccountname = $samAccountName;
    $entry->mail = $mail;
    $entry->userAccountControl = $disabled ? '514' : '512';
    $entry->inside(INTEGRITY_EMPLOYES_DN)->save();
}

/**
 * @param  array<int, string>  $members
 */
function integrityList(string $cn, ?string $mail, array $members = [], string $dn = INTEGRITY_LISTS_DN): void
{
    $entry = new ListAliasLdap;
    $entry->cn = $cn;

    if ($mail !== null) {
        $entry->mail = $mail;
    }

    $entry->proxyAddresses = $members;
    $entry->inside($dn)->save();
}

/**
 * @return array<int, array{type: string, subject: string, detail: string}>
 */
function integrityIssues(?IntegrityIssueEnum $type = null): array
{
    return collect(app(EmailIntegrityChecker::class)->check())
        ->when($type !== null, fn ($issues) => $issues->where('type', $type->value))
        ->map(fn (array $issue): array => ['type' => $issue['type'], 'subject' => $issue['subject'], 'detail' => $issue['detail']])
        ->values()
        ->all();
}

describe('list members', function (): void {
    it('reports only the members of our domains that nobody owns', function (): void {
        integrityEmploye('amartin', 'alice.martin@ac.marche.be');
        $citoyen = Citoyen::factory()->create();
        integrityList('college', 'college@marche.be');
        integrityList('conseil', 'conseil@marche.be', [
            'Alice.Martin@ac.marche.be',
            $citoyen->mail,
            'college@marche.be',
            'someone@gmail.com',
            'parti@marche.be',
        ]);

        expect(integrityIssues())->toBe([[
            'type' => IntegrityIssueEnum::UnknownListMember->value,
            'subject' => 'Listes de diffusion conseil',
            'detail' => 'parti@marche.be',
        ]]);
    });

    it('reports a member whose account is disabled', function (): void {
        integrityEmploye('jdupont', 'jean.dupont@ac.marche.be', disabled: true);
        integrityList('conseil', 'conseil@marche.be', ['jean.dupont@ac.marche.be']);

        expect(integrityIssues(IntegrityIssueEnum::DisabledListMember))->toBe([[
            'type' => IntegrityIssueEnum::DisabledListMember->value,
            'subject' => 'Listes de diffusion conseil',
            'detail' => 'jean.dupont@ac.marche.be (compte jdupont)',
        ]]);
    });

    it('reports malformed and repeated members', function (): void {
        integrityEmploye('amartin', 'alice.martin@ac.marche.be');
        integrityList('conseil', 'conseil@marche.be', [
            'Alice Martin <alice.martin@ac.marche.be>',
            'alice.martin@ac.marche.be',
            'ALICE.MARTIN@ac.marche.be',
        ]);

        expect(integrityIssues())->toEqualCanonicalizing([
            [
                'type' => IntegrityIssueEnum::InvalidListMember->value,
                'subject' => 'Listes de diffusion conseil',
                'detail' => '« Alice Martin <alice.martin@ac.marche.be> »',
            ],
            [
                'type' => IntegrityIssueEnum::RepeatedListMember->value,
                'subject' => 'Listes de diffusion conseil',
                'detail' => 'ALICE.MARTIN@ac.marche.be',
            ],
        ]);
    });

    it('checks the services OU as well', function (): void {
        integrityList('informatique', 'informatique@marche.be', ['parti@ac.marche.be'], INTEGRITY_SERVICES_DN);

        expect(integrityIssues())->toBe([[
            'type' => IntegrityIssueEnum::UnknownListMember->value,
            'subject' => 'Services informatique',
            'detail' => 'parti@ac.marche.be',
        ]]);
    });
});

describe('duplicate addresses', function (): void {
    it('reports an address held by both an employe and a citoyen', function (): void {
        $citoyen = Citoyen::factory()->create(['mail' => 'jean.dupont@marche.be']);
        integrityEmploye('jdupont', 'Jean.Dupont@marche.be');

        expect(integrityIssues())->toBe([[
            'type' => IntegrityIssueEnum::DuplicateAddress->value,
            'subject' => 'jean.dupont@marche.be',
            'detail' => "Employé jdupont ; Citoyen {$citoyen->mail}",
        ]]);
    });

    it('reports an address held by two employes or by an employe and a list', function (): void {
        integrityEmploye('jdupont', 'jean.dupont@ac.marche.be');
        integrityEmploye('jdupont2', 'jean.dupont@ac.marche.be');
        integrityEmploye('secretariat', 'secretariat@marche.be');
        integrityList('secretariat_list', 'secretariat@marche.be');

        expect(array_column(integrityIssues(IntegrityIssueEnum::DuplicateAddress), 'detail'))->toEqualCanonicalizing([
            'Employé jdupont ; Employé jdupont2',
            'Employé secretariat ; Listes de diffusion secretariat_list',
        ]);
    });
});

describe('other checks', function (): void {
    it('reports a group without address and an employe under an unmanaged domain', function (): void {
        integrityList('orphelin', null);
        integrityEmploye('amartin', 'alice.martin@example.com');

        expect(array_column(integrityIssues(), 'type'))->toEqualCanonicalizing([
            IntegrityIssueEnum::ListWithoutAddress->value,
            IntegrityIssueEnum::UnknownDomain->value,
        ]);
    });

    it('reports a login without citoyen and a wrong home directory', function (): void {
        VirtualUser::factory()->create(['username' => 'orphan@marche.be']);
        $citoyen = Citoyen::factory()->create(['homeDirectory' => '/tmp/wrong']);

        expect(integrityIssues())->toEqualCanonicalizing([
            [
                'type' => IntegrityIssueEnum::LoginWithoutCitoyen->value,
                'subject' => 'orphan@marche.be',
                'detail' => 'Aucune fiche citoyen ne porte cette adresse.',
            ],
            [
                'type' => IntegrityIssueEnum::CitoyenHomeDirectory->value,
                'subject' => $citoyen->mail,
                'detail' => sprintf('« /tmp/wrong » au lieu de « %s »', Citoyen::homeDirectoryFor($citoyen->mail)),
            ],
        ]);
    });

    it('reports nothing when the data is consistent', function (): void {
        integrityEmploye('amartin', 'alice.martin@ac.marche.be');
        Citoyen::factory()->create();
        integrityList('conseil', 'conseil@marche.be', ['alice.martin@ac.marche.be']);

        expect(integrityIssues())->toBe([]);
    });
});

describe('page', function (): void {
    it('lists the anomalies and filters them by type', function (): void {
        integrityList('conseil', 'conseil@marche.be', ['parti@marche.be', 'not an address']);

        $issues = app(EmailIntegrityChecker::class)->check();
        $unknown = collect($issues)->firstWhere('type', IntegrityIssueEnum::UnknownListMember->value)['key'];
        $invalid = collect($issues)->firstWhere('type', IntegrityIssueEnum::InvalidListMember->value)['key'];

        livewire(IntegrityCheckPage::class)
            ->assertSuccessful()
            ->loadTable()
            ->assertCanSeeTableRecords([$unknown, $invalid])
            ->filterTable('type', IntegrityIssueEnum::InvalidListMember->value)
            ->assertCanSeeTableRecords([$invalid])
            ->assertCanNotSeeTableRecords([$unknown]);
    });

    it('is denied to a user without ROLE_EMAIL_ADMIN', function (): void {
        $this->actingAs(User::factory()->create(['is_administrator' => false]));

        livewire(IntegrityCheckPage::class)->assertForbidden();
    });
});
