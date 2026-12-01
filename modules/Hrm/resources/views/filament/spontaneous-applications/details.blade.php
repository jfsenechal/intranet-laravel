@php
    /** @var array<string, mixed> $application */
    $rows = [
        'Déposée le' => $application['received_at']?->timezone(config('app.display_timezone', config('app.timezone')))->format('d/m/Y H:i'),
        'Email' => $application['email'],
        'Téléphone' => $application['phone'],
        'Adresse' => $application['address'],
        'Institution' => $application['institution'],
        'Domaines' => implode(', ', $application['fields_of_work']),
        'Fonctions souhaitées' => implode(', ', $application['functions']),
        'Diplôme' => $application['diplomas'],
        'Formations suivies' => $application['has_trainings'],
        'Expérience professionnelle' => $application['experience'],
        'Statut' => $application['status'],
    ];
@endphp

<dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
    @foreach ($rows as $label => $value)
        <dt class="font-medium text-gray-500 dark:text-gray-400">{{ $label }}</dt>
        <dd class="text-gray-950 sm:col-span-2 dark:text-white">{{ filled($value) ? $value : '—' }}</dd>
    @endforeach
</dl>
