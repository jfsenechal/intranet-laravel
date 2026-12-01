<?php

declare(strict_types=1);

use AcMarche\Ad\Enums\RolesEnum;
use AcMarche\Ad\Filament\Pages\CharterPage;
use AcMarche\Ad\Models\Charter;
use AcMarche\Security\Models\Role;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ad-panel'));
});

it('shows the charter to every user', function (): void {
    Charter::factory()->create(['title' => 'Charte interne', 'body' => '<p>Soyez courtois.</p>']);

    livewire(CharterPage::class)
        ->assertOk()
        ->assertSee('Charte interne')
        ->assertSee('Soyez courtois.')
        ->assertActionHidden('editCharter');
});

it('lets an ad admin write the first charter', function (): void {
    auth()->user()->roles()->attach(Role::create(['name' => RolesEnum::ROLE_AD_ADMIN->value]));

    livewire(CharterPage::class)
        ->callAction('editCharter', ['title' => 'Charte', 'body' => '<p>Pas de spam.</p>'])
        ->assertHasNoActionErrors()
        ->assertNotified('Charte enregistrée');

    expect(Charter::current())
        ->title->toBe('Charte')
        ->body->toContain('Pas de spam.');
});

it('updates the existing charter instead of adding one', function (): void {
    auth()->user()->update(['is_administrator' => true]);
    $charter = Charter::factory()->create();

    livewire(CharterPage::class)
        ->callAction('editCharter', ['title' => 'Charte révisée', 'body' => '<p>Nouveau texte.</p>'])
        ->assertHasNoActionErrors();

    expect(Charter::query()->count())->toBe(1)
        ->and($charter->refresh()->title)->toBe('Charte révisée');
});
