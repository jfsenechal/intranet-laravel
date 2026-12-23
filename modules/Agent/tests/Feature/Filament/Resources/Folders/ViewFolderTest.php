<?php

declare(strict_types=1);

use AcMarche\Agent\Filament\Resources\Folders\Pages\ViewFolder;
use AcMarche\Agent\Models\Folder;
use AcMarche\Agent\Models\Profile;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('agent-panel'));
    $this->actingAs(User::factory()->create(['is_administrator' => true]));
});

it('lists the profiles that have access to the folder', function (): void {
    $folder = Folder::query()->create(['name' => 'travaux_cimetieres', 'description' => 'M:\travaux\cimetieres']);
    $member = Profile::factory()->create(['last_name' => 'Martin', 'first_name' => 'Alice', 'username' => 'amartin']);
    $outsider = Profile::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Bruno', 'username' => 'bdupont']);
    $folder->profiles()->attach($member);

    Livewire::test(ViewFolder::class, ['record' => $folder->getKey()])
        ->assertOk()
        ->assertSee('M:\travaux\cimetieres')
        ->assertSee('Martin Alice')
        ->assertSee('amartin')
        ->assertDontSee('bdupont');
});

it('shows a placeholder when no profile has access', function (): void {
    $folder = Folder::query()->create(['name' => 'AC']);

    Livewire::test(ViewFolder::class, ['record' => $folder->getKey()])
        ->assertSee('Aucun profil n\'a accès à ce dossier.');
});

it('is forbidden to non-administrators', function (): void {
    $folder = Folder::query()->create(['name' => 'AC']);
    $this->actingAs(User::factory()->create(['is_administrator' => false]));

    Livewire::test(ViewFolder::class, ['record' => $folder->getKey()])
        ->assertForbidden();
});
