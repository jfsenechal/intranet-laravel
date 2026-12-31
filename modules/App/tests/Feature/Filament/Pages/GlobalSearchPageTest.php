<?php

declare(strict_types=1);

use AcMarche\App\Filament\Pages\GlobalSearchPage;
use AcMarche\App\Search\GlobalSearch;
use AcMarche\App\Search\GlobalSearchProvider;
use AcMarche\Document\Filament\Resources\Documents\DocumentResource;
use AcMarche\Document\Models\Document;
use AcMarche\Hrm\Enums\StatusEnum;
use AcMarche\Hrm\Models\Contract;
use AcMarche\Hrm\Models\Employee;
use AcMarche\News\Enums\DepartmentEnum;
use AcMarche\News\Filament\Resources\News\NewsResource;
use AcMarche\News\Models\News;
use AcMarche\WhoIsWho\Filament\Resources\Employees\EmployeeResource;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('app-panel'));

    config(['scout.driver' => 'collection']);

    $this->actingAs(User::factory()->create(['is_administrator' => false]));
});

function globalSearchAgent(array $attributes = []): Employee
{
    $employee = Employee::factory()->create([
        'status' => StatusEnum::AGENT->value,
        'is_archived' => false,
        ...$attributes,
    ]);

    Contract::factory()->create([
        'employee_id' => $employee->id,
        'is_closed' => false,
        'is_suspended' => false,
        'end_date' => null,
    ]);

    return $employee;
}

it('finds news, documents and agents matching the term', function (): void {
    $news = News::factory()->create(['name' => 'Fermeture piscine communale']);
    $document = Document::factory()->create(['name' => 'Règlement piscine']);
    $agent = globalSearchAgent(['last_name' => 'Piscineau', 'first_name' => 'Marc']);
    News::factory()->create(['name' => 'Marché de Noël']);

    Livewire::test(GlobalSearchPage::class)
        ->set('term', 'piscine')
        ->assertOk()
        ->assertSee('Fermeture piscine communale')
        ->assertSeeHtml(NewsResource::getUrl('view', ['record' => $news], panel: 'news-panel'))
        ->assertSee('Règlement piscine')
        ->assertSeeHtml(DocumentResource::getUrl('view', ['record' => $document], panel: 'document-panel'))
        ->assertSee('Piscineau Marc')
        ->assertSeeHtml(EmployeeResource::getUrl('view', ['record' => $agent], panel: 'who-is-who-panel'))
        ->assertDontSee('Marché de Noël');
});

it('does not search before two characters are typed', function (): void {
    News::factory()->create(['name' => 'Piscine']);

    Livewire::test(GlobalSearchPage::class)
        ->set('term', 'p')
        ->assertSee('Tapez au moins deux caractères')
        ->assertDontSee('Piscine');
});

it('hides news of a department the user does not belong to', function (): void {
    $reader = auth()->user();
    $this->actingAs(User::factory()->create());
    News::factory()->create(['name' => 'Piscine pour la ville', 'department' => DepartmentEnum::COMMON->value]);
    News::factory()->create(['name' => 'Piscine réservée au CPAS', 'department' => DepartmentEnum::CPAS->value]);
    $this->actingAs($reader);

    Livewire::test(GlobalSearchPage::class)
        ->set('term', 'piscine')
        ->assertSee('Piscine pour la ville')
        ->assertDontSee('Piscine réservée au CPAS');
});

it('only lists active agents of the directory', function (): void {
    globalSearchAgent(['last_name' => 'Dupont', 'first_name' => 'Actif']);
    globalSearchAgent(['last_name' => 'Dupont', 'first_name' => 'Archivé', 'is_archived' => true]);
    Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'SansContrat', 'status' => StatusEnum::AGENT->value, 'is_archived' => false]);

    Livewire::test(GlobalSearchPage::class)
        ->set('term', 'dupont')
        ->assertSee('Dupont Actif')
        ->assertDontSee('Archivé')
        ->assertDontSee('SansContrat');
});

it('keeps showing the other modules when one of them fails', function (): void {
    News::factory()->create(['name' => 'Piscine rouverte']);

    $failingProvider = new class implements GlobalSearchProvider
    {
        public function label(): string
        {
            return 'Module en panne';
        }

        public function icon(): string
        {
            return 'heroicon-o-x-circle';
        }

        public function search(string $term, ?User $user, int $limit): Illuminate\Support\Collection
        {
            throw new RuntimeException('Index unreachable');
        }
    };
    app()->instance('failing-search-provider', $failingProvider);
    app()->tag(['failing-search-provider'], GlobalSearch::PROVIDERS_TAG);

    Livewire::test(GlobalSearchPage::class)
        ->set('term', 'piscine')
        ->assertSee('Piscine rouverte')
        ->assertSee('Module en panne')
        ->assertSee('momentanément indisponible');
});

it('shows a search box in the topbar of other panels', function (): void {
    $this->get(NewsResource::getUrl('index', panel: 'news-panel'))
        ->assertOk()
        ->assertSee('name="q"', escape: false)
        ->assertSee('action="'.GlobalSearchPage::getUrl(panel: 'app-panel').'"', escape: false);
});

it('runs the search typed in the topbar box', function (): void {
    News::factory()->create(['name' => 'Piscine rouverte']);

    Livewire::withQueryParams(['q' => 'piscine'])
        ->test(GlobalSearchPage::class)
        ->assertSet('term', 'piscine')
        ->assertSee('Piscine rouverte');
});

it('shows a search box on the homepage before the applications launcher', function (): void {
    $this->get(route('homepage'))
        ->assertOk()
        ->assertSeeInOrder([
            'action="'.GlobalSearchPage::getUrl(panel: 'app-panel').'"',
            'name="q"',
            'title="Applications"',
        ], escape: false);
});

it('tells which modules the search covers', function (): void {
    Livewire::test(GlobalSearchPage::class)
        ->assertSee('Recherche limitée à certains modules')
        ->assertSee('uniquement sur : Actualités, Documents et Qui est qui.');
});
