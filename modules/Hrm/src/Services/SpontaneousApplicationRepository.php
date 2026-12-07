<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Services;

use AcMarche\Hrm\Exceptions\GuichetCitoyenException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The spontaneous applications of the Guichet citoyen, flattened into table rows.
 *
 * The form asks for the wished functions through one checkbox list per field of work
 * ("administratif", "ouvrier"…), each sent as its own field; the rows gather them back into
 * a list of fields of work and a list of functions.
 */
final readonly class SpontaneousApplicationRepository
{
    /**
     * The checkbox lists of the form, keyed by their varname, with the field of work they stand for.
     *
     * @var array<string, string>
     */
    public const FIELDS_OF_WORK = [
        'administratif' => 'Administratif',
        'ouvrier' => 'Ouvrier',
        'social' => 'Social',
        'technique' => 'Technique',
        'nettoyage' => 'Nettoyage',
        'cuisine' => 'Cuisine',
        'enseignement' => 'Enseignement',
        'enfance' => 'Enfance',
        'soignant' => 'Soignant',
    ];

    /**
     * The platform writes receipt times in Belgian local time without an offset: a submission
     * received at "15:58:11" had its first workflow status at "14:58:27+00:00".
     */
    private const TIMEZONE = 'Europe/Brussels';

    private const CACHE_KEY = 'hrm:guichet-citoyen:spontaneous-applications';

    /**
     * The blocks of higher studies, keyed by their varname, with the diploma level they stand for.
     *
     * @var array<string, string>
     */
    private const HIGHER_STUDIES = [
        'etablissement_graduat' => 'Supérieur type court',
        'etablissement_license' => 'Supérieur type long',
    ];

    public function __construct(
        private GuichetCitoyenClient $client,
        private int $cacheTtl,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            client: app(GuichetCitoyenClient::class),
            cacheTtl: (int) config('hrm.guichet_citoyen.cache_ttl', 0),
        );
    }

    /**
     * Every application, keyed by submission id, most recent first.
     *
     * @return array<int|string, array{
     *     id: int|string,
     *     number: string,
     *     received_at: ?Carbon,
     *     last_name: string,
     *     first_name: string,
     *     email: ?string,
     *     phone: ?string,
     *     address: string,
     *     street: string,
     *     postal_code: string,
     *     city: string,
     *     national_registry_number: ?string,
     *     institution: ?string,
     *     fields_of_work: list<string>,
     *     functions: list<string>,
     *     diplomas: ?string,
     *     has_trainings: ?string,
     *     experience: ?string,
     *     birth_date: ?string,
     *     nationality: ?string,
     *     driving_licences: ?string,
     *     has_vehicle: ?string,
     *     is_aviq_recognised: ?string,
     *     languages: list<string>,
     *     secondary_studies: ?array{orientation: ?string, option: ?string, school: ?string, obtained_at: ?string, file: ?array{filename: string, url: string}},
     *     higher_studies: list<array{level: string, school: ?string, title: ?string, option: ?string, obtained_at: ?string, file: ?array{filename: string, url: string}}>,
     *     trainings: list<array{title: ?string, school: ?string, is_certified: ?string, obtained_at: ?string, file: ?array{filename: string, url: string}}>,
     *     current_job: ?array{profession: ?string, employer: ?string, started_at: ?string, missions: ?string},
     *     previous_jobs: list<array{profession: ?string, employer: ?string, started_at: ?string, ended_at: ?string, missions: ?string}>,
     *     curriculum_vitae: ?array{filename: string, url: string},
     *     other_documents: list<array{filename: string, url: string}>,
     *     comment: ?string,
     *     status: ?string,
     *     is_closed: bool,
     *     motivation_letter: ?array{filename: string, url: string},
     *     summary: ?array{filename: string, url: string},
     *     backoffice_url: ?string,
     * }>
     *
     * Dates are given as on the platform, "Y-m-d".
     *
     * @throws GuichetCitoyenException
     */
    public function all(): array
    {
        if ($this->cacheTtl <= 0) {
            return $this->fetch();
        }

        return Cache::remember(self::CACHE_KEY, $this->cacheTtl, fn (): array => $this->fetch());
    }

    /**
     * Drop the cached applications, so the next read hits the API again.
     */
    public function refresh(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @param  array<string, mixed>  $submission
     * @return array<string, mixed>
     */
    private static function toRow(array $submission): array
    {
        /** @var array<string, mixed> $fields */
        $fields = $submission['fields'] ?? [];

        $fieldsOfWork = [];
        $functions = [];
        foreach (self::FIELDS_OF_WORK as $varname => $label) {
            if (blank($fields[$varname] ?? null)) {
                continue;
            }
            $fieldsOfWork[] = $label;
            array_push($functions, ...self::functionsOf($fields, $varname));
        }

        $street = mb_trim(implode(' ', array_filter([
            $fields['rue'] ?? null,
            $fields['numero'] ?? null,
            filled($fields['boite'] ?? null) ? 'bte '.$fields['boite'] : null,
        ])));
        $city = mb_trim(implode(' ', array_filter([$fields['cp'] ?? null, $fields['ville'] ?? null])));

        return [
            'id' => $submission['id'],
            'number' => (string) ($submission['display_id'] ?? $submission['id']),
            'received_at' => filled($submission['receipt_time'] ?? null) ? Carbon::parse($submission['receipt_time'], self::TIMEZONE) : null,
            'last_name' => (string) ($fields['nom'] ?? ''),
            'first_name' => (string) ($fields['prenom'] ?? ''),
            'email' => $fields['mail'] ?? null,
            'phone' => $fields['tel'] ?? null,
            'address' => implode(', ', array_filter([$street, $city])),
            'street' => $street,
            'postal_code' => mb_trim((string) ($fields['cp'] ?? '')),
            'city' => mb_trim((string) ($fields['ville'] ?? '')),
            'national_registry_number' => $fields['nn'] ?? null,
            'institution' => $fields['pour_quelles_institutions_souhaitez_vous_postuler'] ?? null,
            'fields_of_work' => $fieldsOfWork,
            'functions' => $functions,
            'diplomas' => $fields['diplomes'] ?? null,
            /*
             * The field was renamed from "had_formations" on the platform; older answers keep it.
             */
            'has_trainings' => $fields['has_formations'] ?? $fields['had_formations'] ?? null,
            'experience' => $fields['xp_professionnelle'] ?? null,
            'birth_date' => self::text($fields['date_naissance'] ?? null),
            'nationality' => self::text($fields['nationalite'] ?? null),
            'driving_licences' => self::text($fields['permis_conduire'] ?? null),
            'has_vehicle' => self::text($fields['has_vehicule'] ?? null),
            'is_aviq_recognised' => self::text($fields['aviq'] ?? null),
            'languages' => array_values(array_filter(array_map(
                self::text(...),
                is_array($fields['langues_parlees_digests'] ?? null) ? $fields['langues_parlees_digests'] : [],
            ))),
            'secondary_studies' => self::secondaryStudies($fields),
            'higher_studies' => self::higherStudies($fields),
            'trainings' => array_map(static fn (array $training): array => [
                'title' => self::text($training['imio_intitule_formation'] ?? null),
                'school' => self::text($training['imio_etablissement_formation'] ?? null),
                'is_certified' => self::text($training['imio_autres_formations'] ?? null),
                'obtained_at' => self::text($training['imio_date_obtention_formation'] ?? null),
                'file' => self::file($training['imio_fichier_formation'] ?? null),
            ], self::blockRows($fields, 'autres_formations')),
            'current_job' => filled($fields['current_emploi_profession'] ?? null) || filled($fields['current_emploi_employeur'] ?? null) ? [
                'profession' => self::text($fields['current_emploi_profession'] ?? null),
                'employer' => self::text($fields['current_emploi_employeur'] ?? null),
                'started_at' => self::text($fields['current_emploi_date_entree'] ?? null),
                'missions' => self::text($fields['current_emploi_description'] ?? null),
            ] : null,
            'previous_jobs' => array_map(static fn (array $job): array => [
                'profession' => self::text($job['imio_emplois_profession'] ?? null),
                'employer' => self::text($job['imio_emplois_employeur'] ?? null),
                'started_at' => self::text($job['imio_emplois_date_entree'] ?? null),
                'ended_at' => self::text($job['imio_emplois_date_sortie'] ?? null),
                'missions' => self::text($job['imio_emplois_mission'] ?? null),
            ], self::blockRows($fields, 'emplois_precedents')),
            'curriculum_vitae' => self::file($fields['curriculum_vitae_fichier'] ?? null),
            'other_documents' => array_values(array_filter(array_map(
                static fn (array $document): ?array => self::file($document['fichier'] ?? null),
                self::blockRows($fields, 'autres_documents'),
            ))),
            'comment' => self::text($fields['commentaire_global'] ?? null),
            'status' => $submission['workflow']['status']['name'] ?? null,
            'is_closed' => (bool) ($submission['workflow']['status']['endpoint'] ?? false),
            'motivation_letter' => self::file($fields['motivation_pj'] ?? null),
            'summary' => self::file($submission['workflow']['fields']['recapitulatif'] ?? null),
            'backoffice_url' => $submission['backoffice_url'] ?? null,
        ];
    }

    /**
     * The functions ticked in one checkbox list. The "_structured" variant keeps each label
     * whole; the plain field joins them with commas, which a label may contain too.
     *
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    private static function functionsOf(array $fields, string $varname): array
    {
        $structured = $fields[$varname.'_structured'] ?? null;

        if (is_array($structured) && $structured !== []) {
            return array_values(array_filter(array_map(
                static fn (mixed $option): string => is_array($option) ? mb_trim((string) ($option['text'] ?? '')) : '',
                $structured,
            )));
        }

        return array_values(array_filter(array_map(mb_trim(...), explode(',', (string) $fields[$varname]))));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return ?array{orientation: ?string, option: ?string, school: ?string, obtained_at: ?string, file: ?array{filename: string, url: string}}
     */
    private static function secondaryStudies(array $fields): ?array
    {
        $studies = [
            'orientation' => self::text($fields['orientation_secondaire'] ?? null),
            'option' => self::text($fields['option_secondaire'] ?? null),
            'school' => self::text($fields['etablissement_secondaire'] ?? null),
            'obtained_at' => self::text($fields['date_diplome_secondaire'] ?? null),
            'file' => self::file($fields['fichier_diplome_secondaire'] ?? null),
        ];

        return array_filter($studies) === [] ? null : $studies;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return list<array{level: string, school: ?string, title: ?string, option: ?string, obtained_at: ?string, file: ?array{filename: string, url: string}}>
     */
    private static function higherStudies(array $fields): array
    {
        $studies = [];
        foreach (self::HIGHER_STUDIES as $varname => $level) {
            foreach (self::blockRows($fields, $varname) as $diploma) {
                $studies[] = [
                    'level' => $level,
                    'school' => self::text($diploma['imio_diplome_etablissement'] ?? null),
                    'title' => self::text($diploma['imio_diplome_nom'] ?? null),
                    'option' => self::text($diploma['imio_diplome_option'] ?? null),
                    'obtained_at' => self::text($diploma['imio_diplome_date_obtention'] ?? null),
                    'file' => self::file($diploma['imio_diplome_fichier'] ?? null),
                ];
            }
        }

        return $studies;
    }

    /**
     * The rows of a block of fields: the platform sends them under the "_raw" variant, the plain
     * field only holding the name of the block.
     *
     * @param  array<string, mixed>  $fields
     * @return list<array<string, mixed>>
     */
    private static function blockRows(array $fields, string $varname): array
    {
        $rows = $fields[$varname.'_raw'] ?? null;

        return is_array($rows) ? array_values(array_filter($rows, is_array(...))) : [];
    }

    private static function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = mb_trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * @return ?array{filename: string, url: string}
     */
    private static function file(mixed $file): ?array
    {
        if (! is_array($file) || blank($file['url'] ?? null)) {
            return null;
        }

        return [
            'filename' => (string) ($file['filename'] ?? 'document'),
            'url' => (string) $file['url'],
        ];
    }

    /**
     * @return array<int|string, array<string, mixed>>
     *
     * @throws GuichetCitoyenException
     */
    private function fetch(): array
    {
        $rows = [];

        foreach ($this->client->spontaneousApplications() as $submission) {
            $row = self::toRow($submission);
            $rows[$row['id']] = $row;
        }

        uasort($rows, fn (array $a, array $b): int => ($b['received_at']?->getTimestamp() ?? 0) <=> ($a['received_at']?->getTimestamp() ?? 0));

        return $rows;
    }
}
