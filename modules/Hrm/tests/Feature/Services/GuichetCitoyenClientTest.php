<?php

declare(strict_types=1);

use AcMarche\Hrm\Exceptions\GuichetCitoyenException;
use AcMarche\Hrm\Services\GuichetCitoyenClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config()->set('hrm.guichet_citoyen', [
        'uri' => 'https://guichet.test',
        'username' => 'api-user',
        'password' => 'api-key',
        'timeout' => 5,
        'spontaneous_application_form' => 'candidature-spontanee',
    ]);
});

/**
 * @return array<string, mixed>
 */
function guichetSubmission(int $id): array
{
    return [
        'id' => $id,
        'receipt_time' => '2026-11-20T10:00:00',
        'url' => "https://guichet.test/backoffice/candidature-spontanee/{$id}/",
        'fields' => ['nom' => "Candidat {$id}"],
    ];
}

it('sends the access credentials as HTTP Basic auth', function (): void {
    Http::fake(['guichet.test/api/formdefs/*' => Http::response(['err' => 0, 'data' => [['slug' => 'candidature-spontanee']]])]);

    $forms = GuichetCitoyenClient::fromConfig()->formDefinitions();

    expect($forms)->toBe([['slug' => 'candidature-spontanee']]);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode('api-user:api-key')));
});

it('walks every page of the spontaneous applications', function (): void {
    $firstPage = array_map(guichetSubmission(...), range(1, GuichetCitoyenClient::PAGE_SIZE));

    Http::fake(fn (Request $request) => Http::response([
        'err' => 0,
        'data' => (int) $request['offset'] === 0 ? $firstPage : [guichetSubmission(101)],
    ]));

    $applications = GuichetCitoyenClient::fromConfig()->spontaneousApplications(['filter' => 'pending']);

    expect($applications)->toHaveCount(GuichetCitoyenClient::PAGE_SIZE + 1);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://guichet.test/api/forms/candidature-spontanee/list?')
        && $request['include-fields'] === 'on'
        && $request['filter'] === 'pending');
});

it('explains a missing role when the platform answers 403', function (): void {
    Http::fake(['*' => Http::response(
        ['err' => 1, 'err_class' => 'Access denied', 'err_code' => 'access-denied', 'err_desc' => 'Rôles insuffisants.'],
        403,
    )]);

    expect(fn (): array => GuichetCitoyenClient::fromConfig()->spontaneousApplications())
        ->toThrow(GuichetCitoyenException::class, "n'a pas le rôle requis sur ce formulaire: Rôles insuffisants.");
});

it('refuses to call the platform without credentials', function (): void {
    config()->set('hrm.guichet_citoyen.password', null);
    Http::fake();

    expect(fn (): array => GuichetCitoyenClient::fromConfig()->formDefinitions())
        ->toThrow(GuichetCitoyenException::class, "n'est pas configuré");
    Http::assertNothingSent();
});

it('keeps the hash of a file download URL', function (): void {
    Http::fake(fn (Request $request) => str_contains($request->url(), 'hash=abc')
        ? Http::response('%PDF-1.4', 200, ['Content-Type' => 'application/pdf'])
        : Http::response('Not found', 404));

    $content = GuichetCitoyenClient::fromConfig()->downloadFile('https://guichet.test/candidature-spontanee/758/download?hash=abc');

    expect($content)->toBe('%PDF-1.4');
});

it('follows the redirect of a file of a block of fields on the platform', function (): void {
    Http::fake([
        'guichet.test/candidature-spontanee/755/download*' => Http::response('Your browser should have redirected you', 302, [
            'Location' => 'https://guichet.test/candidature-spontanee/755/files/259$0$abc/Diplome.pdf',
        ]),
        'guichet.test/candidature-spontanee/755/files/*' => Http::response('%PDF-1.7', 200, ['Content-Type' => 'application/pdf']),
    ]);

    $content = GuichetCitoyenClient::fromConfig()->downloadFile('https://guichet.test/candidature-spontanee/755/download?f=259$0$abc');

    expect($content)->toBe('%PDF-1.7');
});

it('refuses a file redirect leaving the platform or reaching the login page', function (string $location): void {
    Http::fake(['guichet.test/*' => Http::response('', 302, ['Location' => $location])]);

    expect(fn (): string => GuichetCitoyenClient::fromConfig()->downloadFile('https://guichet.test/candidature-spontanee/755/download?f=1'))
        ->toThrow(GuichetCitoyenException::class);

    Http::assertSentCount(1);
})->with([
    'another host' => 'https://elsewhere.test/file.pdf',
    'the login page' => 'https://guichet.test/login/?next=/candidature-spontanee/755/',
]);
