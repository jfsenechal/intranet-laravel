<x-filament-panels::page>
    <x-filament::section
        heading="Contrôles effectués et règles appliquées"
        icon="heroicon-o-information-circle"
        collapsible
        collapsed
        persist-collapsed
        collapse-id="email-integrity-rules"
    >
        <ol class="list-decimal space-y-2 ps-5 text-sm text-gray-700 dark:text-gray-300">
            <li>
                <strong>Destinataire inexistant</strong> : un membre d’une liste utilisant l’un de nos domaines
                (ac.marche.be, cpas.marche.be, marche.be) qui ne correspond à aucun employé, citoyen ou autre liste.
                Les adresses externes (comme Gmail) ne peuvent pas être vérifiées et sont donc ignorées.
            </li>
            <li>
                <strong>Destinataire désactivé</strong> : un membre d’une liste dont le seul propriétaire est un compte
                désactivé dans l’annuaire.
            </li>
            <li>
                <strong>Destinataire mal formé</strong> : un membre dont l’adresse électronique n’est pas valide.
            </li>
            <li>
                <strong>Destinataire en double</strong> : une même adresse apparaît plusieurs fois dans une même liste.
            </li>
            <li>
                <strong>Adresse en double</strong> : une même adresse est attribuée à plusieurs propriétaires : un
                employé et un citoyen, deux employés, ou un employé et une liste. Les alias des employés sont également
                pris en compte. La comparaison ne tient pas compte des majuscules et minuscules.
            </li>
            <li>
                <strong>Liste sans adresse</strong> : un groupe de l’annuaire ne possédant aucune adresse électronique.
            </li>
            <li>
                <strong>Domaine inconnu</strong> : une adresse électronique d’un employé utilisant un domaine que nous
                ne gérons pas.
            </li>
            <li>
                <strong>Login sans citoyen</strong> : une entrée dans la table <code>virtual_users</code> qui ne
                correspond à aucun citoyen. Cette table contenant actuellement uniquement des identifiants de citoyens,
                toute entrée de ce type est considérée comme une donnée résiduelle.
            </li>
            <li>
                <strong>Dossier citoyen incorrect / Adresse en majuscules</strong> : le champ
                <code>homeDirectory</code> du citoyen ne correspond pas au chemin calculé à partir de son adresse
                électronique, ou l’adresse contient des lettres majuscules.
            </li>
        </ol>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
