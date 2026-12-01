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
     *     status: ?string,
     *     is_closed: bool,
     *     motivation_letter: ?array{filename: string, url: string},
     *     summary: ?array{filename: string, url: string},
     *     backoffice_url: ?string,
     * }>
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
            'has_trainings' => $fields['had_formations'] ?? null,
            'experience' => $fields['xp_professionnelle'] ?? null,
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
