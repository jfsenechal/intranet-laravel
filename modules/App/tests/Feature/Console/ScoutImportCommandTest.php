<?php

declare(strict_types=1);

use AcMarche\App\Console\Commands\ScoutImportCommand;
use AcMarche\Document\Models\Document;
use AcMarche\Hrm\Models\Employee;
use AcMarche\News\Models\News;
use AcMarche\Pst\Models\Odd;
use AcMarche\Security\Models\Module;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('finds every searchable model of the application and its modules', function (): void {
    $models = app(ScoutImportCommand::class)->searchableModels();

    expect($models)
        ->toContain(News::class, Document::class, Employee::class, Odd::class, User::class)
        ->not->toContain(Module::class);
});

it('imports every searchable model', function (): void {
    $this->artisan('app:scout-import')
        ->expectsOutputToContain(News::class)
        ->expectsOutputToContain(Employee::class)
        ->assertSuccessful();
});

it('runs every day', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'app:scout-import'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 5 * * *');
});
