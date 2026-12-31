<x-filament-panels::page>
    <x-filament::callout
        icon="heroicon-o-information-circle"
        color="info"
        heading="Recherche limitée à certains modules"
        description="Pour l'instant, la recherche porte uniquement sur : {{ $searchedModules }}. Les autres modules seront ajoutés progressivement."
    />

    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
        <x-filament::input
            type="search"
            wire:model.live.debounce.400ms="term"
            placeholder="Actualités, documents, collègues…"
            autofocus
            autocomplete="off"
            aria-label="Rechercher"
        />
    </x-filament::input.wrapper>

    @if ($isTermTooShort)
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Tapez au moins deux caractères pour lancer la recherche.
        </p>
    @elseif ($groups->isEmpty())
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Aucun résultat pour « {{ $term }} ».
        </p>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            @foreach ($groups as $group)
                <x-filament::section :icon="$group->icon">
                    <x-slot name="heading">{{ $group->label }}</x-slot>

                    @if ($group->failed)
                        <p class="text-sm text-danger-600 dark:text-danger-400">
                            La recherche est momentanément indisponible pour ce module.
                        </p>
                    @endif

                    @foreach ($group->hits as $hit)
                        <a
                            href="{{ $hit->url }}"
                            class="group flex items-center gap-3 border-b border-gray-100 py-2 last:border-0 dark:border-gray-700"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium text-gray-900 group-hover:text-primary-600 dark:text-gray-100 dark:group-hover:text-primary-400">
                                    {{ $hit->title }}
                                </p>
                                @if ($hit->description)
                                    <p class="line-clamp-2 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $hit->description }}
                                    </p>
                                @endif
                            </div>
                            <x-filament::icon
                                icon="heroicon-m-chevron-right"
                                class="h-4 w-4 shrink-0 text-gray-400"
                            />
                        </a>
                    @endforeach
                </x-filament::section>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
