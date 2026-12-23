<?php

declare(strict_types=1);

use AcMarche\News\Enums\DepartmentEnum;
use AcMarche\News\Enums\RolesEnum;
use AcMarche\News\Events\NewsProcessed;
use AcMarche\News\Filament\Resources\News\Pages\ViewNews;
use AcMarche\News\Listeners\NewsNotification;
use AcMarche\News\Mail\NewsEmail;
use AcMarche\News\Models\News;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
});

function notifyNews(News $news): void
{
    (new NewsNotification())->handle(new NewsProcessed($news));
}

it('registers the news notification listener for the news processed event', function (): void {
    expect(Event::getListeners(NewsProcessed::class))->not->toBeEmpty();
});

it('builds the mail attachments when the news has no medias', function (): void {
    $news = News::factory()->create(['medias' => null]);

    expect((new NewsEmail($news))->attachments())->toBeArray()->toBeEmpty();
});

it('sends a common news notification to every user with an email', function (): void {
    $recipients = User::factory()->count(3)->create();

    $news = News::factory()->create(['department' => DepartmentEnum::COMMON->value]);

    notifyNews($news);

    $expectedCount = User::query()->whereNotNull('email')->count();
    Mail::assertQueued(NewsEmail::class, $expectedCount);

    foreach ($recipients as $recipient) {
        Mail::assertQueued(
            NewsEmail::class,
            fn (NewsEmail $mail): bool => $mail->hasTo($recipient->email) && $mail->news->is($news),
        );
    }
});

it('sends a department news notification only to users of that department', function (): void {
    $cpasUser = User::factory()->withRoles(RolesEnum::ROLE_NEWS_CPAS->value)->create();
    $villeUser = User::factory()->withRoles(RolesEnum::ROLE_NEWS_VILLE->value)->create();

    $news = News::factory()->create(['department' => DepartmentEnum::CPAS->value]);

    notifyNews($news);

    Mail::assertQueued(
        NewsEmail::class,
        fn (NewsEmail $mail): bool => $mail->hasTo($cpasUser->email),
    );

    Mail::assertNotQueued(
        NewsEmail::class,
        fn (NewsEmail $mail): bool => $mail->hasTo($villeUser->email),
    );
});

it('sends a department news notification to the users of its email domain and role holders', function (): void {
    $cpasStaff = User::factory()->create(['email' => 'staff@cpas.marche.be']);
    $villeRoleHolder = User::factory()->withRoles(RolesEnum::ROLE_NEWS_CPAS->value)->create(['email' => 'holder@ac.marche.be']);
    $villeStaff = User::factory()->create(['email' => 'staff@ac.marche.be']);

    notifyNews(News::factory()->create(['department' => DepartmentEnum::CPAS->value]));

    Mail::assertQueued(NewsEmail::class, fn (NewsEmail $mail): bool => $mail->hasTo($cpasStaff->email));
    Mail::assertQueued(NewsEmail::class, fn (NewsEmail $mail): bool => $mail->hasTo($villeRoleHolder->email));
    Mail::assertNotQueued(NewsEmail::class, fn (NewsEmail $mail): bool => $mail->hasTo($villeStaff->email));
});

it('sends a ville news notification to the users of both ville email domains', function (): void {
    $acStaff = User::factory()->create(['email' => 'staff@ac.marche.be']);
    $marcheStaff = User::factory()->create(['email' => 'staff@marche.be']);
    $cpasStaff = User::factory()->create(['email' => 'staff@cpas.marche.be']);

    notifyNews(News::factory()->create(['department' => DepartmentEnum::VILLE->value]));

    Mail::assertQueued(NewsEmail::class, fn (NewsEmail $mail): bool => $mail->hasTo($acStaff->email));
    Mail::assertQueued(NewsEmail::class, fn (NewsEmail $mail): bool => $mail->hasTo($marcheStaff->email));
    Mail::assertNotQueued(NewsEmail::class, fn (NewsEmail $mail): bool => $mail->hasTo($cpasStaff->email));
});

it('attaches the medias for a user who opted in to attachments', function (): void {
    User::factory()->create([
        'news_attachment' => true,
    ]);

    $news = News::factory()->create(['medias' => ['news/report.pdf']]);

    notifyNews($news);

    Mail::assertQueued(
        NewsEmail::class,
        fn (NewsEmail $mail): bool => $mail->attachMedias === true
            && $mail->attachments() !== [],
    );
});

it('does not attach the medias for a user who opted out of attachments', function (): void {
    User::factory()->create([
        'news_attachment' => false,
    ]);

    $news = News::factory()->create(['medias' => ['news/report.pdf']]);

    notifyNews($news);

    Mail::assertQueued(
        NewsEmail::class,
        fn (NewsEmail $mail): bool => $mail->attachMedias === false
            && $mail->attachments() === [],
    );
});

it('shows the intranet notice when the medias are not attached', function (): void {
    $news = News::factory()->create(['medias' => ['news/report.pdf']]);

    $rendered = (new NewsEmail($news, attachMedias: false))->render();

    expect($rendered)
        ->toContain('pièce(s) jointe(s)')
        ->toContain(ViewNews::getUrl(['record' => $news], panel: 'news-panel'));
});

it('sends from the application default address', function (): void {
    $news = News::factory()->create();

    $envelope = (new NewsEmail($news))->envelope();

    expect($envelope->from?->address)->toBe(config('mail.from.address'));
});

it('shows the creation date in the footer in the local timezone', function (): void {
    $news = News::factory()->create(['created_at' => '2026-08-04 06:24:00']);

    $rendered = (new NewsEmail($news))->render();

    expect($rendered)
        ->toContain('04/08/2026 à 08:24')
        ->not->toContain('04/08/2026 à 06:24');
});
