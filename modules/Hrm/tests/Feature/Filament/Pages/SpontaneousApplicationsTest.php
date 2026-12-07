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
