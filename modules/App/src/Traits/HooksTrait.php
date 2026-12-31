<?php

declare(strict_types=1);

namespace AcMarche\App\Traits;

use closure;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

trait HooksTrait
{
    public function buttonListModules(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::SIDEBAR_NAV_START,
            fn (): View => view('app::filament.list-modules-button'),
        );
    }

    /**
     * A search field in the topbar of every panel, leading to the intranet-wide search page.
     */
    public function globalSearchBox(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
            fn (): string => Auth::check() ? view('app::filament.global-search-box')->render() : '',
        );
    }

    public function currentModuleName22(string $name): closure
    {
        return fn (): string => view('app::filament.topbar-module-name', ['moduleName' => $name])->render();
    }
}
