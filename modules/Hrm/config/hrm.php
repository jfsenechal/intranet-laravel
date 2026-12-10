<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | HRM Module Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration options for the Human Resource Management module.
    |
    */
    'name' => 'HRM',
    'description' => 'Human Resource Management Module',
    /*
    |--------------------------------------------------------------------------
    | Upload Directories
    |--------------------------------------------------------------------------
    */
    'uploads' => [
        'documents' => 'hrm/documents',
        'photos' => 'hrm/photos',
        'contracts' => 'hrm/contracts',
        'diplomas' => 'hrm/diplomas',
        'evaluations' => 'hrm/evaluations',
        'formations' => 'hrm/formations',
        'valorizations' => 'hrm/valorizations',
        'candidates' => 'hrm/candidates',
        'students' => 'hrm/students',
        'processes' => 'hrm/processes',
        'messages' => 'hrm/messages',
    ],
    /*
    |--------------------------------------------------------------------------
    | HR Team Email Addresses
    |--------------------------------------------------------------------------
    |
    | Recipients notified after a telework request has been validated by the
    | manager. Comma separated list read from the HRM_TEAM_EMAILS env variable.
    |
    */
    'team_emails' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('HRM_TEAM_EMAILS', 'grh@domain.be,grh.cpas@domain.be'))
    ))),
    /*
    |--------------------------------------------------------------------------
    | Daily Reminder Recipients
    |--------------------------------------------------------------------------
    |
    | Recipients of the `hrm:reminders {department}` command output, keyed by
    | the employer slug ("ville" or "cpas"). Comma separated env values.
    |
    */
    'reminders' => [
        'recipients' => [
            'ville' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('HRM_REMINDERS_VILLE_TO', ''))
            ))),
            'cpas' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('HRM_REMINDERS_CPAS_TO', ''))
            ))),
        ],
    ],
    /*
    |--------------------------------------------------------------------------
    | Guichet citoyen (Publik w.c.s.)
    |--------------------------------------------------------------------------
    |
    | The forms platform where citizens submit their applications. Read through
    | its API with HTTP Basic auth: the "identifiant d'accès" as username and the
    | "clé d'accès" as password. Reading submissions needs the API access to hold
    | the form's receiver role ("Agent traitant - Recrutement" for the
    | spontaneous application form), otherwise the API answers 403.
    |
    */
    'guichet_citoyen' => [
        'uri' => env('HRM_GUICHET_CITOYEN_URI', null),
        'username' => env('HRM_GUICHET_CITOYEN_USERNAME'),
        'password' => env('HRM_GUICHET_CITOYEN_PASSWORD'),
        'timeout' => (int) env('HRM_GUICHET_CITOYEN_TIMEOUT', 30),
        /*
         * A Filament table re-runs its records() function on every Livewire interaction
         * (sort, search, filter, page), so the submissions are cached for this many seconds
         * instead of fetching every page of the list again. Set to 0 to always hit the API.
         */
        'cache_ttl' => (int) env('HRM_GUICHET_CITOYEN_CACHE_TTL', 300),
        'spontaneous_application_form' => env('HRM_GUICHET_CITOYEN_SPONTANEOUS_FORM', 'candidature-spontanee-022025'),
    ],
];
