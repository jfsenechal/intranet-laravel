<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Services;

use AcMarche\Hrm\Exceptions\GuichetCitoyenException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Read access to the Guichet citoyen forms platform (Publik w.c.s.), authenticated with
 * HTTP Basic: the "identifiant d'accès" as username and the "clé d'accès" as password.
 *
 * @see https://doc-publik.entrouvert.com/dev/wcs/api-webservices/
 */
final readonly class GuichetCitoyenClient
{
    /**
     * Page size used when walking a whole submission list.
     */
    public const PAGE_SIZE = 100;

    /**
     * Redirects followed when downloading a file, all on the platform itself.
     */
    private const MAX_FILE_REDIRECTS = 3;

    public function __construct(
        private string $baseUri,
        private ?string $username,
        private ?string $password,
        private int $timeout,
        private string $spontaneousApplicationForm,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            baseUri: mb_rtrim((string) config('hrm.guichet_citoyen.uri'), '/'),
            username: config('hrm.guichet_citoyen.username'),
            password: config('hrm.guichet_citoyen.password'),
            timeout: (int) config('hrm.guichet_citoyen.timeout', 30),
            spontaneousApplicationForm: (string) config('hrm.guichet_citoyen.spontaneous_application_form'),
        );
    }

    public function isConfigured(): bool
    {
        return filled($this->baseUri) && filled($this->username) && filled($this->password);
    }

    /**
     * The forms published on the platform.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws GuichetCitoyenException
     */
    public function formDefinitions(): array
    {
        return $this->data('/api/formdefs/');
    }

    /**
     * One page of the submissions of a form, with the content of their fields.
     *
     * @param  array<string, string>  $filters  Extra query parameters, e.g. ['filter' => 'pending']
     *                                          or ['filter-start' => 'on', 'filter-start-value' => '2026-01-01'].
     * @return array<int, array<string, mixed>>
     *
     * @throws GuichetCitoyenException
     */
    public function submissions(string $formSlug, array $filters = [], int $limit = self::PAGE_SIZE, int $offset = 0): array
    {
        return $this->data("/api/forms/{$formSlug}/list", [
            'response_type' => 'dict',
            'include-fields' => 'on',
            'include-workflow' => 'on',
            ...$filters,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    /**
     * Every submission of a form, fetched page by page.
     *
     * @param  array<string, string>  $filters
     * @return array<int, array<string, mixed>>
     *
     * @throws GuichetCitoyenException
     */
    public function allSubmissions(string $formSlug, array $filters = []): array
    {
        $submissions = [];
        $offset = 0;

        do {
            $page = $this->submissions($formSlug, $filters, self::PAGE_SIZE, $offset);
            array_push($submissions, ...$page);
            $offset += self::PAGE_SIZE;
        } while (count($page) === self::PAGE_SIZE);

        return $submissions;
    }

    /**
     * One submission with its full content: fields, files (base64), workflow status and history.
     *
     * @return array<string, mixed>
     *
     * @throws GuichetCitoyenException
     */
    public function submission(string $formSlug, int|string $id): array
    {
        return $this->get("/api/forms/{$formSlug}/{$id}/");
    }

    /**
     * Every spontaneous application ("Candidature spontanée Ville et CPAS").
     *
     * @param  array<string, string>  $filters
     * @return array<int, array<string, mixed>>
     *
     * @throws GuichetCitoyenException
     */
    public function spontaneousApplications(array $filters = []): array
    {
        return $this->allSubmissions($this->spontaneousApplicationForm, $filters);
    }

    /**
     * The content of a file attached to a submission, e.g. a motivation letter.
     *
     * The download URLs given by the API redirect to the login page unless the request carries
     * the API credentials, so files cannot be linked to directly. Only URLs on the platform
     * itself are fetched, so the credentials are never sent anywhere else.
     *
     * The URL is sent as is: its query string carries the hash that identifies the file. The
     * files of a block of fields ("?f=…") answer with a redirect to "/files/…", which is followed
     * as long as it stays on the platform.
     *
     * @throws GuichetCitoyenException
     */
    public function downloadFile(string $url): string
    {
        for ($redirects = 0; $redirects <= self::MAX_FILE_REDIRECTS; $redirects++) {
            if (! str_starts_with($url, $this->baseUri.'/')) {
                throw new GuichetCitoyenException("Le fichier {$url} n'est pas hébergé sur le Guichet citoyen.");
            }

            if (str_starts_with($url, $this->baseUri.'/login')) {
                throw new GuichetCitoyenException("Le Guichet citoyen a renvoyé le téléchargement du fichier vers sa page de connexion: l'accès API n'y a pas droit.");
            }

            $response = $this->request($url);

            if (! $response->redirect()) {
                break;
            }

            $url = (string) $response->header('Location');
        }

        if (! $response->successful()) {
            throw new GuichetCitoyenException("Le Guichet citoyen a refusé le téléchargement du fichier (HTTP {$response->status()}).");
        }

        return $response->body();
    }

    /**
     * The "data" key of a {"err": 0, "data": [...]} response.
     *
     * @param  array<string, string|int>  $query
     * @return array<int, array<string, mixed>>
     *
     * @throws GuichetCitoyenException
     */
    private function data(string $path, array $query = []): array
    {
        $payload = $this->get($path, $query);

        $data = $payload['data'] ?? null;
        if (! is_array($data)) {
            throw new GuichetCitoyenException("La réponse du Guichet citoyen pour {$path} ne contient pas de liste de données.");
        }

        return array_values($data);
    }

    /**
     * @param  array<string, string|int>  $query
     * @return array<string, mixed>
     *
     * @throws GuichetCitoyenException
     */
    private function get(string $path, array $query = []): array
    {
        $response = $this->request($this->baseUri.$path, $query);
        $payload = $response->json();

        if ($response->failed() || ! is_array($payload) || ($payload['err'] ?? 0) !== 0) {
            throw new GuichetCitoyenException($this->errorMessage($response, $path));
        }

        return $payload;
    }

    /**
     * @param  array<string, string|int>  $query
     *
     * @throws GuichetCitoyenException
     */
    private function request(string $url, array $query = []): Response
    {
        if (! $this->isConfigured()) {
            throw new GuichetCitoyenException(
                "L'accès au Guichet citoyen n'est pas configuré (HRM_GUICHET_CITOYEN_USERNAME et HRM_GUICHET_CITOYEN_PASSWORD)."
            );
        }

        try {
            return Http::withBasicAuth((string) $this->username, (string) $this->password)
                ->acceptJson()
                ->timeout($this->timeout)
                ->withoutRedirecting()
                /*
                 * An empty query array would replace the query string of the URL, dropping
                 * the hash of a file download URL, so it is only passed when there is one.
                 */
                ->get($url, $query === [] ? null : $query);
        } catch (ConnectionException $connectionException) {
            throw new GuichetCitoyenException(
                "Impossible de joindre le Guichet citoyen: {$connectionException->getMessage()}",
                previous: $connectionException,
            );
        }
    }

    private function errorMessage(Response $response, string $path): string
    {
        $description = $response->json('err_desc') ?? $response->json('err_class');

        $message = "Le Guichet citoyen a refusé {$path} (HTTP {$response->status()})";

        if ($response->forbidden()) {
            $message .= ". L'accès API n'a pas le rôle requis sur ce formulaire";
        }

        return is_string($description) && $description !== ''
            ? "{$message}: {$description}"
            : $message.'.';
    }
}
