<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Services;

use AcMarche\Hrm\Enums\StatusEnum;
use AcMarche\Hrm\Exceptions\GuichetCitoyenException;
use AcMarche\Hrm\Models\Application;
use AcMarche\Hrm\Models\Employee;
use AcMarche\Hrm\Models\Employer;
use AcMarche\Hrm\Models\JobFunction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Turns a spontaneous application of the Guichet citoyen into a candidate of the module.
 *
 * The candidate is the employee holding the same private email, or a new employee with the
 * "Candidature" status. Each wished function becomes one application, as HR encodes them by
 * hand, so the candidate shows up under every function they asked for. The Guichet number is
 * kept as the mail reference ("Guichet citoyen 193-754"), which is how an application already
 * imported is recognised.
 */
final readonly class SpontaneousApplicationImporter
{
    /**
     * The workflow status an application must have reached on the Guichet citoyen before it
     * may be imported: HR imports only the applications already answered.
     */
    public const IMPORTABLE_STATUS = 'Réponse envoyée / Terminé';

    private const REFERENCE_PREFIX = 'Guichet citoyen ';

    /**
     * The functions of the form, matched to the job functions of the module by name.
     * A function missing here is looked up under its own name, and any job function not found
     * is added to the list, so every wished function gets its application.
     *
     * @var array<string, string>
     */
    private const JOB_FUNCTIONS = [
        'Employé(e) administratif(ve)' => 'Employé d’administration',
        'Secrétaire' => 'Employé d’administration',
        'Sécrétaire médicale' => 'Employé d’administration',
        "Agent d'accueil" => 'Accueil',
        'Accueillant(e)' => 'Accueillant',
        'Aide-soignant(e)' => 'Aide-soignant',
        'Animateur(trice)/Coordinateur(trice)' => 'Animateur',
        'Assistant(e) logistique en unité de soins' => 'Assistant logistique en unité de soins',
        'Assistant(e) social(e)' => 'Travailleur social',
        'Chauffeur(euse)' => 'Chauffeur',
        'Commis(e) de cuisine' => 'Cuisine/ horeca',
        'Cuisinier(ière)' => 'Cuisine/ horeca',
        'Comptable/ aide-comptable' => 'Comptable/ aide-comptable',
        'Educateur(trice)' => 'Educateur',
        'Educateur(trice) A1' => 'Educateur',
        'Educateur(trice) A2' => 'Educateur',
        'Ergothérapeute' => 'Ergothérapeute',
        'Etudiant(e)' => 'Etudiant',
        'Infirmier(ère)' => 'Infirmier',
        'Informaticien(ne)' => 'Informaticien',
        'Instituteur(trice)' => 'Instituteur/ Professeur',
        'Professeur de sport' => 'Instituteur/ Professeur',
        'Kinésithérapeute' => 'Kinésithérapeute',
        'Maitre-nageur(euse)' => 'Maitre-nageur',
        'Ouvrier(ère) polyvalent(e)' => 'Ouvrier',
        'Ouvrier(ère) parcs et jardins' => 'Ouvrier',
        'Ouvrier(ère) voiries' => 'Ouvrier',
        'Psychologue' => 'Psychologue',
        'Psychomotricien(ne)' => 'Psychomotricien',
        'Puériculteur(trice)' => 'Puériculteur',
        'Stagiaire' => 'Stagiaire',
        'Technicien(ne) de surface' => 'Technicien de surface',
        'Autre' => 'Autres spécifiques',
    ];

    /**
     * The institutions of the form, matched to the employers of the module by slug.
     *
     * @var array<string, string>
     */
    private const EMPLOYERS = [
        'Ville de Marche-en-Famenne' => 'ville',
        'CPAS de Marche-en-Famenne' => 'cpas',
        'RESCAM' => 'rescam',
    ];

    /**
     * The diplomas of the form from the highest down, with the level of the module they stand for.
     *
     * @var array<string, string>
     */
    private const DIPLOMA_LEVELS = [
        'Supérieur type long' => "Certificat d'Enseignement Supérieur de type long (Master)",
        'Supérieur type court' => "Certificat d'Enseignement Supérieur de type court (Baccalauréat)",
        'Secondaire supérieur' => "Certificat d'Enseignement Secondaire Supérieur",
        'Secondaire inférieur' => "Certificat d'Enseignement Secondaire Inférieur",
        'Primaire' => "Certificat d'Enseignement Primaire",
        'Pas de diplôme' => 'Néant',
    ];

    public function __construct(private GuichetCitoyenClient $client) {}

    public static function reference(array $application): string
    {
        return self::REFERENCE_PREFIX.$application['number'];
    }

    /**
     * @param  array<string, mixed>  $application
     */
    public static function hasImportableStatus(array $application): bool
    {
        return ($application['status'] ?? null) === self::IMPORTABLE_STATUS;
    }

    /**
     * The references of the given applications already imported.
     *
     * @param  iterable<array<string, mixed>>  $applications
     * @return array<string, true>
     */
    public function importedReferences(iterable $applications): array
    {
        $references = [];
        foreach ($applications as $application) {
            $references[] = self::reference($application);
        }

        if ($references === []) {
            return [];
        }

        return Application::query()
            ->whereIn('mail_reference', $references)
            ->pluck('mail_reference')
            ->mapWithKeys(fn (string $reference): array => [$reference => true])
            ->all();
    }

    public function isImported(array $application): bool
    {
        return Application::query()->where('mail_reference', self::reference($application))->exists();
    }

    /**
     * Import one application row of SpontaneousApplicationRepository, or return null when it
     * was imported before.
     *
     * @param  array<string, mixed>  $application
     *
     * @throws InvalidArgumentException when the application has not reached the importable status
     * @throws GuichetCitoyenException when the attached file cannot be downloaded
     */
    public function import(array $application): ?Employee
    {
        if (! self::hasImportableStatus($application)) {
            throw new InvalidArgumentException(
                "La candidature n°{$application['number']} n'est pas au statut « ".self::IMPORTABLE_STATUS.' ».'
            );
        }

        if ($this->isImported($application)) {
            return null;
        }

        $file = $this->storeFile($application);

        try {
            return DB::connection((new Employee)->getConnectionName())->transaction(function () use ($application, $file): Employee {
                $employee = $this->findOrCreateCandidate($application);

                $jobFunctionIds = $this->jobFunctionIds($application['functions']);

                foreach ($jobFunctionIds === [] ? [null] : $jobFunctionIds as $jobFunctionId) {
                    $employee->applications()->create([
                        'received_at' => $application['received_at'] ?? now(),
                        'employer_id' => $this->employerId($application['institution']),
                        'job_function_id' => $jobFunctionId,
                        'mail_reference' => self::reference($application),
                        'notes' => $this->notes($application),
                        'file' => $file,
                        'is_spontaneous' => true,
                        'is_public_call' => false,
                        'is_priority' => false,
                    ]);
                }

                return $employee;
            });
        } catch (Throwable $throwable) {
            if ($file !== null) {
                Storage::disk('local')->delete($file);
            }

            throw $throwable;
        }
    }

    /**
     * @param  array<string, mixed>  $application
     */
    private function findOrCreateCandidate(array $application): Employee
    {
        $email = Str::lower(mb_trim((string) $application['email']));

        if ($email !== '') {
            $existing = Employee::query()->whereRaw('LOWER(private_email) = ?', [$email])->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $phone = mb_trim((string) $application['phone']);
        $isMobile = preg_match('/^(\+324|00324|04)/', (string) preg_replace('/[\s.\/-]/', '', $phone)) === 1;

        return Employee::query()->create([
            'status' => StatusEnum::APPLICATION,
            'last_name' => Str::upper($application['last_name']),
            'first_name' => $application['first_name'],
            'private_email' => $email !== '' ? $email : null,
            'private_mobile' => $isMobile ? $phone : null,
            'private_phone' => $isMobile || $phone === '' ? null : $phone,
            'address' => $application['street'] ?: null,
            'postal_code' => is_numeric($application['postal_code']) ? (int) $application['postal_code'] : null,
            'city' => $application['city'] ?: null,
            'national_registry_number' => $application['national_registry_number'] ?: null,
            'diploma_level' => $this->diplomaLevel($application['diplomas']),
            'received_at' => $application['received_at'] ?? now(),
            'user_add' => auth()->user()?->username ?? 'guichet-citoyen',
        ]);
    }

    /**
     * The motivation letter, or the summary PDF of the Guichet when there is no letter,
     * copied to the candidates directory.
     *
     * @param  array<string, mixed>  $application
     *
     * @throws GuichetCitoyenException
     */
    private function storeFile(array $application): ?string
    {
        $file = $application['motivation_letter'] ?? $application['summary'] ?? null;

        if ($file === null) {
            return null;
        }

        $extension = Str::lower(pathinfo($file['filename'], PATHINFO_EXTENSION)) ?: 'pdf';
        $path = mb_rtrim((string) config('hrm.uploads.candidates'), '/').'/'.Str::random(40).'.'.$extension;

        Storage::disk('local')->put($path, $this->client->downloadFile($file['url']));

        return $path;
    }

    /**
     * @param  list<string>  $functions
     * @return list<int>
     */
    private function jobFunctionIds(array $functions): array
    {
        $names = array_values(array_unique(array_filter(array_map(
            fn (string $function): string => mb_trim(self::JOB_FUNCTIONS[$function] ?? $function),
            $functions,
        ))));

        if ($names === []) {
            return [];
        }

        /*
         * Matched on the trimmed, lowercased name: some stored names carry a trailing space
         * ("Autres spécifiques ").
         */
        $idsByName = JobFunction::query()
            ->get(['id', 'name'])
            ->mapWithKeys(fn (JobFunction $jobFunction): array => [Str::lower(mb_trim($jobFunction->name)) => $jobFunction->id])
            ->all();

        $ids = [];
        foreach ($names as $name) {
            $key = Str::lower($name);
            $idsByName[$key] ??= JobFunction::query()->create(['name' => $name])->id;
            $ids[] = $idsByName[$key];
        }

        return array_values(array_unique($ids));
    }

    private function employerId(?string $institution): ?int
    {
        $slug = self::EMPLOYERS[(string) $institution] ?? null;

        return $slug === null ? null : Employer::query()->where('slug', $slug)->value('id');
    }

    private function diplomaLevel(?string $diplomas): ?string
    {
        foreach (self::DIPLOMA_LEVELS as $needle => $level) {
            if (str_contains((string) $diplomas, $needle)) {
                return $level;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $application
     */
    private function notes(array $application): string
    {
        $lines = [
            'Importée du Guichet citoyen (n°'.$application['number'].')',
            'Domaines : '.(implode(', ', $application['fields_of_work']) ?: '—'),
            'Fonctions souhaitées : '.(implode(', ', $application['functions']) ?: '—'),
            'Diplômes : '.($application['diplomas'] ?: '—'),
            'Formations suivies : '.($application['has_trainings'] ?: '—'),
            'Expérience professionnelle : '.($application['experience'] ?: '—'),
        ];

        return implode('', array_map(fn (string $line): string => '<p>'.e($line).'</p>', $lines));
    }
}
