<?php

declare(strict_types=1);

use AcMarche\Ad\Enums\RolesEnum;
use AcMarche\Ad\Filament\Pages\SubscriptionPage;
use AcMarche\Ad\Models\Subscriber;
use AcMarche\Security\Models\Role;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ad-panel'));
});

it('prefills the subscribe email with the connected user email', function (): void {
    auth()->user()->update(['email' => 'jean.dupont@marche.be']);

    livewire(SubscriptionPage::class)
        ->assertSchemaStateSet(['email' => 'jean.dupont@marche.be'], 'subscribeForm')
        ->assertSchemaStateSet(['email' => null], 'unsubscribeForm');
});

it('shows the subscribers list to a user with ROLE_AD_ADMIN', function (): void {
    $role = Role::create(['name' => RolesEnum::ROLE_AD_ADMIN->value]);
    auth()->user()->roles()->attach($role);
    $subscriber = Subscriber::factory()->create(['email' => 'abonne@example.com']);

    livewire(SubscriptionPage::class)
        ->assertSee('Abonnés actuels')
        ->assertSee($subscriber->email);
});

it('hides the subscribers list from a regular user', function (): void {
    $subscriber = Subscriber::factory()->create(['email' => 'abonne@example.com']);

    livewire(SubscriptionPage::class)
        ->assertDontSee('Abonnés actuels')
        ->assertDontSee($subscriber->email);
});
