<?php

declare(strict_types=1);

namespace AcMarche\EmailManagement\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The anomalies the integrity check reports, see {@see \AcMarche\EmailManagement\Service\EmailIntegrityChecker}.
 */
enum IntegrityIssueEnum: string implements HasColor, HasDescription, HasLabel
{
    case UnknownListMember = 'unknown_list_member';
    case DisabledListMember = 'disabled_list_member';
    case InvalidListMember = 'invalid_list_member';
    case RepeatedListMember = 'repeated_list_member';
    case DuplicateAddress = 'duplicate_address';
    case ListWithoutAddress = 'list_without_address';
    case UnknownDomain = 'unknown_domain';
    case LoginWithoutCitoyen = 'login_without_citoyen';
    case CitoyenHomeDirectory = 'citoyen_home_directory';
    case CitoyenAddressCase = 'citoyen_address_case';

    public function getLabel(): string|Htmlable|null
    {
        return match ($this) {
            self::UnknownListMember => 'Destinataire inexistant',
            self::DisabledListMember => 'Destinataire désactivé',
            self::InvalidListMember => 'Destinataire mal formé',
            self::RepeatedListMember => 'Destinataire en double',
            self::DuplicateAddress => 'Adresse en double',
            self::ListWithoutAddress => 'Liste sans adresse',
            self::UnknownDomain => 'Domaine inconnu',
            self::LoginWithoutCitoyen => 'Login sans citoyen',
            self::CitoyenHomeDirectory => 'Dossier citoyen incorrect',
            self::CitoyenAddressCase => 'Adresse citoyen en majuscules',
        };
    }

    public function getDescription(): string|Htmlable|null
    {
        return match ($this) {
            self::UnknownListMember => "Une liste contient une adresse de nos domaines qui n'appartient à aucun employé, citoyen ou liste.",
            self::DisabledListMember => "Une liste contient une adresse dont le seul propriétaire est un compte désactivé dans l'annuaire.",
            self::InvalidListMember => "Une liste contient une valeur qui n'est pas une adresse mail valide.",
            self::RepeatedListMember => 'Une liste contient plusieurs fois la même adresse.',
            self::DuplicateAddress => 'Une même adresse, alias des employés compris, est portée par plusieurs employés, citoyens ou listes, sans tenir compte des majuscules.',
            self::ListWithoutAddress => "Un groupe de l'annuaire n'a pas d'adresse mail.",
            self::UnknownDomain => "Un employé a une adresse sous un domaine qui n'est pas géré.",
            self::LoginWithoutCitoyen => 'Un login Dovecot (virtual_users) ne correspond à aucun citoyen.',
            self::CitoyenHomeDirectory => "Le dossier d'un citoyen ne correspond pas à son adresse.",
            self::CitoyenAddressCase => "L'adresse d'un citoyen n'est pas en minuscules.",
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::UnknownListMember, self::DuplicateAddress, self::InvalidListMember, self::LoginWithoutCitoyen => 'danger',
            self::DisabledListMember, self::CitoyenHomeDirectory, self::UnknownDomain, self::ListWithoutAddress => 'warning',
            self::RepeatedListMember, self::CitoyenAddressCase => 'gray',
        };
    }
}
