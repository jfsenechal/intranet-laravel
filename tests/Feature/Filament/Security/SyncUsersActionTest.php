<?php

declare(strict_types=1);

use AcMarche\Security\Filament\Resources\Users\Pages\ListUsers;
use Filament\Facades\Filament;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('security-panel'));
    auth()->user()->update(['is_administrator' => true]);
});

it('queues the LDAP user sync command from the users list', function (): void {
    Queue::fake();

    livewire(ListUsers::class)
        ->callAction('syncUsers')
        ->assertNotified('Synchronisation lancée');

    Queue::assertPushed(QueuedCommand::class);
});

it('reports a failing sync instead of crashing the page', function (): void {
    Artisan::shouldReceive('queue')->once()->andThrow(new RuntimeException('LDAP injoignable'));

    livewire(ListUsers::class)
        ->callAction('syncUsers')
        ->assertNotified('LDAP injoignable');
});
