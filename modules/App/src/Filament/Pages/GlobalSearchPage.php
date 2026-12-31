<?php

declare(strict_types=1);

namespace AcMarche\App\Filament\Pages;

use AcMarche\App\Search\GlobalSearch;
use AcMarche\App\Search\GlobalSearchGroup;
use AcMarche\App\Search\GlobalSearchProvider;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Override;

/**
 * Searches every module registered with {@see GlobalSearch} at once.
 */
final class GlobalSearchPage extends Page
{
    #[Url(as: 'q')]
    public string $term = '';

    #[Override]
    protected static string|null|BackedEnum $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    #[Override]
    protected static ?string $navigationLabel = 'Recherche';

    #[Override]
    protected static ?int $navigationSort = -9;

    #[Override]
    protected static ?string $slug = 'recherche';

    #[Override]
    protected string $view = 'app::filament.pages.global-search';

    public function getTitle(): string
    {
        return 'Rechercher dans l\'intranet';
    }

    /**
     * @return array{groups: Collection<int, GlobalSearchGroup>, isTermTooShort: bool, searchedModules: string}
     */
    #[Override]
    protected function getViewData(): array
    {
        $globalSearch = app(GlobalSearch::class);

        return [
            'groups' => $globalSearch->search($this->term, Auth::user()),
            'searchedModules' => $globalSearch->providers()
                ->map(fn (GlobalSearchProvider $provider): string => $provider->label())
                ->sort()
                ->join(', ', ' et '),
            'isTermTooShort' => mb_strlen(mb_trim($this->term)) < GlobalSearch::MINIMUM_TERM_LENGTH,
        ];
    }
}
