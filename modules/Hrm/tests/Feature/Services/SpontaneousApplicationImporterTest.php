<?php

declare(strict_types=1);

use AcMarche\Hrm\Enums\StatusEnum;
use AcMarche\Hrm\Exceptions\GuichetCitoyenException;
use AcMarche\Hrm\Models\Application;
use AcMarche\Hrm\Models\Employee;
use AcMarche\Hrm\Models\Employer;
use AcMarche\Hrm\Models\JobFunction;
use AcMarche\Hrm\Services\SpontaneousApplicationImporter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    config()->set('hrm.guichet_citoyen', [
        'uri' => 'https://guichet.test',
        'username' => 'api-user',
        'password' => 'api-key',
        'timeout' => 5,
        'cache_ttl' => 0,
        'spontaneous_application_form' => 'candidature-spontanee',
    ]);

    /*
     * Http::fake() appends stubs and the first match wins, so the answer is read from the
     * test's state at request time, letting a test turn the download into a failure.
     */
    test()->letterStatus = 200;
    Http::fake(fn () => Http::response(test()->letterStatus === 200 ? '%PDF-letter' : '', test()->letterStatus));
});

/**
 * A row as SpontaneousApplicationRepository builds it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function importableApplication(array $overrides = []): array
{
    return [
        'id' => 754,
        'number' => '193-754',
        'received_at' => Carbon::parse('2026-11-30 15:58:11'),
        'last_name' => 'Dupont',
        'first_name' => 'Marie',
        'email' => 'Marie.Dupont@example.com',
        'phone' => '0470 12 34 56',
        'address' => 'Rue Neuve 5, 6900 Marche-en-Famenne',
        'street' => 'Rue Neuve 5',
        'postal_code' => '6900',
        'city' => 'Marche-en-Famenne',
        'national_registry_number' => null,
        'institution' => 'CPAS de Marche-en-Famenne',
        'fields_of_work' => ['Administratif', 'Enfance'],
        'functions' => ['Employé(e) administratif(ve)', 'Secrétaire', 'Puériculteur(trice)', 'Graphiste'],
        'diplomas' => 'Primaire, Secondaire inférieur, Secondaire supérieur',
        'has_trainings' => 'Non',
        'experience' => 'Oui et je travaille actuellement',
        'status' => 'Réponse envoyée / Terminé',
        'is_closed' => true,
        'motivation_letter' => ['filename' => 'Lettre.pdf', 'url' => 'https://guichet.test/candidature-spontanee/754/download?hash=abc'],
        'summary' => null,
        'backoffice_url' => null,
        ...$overrides,
    ];
}

it('creates a candidate with one spontaneous application per wished job function', function (): void {
    $cpas = Employer::factory()->create(['name' => 'CPAS', 'slug' => 'cpas']);
    $administration = JobFunction::factory()->create(['name' => 'Employé d’administration']);
    $childcare = JobFunction::factory()->create(['name' => 'Puériculteur']);

    $employee = app(SpontaneousApplicationImporter::class)->import(importableApplication());

    expect($employee)
        ->status->toBe(StatusEnum::APPLICATION)
        ->last_name->toBe('DUPONT')
        ->private_email->toBe('marie.dupont@example.com')
        ->private_mobile->toBe('0470 12 34 56')
        ->postal_code->toBe(6900)
        ->diploma_level->toBe("Certificat d'Enseignement Secondaire Supérieur");

    $applications = $employee->applications()->get();
    expect($applications->pluck('job_function_id')->sort()->values()->all())->toBe([$administration->id, $childcare->id, JobFunction::query()->where('name', 'Graphiste')->value('id')])
        ->and($applications->every(fn (Application $application): bool => $application->is_spontaneous
            && $application->employer_id === $cpas->id
            && $application->mail_reference === 'Guichet citoyen 193-754'
            && $application->received_at->toDateString() === '2026-11-30'
            && str_contains((string) $application->notes, 'Graphiste')))->toBeTrue();

    Storage::disk('local')->assertExists($applications->first()->file);
    expect(Storage::disk('local')->get($applications->first()->file))->toBe('%PDF-letter');
});

it('adds a wished function missing from the job functions', function (): void {
    $administration = JobFunction::factory()->create(['name' => 'Employé d’administration']);

    $employee = app(SpontaneousApplicationImporter::class)->import(importableApplication([
        'functions' => ['Employé(e) administratif(ve)', 'Graphiste'],
    ]));

    $graphicDesigner = JobFunction::query()->where('name', 'Graphiste')->sole();
    expect($employee->applications()->pluck('job_function_id')->sort()->values()->all())
        ->toBe([$administration->id, $graphicDesigner->id])
        ->and(JobFunction::query()->count())->toBe(2);
});

it('attaches the application to the employee already holding the email', function (): void {
    $existing = Employee::factory()->create(['private_email' => 'marie.dupont@example.com', 'status' => StatusEnum::AGENT->value]);

    $employee = app(SpontaneousApplicationImporter::class)->import(importableApplication(['functions' => []]));

    expect($employee->id)->toBe($existing->id)
        ->and($existing->refresh()->status)->toBe(StatusEnum::AGENT)
        ->and($existing->applications()->count())->toBe(1);
});

it('does not import the same application twice', function (): void {
    $importer = app(SpontaneousApplicationImporter::class);

    $importer->import(importableApplication());

    expect($importer->import(importableApplication()))->toBeNull()
        ->and(Employee::query()->count())->toBe(1);
});

it('creates nothing when the motivation letter cannot be downloaded', function (): void {
    test()->letterStatus = 403;

    expect(fn () => app(SpontaneousApplicationImporter::class)->import(importableApplication()))
        ->toThrow(GuichetCitoyenException::class);

    expect(Employee::query()->count())->toBe(0)
        ->and(Application::query()->count())->toBe(0);
});

it('refuses an application not yet answered', function (): void {
    expect(fn () => app(SpontaneousApplicationImporter::class)->import(importableApplication([
        'status' => 'Candidature reçue, en traitement',
        'is_closed' => false,
    ])))->toThrow(InvalidArgumentException::class);

    expect(Employee::query()->count())->toBe(0);
    Http::assertNothingSent();
});
