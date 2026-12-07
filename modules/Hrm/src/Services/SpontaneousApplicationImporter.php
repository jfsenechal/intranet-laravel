<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Services;

use AcMarche\Hrm\Enums\StatusEnum;
use AcMarche\Hrm\Exceptions\GuichetCitoyenException;
use AcMarche\Hrm\Models\Application;
use AcMarche\Hrm\Models\Employee;
use AcMarche\Hrm\Models\Employer;
use AcMarche\Hrm\Models\JobFunction;
use Illuminate\Support\Carbon;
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
 *
 * The rest of the form follows the candidate: the birth date on the record, the answers that
 * have no column of their own (nationality, licence, languages, studies, jobs, comment) in the
 * notes, each diploma and certified training as a diploma with its copy, and the CV, other
 * documents and summary PDF of the Guichet as documents.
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

    private const DATE_FORMAT = 'd/m/Y';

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

        $storedFiles = [];

        try {
            $file = $this->storeApplicationFile($application, $storedFiles);
            $diplomas = $this->storeDiplomas($application, $storedFiles);
            $documents = $this->storeDocuments($application, $storedFiles);

            return DB::connection((new Employee)->getConnectionName())->transaction(function () use ($application, $file, $diplomas, $documents): Employee {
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

                foreach ($diplomas as $diploma) {
                    $employee->diplomas()->create($diploma);
                }

                foreach ($documents as $document) {
                    $employee->documents()->create($document);
                }

                $profile = $this->profile($application);
                if ($profile !== '') {
                    $employee->update(['notes' => mb_trim(($employee->notes ?? '').$profile)]);
                }

                return $employee;
            });
        } catch (Throwable $throwable) {
            Storage::disk('local')->delete($storedFiles);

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
            'birth_date' => $application['birth_date'] ?? null,
            'diploma_level' => $this->diplomaLevel($application['diplomas']),
            'received_at' => $application['received_at'] ?? now(),
            'user_add' => $this->userAdd(),
        ]);
    }

    private function userAdd(): string
    {
        return auth()->user()?->username ?? 'guichet-citoyen';
    }

    /**
     * The motivation letter, or the summary PDF of the Guichet when there is no letter,
     * copied to the candidates directory.
     *
     * @param  array<string, mixed>  $application
     * @param  list<string>  $storedFiles
     *
     * @throws GuichetCitoyenException
     */
    private function storeApplicationFile(array $application, array &$storedFiles): ?string
    {
        $file = $application['motivation_letter'] ?? $application['summary'] ?? null;

        return $file === null ? null : $this->storeFile($file, 'candidates', $storedFiles);
    }

    /**
     * The secondary and higher studies, and the trainings that ended with a certificate, with
     * the copy of their diploma.
     *
     * @param  array<string, mixed>  $application
     * @param  list<string>  $storedFiles
     * @return list<array{name: string, certificate_file: ?string, user_add: string}>
     *
     * @throws GuichetCitoyenException
     */
    private function storeDiplomas(array $application, array &$storedFiles): array
    {
        $diplomas = [];

        $secondary = $application['secondary_studies'] ?? null;
        if ($secondary !== null) {
            $diplomas[] = [
                'name' => $this->describe('Secondaire supérieur', [
                    $secondary['orientation'],
                    $secondary['option'] === null ? null : 'option '.$secondary['option'],
                    $secondary['school'],
                ], $secondary['obtained_at']),
                'file' => $secondary['file'],
            ];
        }

        foreach ($application['higher_studies'] ?? [] as $study) {
            $diplomas[] = [
                'name' => $this->describe($study['level'], [
                    $study['title'],
                    $study['option'] === null ? null : 'option '.$study['option'],
                    $study['school'],
                ], $study['obtained_at']),
                'file' => $study['file'],
            ];
        }

        foreach ($application['trainings'] ?? [] as $training) {
            if ($training['is_certified'] !== 'Oui' && $training['file'] === null) {
                continue;
            }
            $diplomas[] = [
                'name' => $this->describe('Formation', [$training['title'], $training['school']], $training['obtained_at']),
                'file' => $training['file'],
            ];
        }

        $records = [];
        foreach ($diplomas as $diploma) {
            $records[] = [
                'name' => Str::limit($diploma['name'], 150, ''),
                'certificate_file' => $diploma['file'] === null ? null : $this->storeFile($diploma['file'], 'diplomas', $storedFiles),
                'user_add' => $this->userAdd(),
            ];
        }

        return $records;
    }

    /**
     * The CV, the other documents and the summary PDF of the Guichet.
     *
     * @param  array<string, mixed>  $application
     * @param  list<string>  $storedFiles
     * @return list<array{name: string, file_name: string, mime: string, notes: string}>
     *
     * @throws GuichetCitoyenException
     */
    private function storeDocuments(array $application, array &$storedFiles): array
    {
        $files = [];
        if (($application['curriculum_vitae'] ?? null) !== null) {
            $files[] = ['Curriculum vitae', $application['curriculum_vitae']];
        }
        foreach ($application['other_documents'] ?? [] as $document) {
            $files[] = ['Autre document', $document];
        }
        if (($application['summary'] ?? null) !== null) {
            $files[] = ['Récapitulatif de la candidature', $application['summary']];
        }

        $documents = [];
        foreach ($files as [$label, $file]) {
            $path = $this->storeFile($file, 'documents', $storedFiles);
            $documents[] = [
                'name' => Str::limit($label.' - '.$file['filename'], 150, ''),
                'file_name' => $path,
                'mime' => Storage::disk('local')->mimeType($path) ?: '',
                'notes' => 'Guichet citoyen n°'.$application['number'],
            ];
        }

        return $documents;
    }

    /**
     * Download a file of the Guichet into one of the upload directories of the module.
     *
     * @param  array{filename: string, url: string}  $file
     * @param  list<string>  $storedFiles  Every path written, to remove them if the import fails.
     *
     * @throws GuichetCitoyenException
     */
    private function storeFile(array $file, string $directory, array &$storedFiles): string
    {
        $extension = Str::lower(pathinfo($file['filename'], PATHINFO_EXTENSION)) ?: 'pdf';
        $path = mb_rtrim((string) config('hrm.uploads.'.$directory), '/').'/'.Str::random(40).'.'.$extension;

        Storage::disk('local')->put($path, $this->client->downloadFile($file['url']));
        $storedFiles[] = $path;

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
     * The answers of the form that have no column of their own, appended to the candidate's notes.
     *
     * @param  array<string, mixed>  $application
     */
    private function profile(array $application): string
    {
        $lines = [];

        foreach ([
            'Nationalité' => $application['nationality'] ?? null,
            'Permis de conduire' => $application['driving_licences'] ?? null,
            'Possède un véhicule' => $application['has_vehicle'] ?? null,
            "Reconnu par l'AVIQ" => $application['is_aviq_recognised'] ?? null,
            'Langues' => implode(', ', $application['languages'] ?? []) ?: null,
        ] as $label => $value) {
            if ($value !== null) {
                $lines[] = e($label.' : '.$value);
            }
        }

        $secondary = $application['secondary_studies'] ?? null;
        if ($secondary !== null) {
            $lines[] = e('Études secondaires : '.$this->describe($secondary['orientation'] ?? 'Secondaire', [
                $secondary['option'] === null ? null : 'option '.$secondary['option'],
                $secondary['school'],
            ], $secondary['obtained_at']));
        }

        foreach ($application['higher_studies'] ?? [] as $study) {
            $lines[] = e($study['level'].' : '.$this->describe((string) $study['title'], [
                $study['option'] === null ? null : 'option '.$study['option'],
                $study['school'],
            ], $study['obtained_at']));
        }

        foreach ($application['trainings'] ?? [] as $training) {
            $certificate = $training['is_certified'] === null ? null : 'certificat obtenu : '.$training['is_certified'];
            $lines[] = e('Formation : '.$this->describe((string) $training['title'], [$training['school'], $certificate], $training['obtained_at']));
        }

        $job = $application['current_job'] ?? null;
        if ($job !== null) {
            $lines[] = $this->jobLine('Emploi actuel', $job, $this->period('depuis le', $job['started_at']));
        }

        foreach ($application['previous_jobs'] ?? [] as $previousJob) {
            $period = $previousJob['ended_at'] === null
                ? $this->period('depuis le', $previousJob['started_at'])
                : mb_trim($this->period('du', $previousJob['started_at']).' '.$this->period('au', $previousJob['ended_at']));
            $lines[] = $this->jobLine('Emploi précédent', $previousJob, $period);
        }

        if (($application['comment'] ?? null) !== null) {
            $lines[] = e('Commentaire : ').nl2br(e($application['comment']), false);
        }

        if ($lines === []) {
            return '';
        }

        $title = 'Candidature spontanée du Guichet citoyen n°'.$application['number'];

        return '<p><strong>'.e($title).'</strong></p>'
            .implode('', array_map(fn (string $line): string => '<p>'.$line.'</p>', $lines));
    }

    /**
     * @param  array{profession: ?string, employer: ?string, missions: ?string}  $job
     */
    private function jobLine(string $label, array $job, string $period): string
    {
        $line = e($label.' : '.implode(', ', array_filter([
            $job['profession'],
            $job['employer'] === null ? null : 'chez '.$job['employer'],
            $period ?: null,
        ])));

        return $job['missions'] === null ? $line : $line.'<br>'.nl2br(e($job['missions']), false);
    }

    /**
     * "Supérieur type court - Gestion informatique, option Programmation, IESN (22/06/2003)"
     *
     * @param  list<?string>  $details
     */
    private function describe(string $subject, array $details, ?string $date): string
    {
        $details = array_filter($details);
        $text = $details === [] ? $subject : $subject.' - '.implode(', ', $details);

        return $date === null ? $text : $text.' ('.$this->formatDate($date).')';
    }

    private function period(string $prefix, ?string $date): string
    {
        return $date === null ? '' : $prefix.' '.$this->formatDate($date);
    }

    private function formatDate(string $date): string
    {
        try {
            return Carbon::parse($date)->format(self::DATE_FORMAT);
        } catch (Throwable) {
            return $date;
        }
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
