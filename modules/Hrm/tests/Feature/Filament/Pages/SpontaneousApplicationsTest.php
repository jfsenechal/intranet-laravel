<?php

declare(strict_types=1);

use AcMarche\Hrm\Enums\StatusEnum;
use AcMarche\Hrm\Filament\Pages\SpontaneousApplications;
use AcMarche\Hrm\Filament\Resources\Employees\EmployeeResource;
use AcMarche\Hrm\Models\Application;
use AcMarche\Hrm\Models\Employee;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

const GUICHET_URI = 'https://guichet.test';

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('hrm-panel'));
    auth()->user()->update(['is_administrator' => true]);

    config()->set('hrm.guichet_citoyen', [
        'uri' => GUICHET_URI,
        'username' => 'api-user',
        'password' => 'api-key',
        'timeout' => 5,
        'cache_ttl' => 0,
        'spontaneous_application_form' => 'candidature-spontanee',
    ]);
});

/**
 * A submission shaped like the live list endpoint with include-fields and include-workflow.
 *
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function spontaneousApplication(int $id, array $fields = [], bool $isClosed = false): array
{
    return [
        'id' => $id,
        'display_id' => "193-{$id}",
        'receipt_time' => '2026-11-30T15:58:11',
        'backoffice_url' => GUICHET_URI."/backoffice/management/candidature-spontanee/{$id}/",
        'fields' => [
            'nom' => 'Dupont',
            'prenom' => 'Marie',
            'mail' => 'marie.dupont@example.com',
            'tel' => '0470000000',
            'pour_quelles_institutions_souhaitez_vous_postuler' => 'Ville de Marche-en-Famenne',
            'administratif' => 'Employé(e) administratif(ve)',
            'administratif_structured' => [['id' => '34', 'text' => 'Employé(e) administratif(ve)']],
            'enfance' => null,
            'motivation_pj' => [
                'filename' => 'Lettre de motivation.pdf',
                'url' => GUICHET_URI."/candidature-spontanee/{$id}/download?hash=abc",
            ],
            ...$fields,
        ],
        'workflow' => [
            'status' => $isClosed
                ? ['id' => '20', 'name' => 'Réponse envoyée / Terminé', 'endpoint' => true]
                : ['id' => '1', 'name' => 'Nouvelle', 'endpoint' => false],
        ],
    ];
}

/**
 * @param  array<int, array<string, mixed>>  $applications
 */
function fakeGuichet(array $applications): void
{
    Http::fake(fn (Request $request) => str_contains($request->url(), '/download')
        ? Http::response('%PDF-letter', 200, ['Content-Type' => 'application/pdf'])
        : Http::response(['err' => 0, 'data' => $applications]));
}

