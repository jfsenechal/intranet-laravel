<x-filament-panels::page>
    <x-filament::section>
        @if ($charter)
            <div class="fi-prose">
                {!! str($charter->body)->sanitizeHtml() !!}
            </div>
        @else
            <p class="text-sm text-gray-500">La charte n'a pas encore été rédigée.</p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
