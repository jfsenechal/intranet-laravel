@php use AcMarche\App\Filament\Pages\GlobalSearchPage; @endphp
<form
    method="GET"
    action="{{ GlobalSearchPage::getUrl(panel: 'app-panel') }}"
    role="search"
    class="fi-intranet-search w-40 sm:w-64"
>
    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
        <x-filament::input
            type="search"
            name="q"
            value="{{ request()->query('q') }}"
            placeholder="Rechercher dans l'intranet"
            aria-label="Rechercher dans l'intranet"
            autocomplete="off"
            minlength="2"
            required
        />
    </x-filament::input.wrapper>
</form>