it('lists the applications read from the Guichet citoyen', function (): void {
    fakeGuichet([spontaneousApplication(749), spontaneousApplication(754, ['nom' => 'Martin'])]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->assertOk()
        ->assertCanSeeTableRecords(['749', '754'])
        ->assertSee('DUPONT Marie')
        ->assertSee('Administratif');
});

it('lists the most recent applications first', function (): void {
    fakeGuichet([
        [...spontaneousApplication(749), 'receipt_time' => '2026-10-01T09:00:00'],
        [...spontaneousApplication(754), 'receipt_time' => '2026-11-30T15:58:11'],
        [...spontaneousApplication(760), 'receipt_time' => '2026-11-02T11:30:00'],
    ]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->assertCanSeeTableRecords(['754', '760', '749'], inOrder: true);
});

it('filters the applications by field of work', function (): void {
    fakeGuichet([
        spontaneousApplication(749),
        spontaneousApplication(754, ['administratif' => null, 'administratif_structured' => null, 'enfance' => 'Puériculteur(trice)']),
    ]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->filterTable('field_of_work', 'Enfance')
        ->assertCanSeeTableRecords(['754'])
        ->assertCanNotSeeTableRecords(['749']);
});

it('filters the applications by a part of the city', function (): void {
    fakeGuichet([
        spontaneousApplication(749, ['cp' => '6900', 'ville' => 'Marche-en-Famenne']),
        spontaneousApplication(754, ['cp' => '6990', 'ville' => 'Hotton']),
        spontaneousApplication(760),
    ]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->filterTable('city', ['city' => ' marche '])
        ->assertCanSeeTableRecords(['749'])
        ->assertCanNotSeeTableRecords(['754', '760']);
});

it('filters the applications by the start of the postal code', function (): void {
    fakeGuichet([
        spontaneousApplication(749, ['cp' => '6900', 'ville' => 'Marche-en-Famenne']),
        spontaneousApplication(754, ['cp' => '6990', 'ville' => 'Hotton']),
        spontaneousApplication(760, ['cp' => '5000', 'ville' => 'Namur']),
    ]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->filterTable('city', ['city' => '69'])
        ->assertCanSeeTableRecords(['749', '754'])
        ->assertCanNotSeeTableRecords(['760']);
});

it('keeps only the applications still being processed', function (): void {
    fakeGuichet([spontaneousApplication(749), spontaneousApplication(754, isClosed: true)]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->filterTable('is_closed', false)
        ->assertCanSeeTableRecords(['749'])
        ->assertCanNotSeeTableRecords(['754']);
});

it('searches the applications by name', function (): void {
    fakeGuichet([spontaneousApplication(749), spontaneousApplication(754, ['nom' => 'Martin'])]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->searchTable('martin')
        ->assertCanSeeTableRecords(['754'])
        ->assertCanNotSeeTableRecords(['749']);
});

it('downloads the motivation letter through the API credentials', function (): void {
    fakeGuichet([spontaneousApplication(749)]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->callAction(TestAction::make('download_motivation_letter')->table('749'))
        ->assertFileDownloaded('Lettre de motivation.pdf', '%PDF-letter');

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/candidature-spontanee/749/download')
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('api-user:api-key')));
});

it('explains a refused API access in the empty state', function (): void {
    Http::fake(['*' => Http::response(['err' => 1, 'err_desc' => 'Rôles insuffisants.'], 403)]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->assertSee('Rôles insuffisants.');
});

it('is reserved to the HR administrators', function (): void {
    auth()->user()->update(['is_administrator' => false]);
    Http::fake();

    livewire(SpontaneousApplications::class)->assertForbidden();

    Http::assertNothingSent();
});

it('imports an application and then opens the candidate record', function (): void {
    Storage::fake('local');
    fakeGuichet([spontaneousApplication(749, isClosed: true)]);

    $component = livewire(SpontaneousApplications::class)
        ->loadTable()
        ->callAction(TestAction::make('import')->table('749'))
        ->assertNotified('1 candidature(s) importée(s)');

    $employee = Employee::query()->where('private_email', 'marie.dupont@example.com')->first();

    $component->assertRedirect(EmployeeResource::getUrl('view', ['record' => $employee]));

    expect($employee)
        ->status->toBe(StatusEnum::APPLICATION)
        ->applications->first()->mail_reference->toBe('Guichet citoyen 193-749');

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->assertActionHidden(TestAction::make('import')->table('749'));
});

/**
 * The answers of 193-755 as the platform sends them once every field has a varname.
 *
 * @return array<string, mixed>
 */
function completeApplicationFields(): array
{
    $file = fn (string $filename, string $query): array => [
        'filename' => $filename,
        'url' => GUICHET_URI."/candidature-spontanee/755/download?{$query}",
    ];

    return [
        'date_naissance' => '1979-10-01',
        'nationalite' => 'belge',
        'permis_conduire' => 'B',
        'has_vehicule' => 'Oui',
        'aviq' => 'Oui',
        'langues_parlees_digests' => ['Albanais : Moyen', 'Anglais : Bien'],
        'has_formations' => 'Oui',
        'orientation_secondaire' => 'Général',
        'option_secondaire' => 'Sciences eco',
        'etablissement_secondaire' => 'ISR',
        'date_diplome_secondaire' => '1997-06-20',
        'fichier_diplome_secondaire' => $file('Secondaire.pdf', 'hash=secondary'),
        'etablissement_graduat_raw' => [[
            'imio_diplome_etablissement' => 'IESN',
            'imio_diplome_nom' => 'Gestion informatique',
            'imio_diplome_option' => 'Programmation',
            'imio_diplome_date_obtention' => '2003-06-22',
            'imio_diplome_fichier' => $file('Graduat.pdf', 'f=259$0$graduat'),
        ]],
        'etablissement_graduat' => 'iMio - Etablissement Diplome',
        'autres_formations_raw' => [[
            'imio_intitule_formation' => 'Formation XML',
            'imio_etablissement_formation' => 'Charleroi Gosselies',
            'imio_autres_formations' => 'Oui',
            'imio_date_obtention_formation' => '2020-05-15',
            'imio_fichier_formation' => $file('XML.pdf', 'f=263$0$training'),
        ]],
        'current_emploi_profession' => 'Webmaster',
        'current_emploi_employeur' => 'Ville de Charleroi',
        'current_emploi_date_entree' => '2022-06-12',
        'current_emploi_description' => "Créer site web\nCréer applications",
        'emplois_precedents_raw' => [[
            'imio_emplois_profession' => 'Fleuriste',
            'imio_emplois_employeur' => 'Floreal',
            'imio_emplois_date_entree' => '2024-10-05',
            'imio_emplois_date_sortie' => '2024-10-07',
            'imio_emplois_mission' => 'Créer des bouquets',
        ]],
        'curriculum_vitae_fichier' => $file('CV.pdf', 'hash=cv'),
        'autres_documents_raw' => [['fichier' => $file('Annexe.pdf', 'f=273$0$other')]],
        'commentaire_global' => 'Je voudrais un poste de chef',
    ];
}

it('imports every answer of the form with the candidate', function (): void {
    Storage::fake('local');
    $submission = spontaneousApplication(755, completeApplicationFields(), isClosed: true);
    $submission['workflow']['fields']['recapitulatif'] = [
        'filename' => 'Document_recapitulatif_CandiSpon.pdf',
        'url' => GUICHET_URI.'/candidature-spontanee/755/download?hash=summary',
    ];
    fakeGuichet([$submission]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->callAction(TestAction::make('import')->table('755'));

    $employee = Employee::query()->where('private_email', 'marie.dupont@example.com')->sole();

    expect($employee->birth_date->toDateString())->toBe('1979-10-01')
        ->and($employee->notes)->toContain('Nationalité : belge')
        ->toContain('Permis de conduire : B')
        ->toContain('Possède un véhicule : Oui')
        ->toContain('Reconnu par l&#039;AVIQ : Oui')
        ->toContain('Langues : Albanais : Moyen, Anglais : Bien')
        ->toContain('Études secondaires : Général - option Sciences eco, ISR (20/06/1997)')
        ->toContain('Supérieur type court : Gestion informatique - option Programmation, IESN (22/06/2003)')
        ->toContain('Formation : Formation XML - Charleroi Gosselies, certificat obtenu : Oui (15/05/2020)')
        ->toContain('Emploi actuel : Webmaster, chez Ville de Charleroi, depuis le 12/06/2022<br>Créer site web<br>')
        ->toContain('Emploi précédent : Fleuriste, chez Floreal, du 05/10/2024 au 07/10/2024<br>Créer des bouquets')
        ->toContain('Commentaire : Je voudrais un poste de chef')
        ->and($employee->applications()->sole()->notes)->toContain('Formations suivies : Oui');

    expect($employee->diplomas()->orderBy('id')->pluck('name')->all())->toBe([
        'Secondaire supérieur - Général, option Sciences eco, ISR (20/06/1997)',
        'Supérieur type court - Gestion informatique, option Programmation, IESN (22/06/2003)',
        'Formation - Formation XML, Charleroi Gosselies (15/05/2020)',
    ])->and($employee->documents()->orderBy('id')->pluck('name')->all())->toBe([
        'Curriculum vitae - CV.pdf',
        'Autre document - Annexe.pdf',
        'Récapitulatif de la candidature - Document_recapitulatif_CandiSpon.pdf',
    ]);

    foreach ([...$employee->diplomas()->pluck('certificate_file'), ...$employee->documents()->pluck('file_name')] as $path) {
        Storage::disk('local')->assertExists($path);
    }
    Http::assertSent(fn (Request $request): bool => $request->url() === GUICHET_URI.'/candidature-spontanee/755/download?f=259$0$graduat');
});

it('keeps no file nor candidate when an attachment cannot be downloaded', function (): void {
    Storage::fake('local');
    Http::fake(fn (Request $request) => match (true) {
        str_contains($request->url(), 'hash=cv') => Http::response('', 404),
        str_contains($request->url(), '/download') => Http::response('%PDF', 200),
        default => Http::response(['err' => 0, 'data' => [spontaneousApplication(755, completeApplicationFields(), isClosed: true)]]),
    });

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->callAction(TestAction::make('import')->table('755'))
        ->assertNotified('0 candidature(s) importée(s)');

    expect(Employee::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('imports the selected applications in bulk', function (): void {
    Storage::fake('local');
    fakeGuichet([
        spontaneousApplication(749, isClosed: true),
        spontaneousApplication(754, ['nom' => 'Martin', 'mail' => 'paul.martin@example.com'], isClosed: true),
        spontaneousApplication(760, ['nom' => 'Leroy', 'mail' => 'luc.leroy@example.com']),
    ]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->selectTableRecords(['749', '754', '760'])
        ->callAction(TestAction::make('import_selected')->table()->bulk())
        ->assertNotified('2 candidature(s) importée(s)')
        ->assertNoRedirect();

    expect(Application::query()->pluck('mail_reference')->sort()->values()->all())
        ->toBe(['Guichet citoyen 193-749', 'Guichet citoyen 193-754']);
});

it('does not import an application still being processed', function (): void {
    fakeGuichet([spontaneousApplication(749)]);

    livewire(SpontaneousApplications::class)
        ->loadTable()
        ->assertActionDisabled(TestAction::make('import')->table('749'));

    expect(Employee::query()->count())->toBe(0);
});
