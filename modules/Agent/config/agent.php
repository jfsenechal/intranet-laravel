<?php

declare(strict_types=1);

return [
    'navigation_group' => 'Gestion des agents',
    'informatique_email' => env('MAIL_IT_ADDRESS'),

    /*
     * The OUs whose groups are mirrored into the folders table by agent:sync-folders.
     * Each OU becomes a root folder and its groups its children.
     */
    'ldap_folder_bases' => [
        'OU=AC,OU=MGROUPS,DC=ad,DC=marche,DC=be',
        'OU=CPAS,OU=MGROUPS,DC=ad,DC=marche,DC=be',
        'OU=MRS,OU=MGROUPS,DC=ad,DC=marche,DC=be',
    ],
    'filesystems.disks.knowledge-base' => [
        'driver' => 'local',
        'root' => storage_path('app/private/knowledge-base'),
        'visibility' => 'private',
        'serve' => false,
        'throw' => true,
    ],

    /*
     * Link to the password vault, displayed on every page as a reminder that
     * secrets never belong in the knowledge base.
     */
    'vault_url' => env('KNOWLEDGE_BASE_VAULT_URL'),
];
