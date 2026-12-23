<?php

declare(strict_types=1);

namespace AcMarche\Agent\Ldap;

use LdapRecord\Models\Model;

/**
 * An entry of OU=MGROUPS in Active Directory: either one of the branch OUs (AC, CPAS, MRS)
 * or a group granting access to a shared folder. The description of a group holds the path
 * of the share, e.g. "M:\travaux\cimetieres".
 *
 * No objectClasses: the same model reads the branch OU and its groups.
 */
final class FolderLdap extends Model
{
    /** @var array<int, string> */
    public static array $objectClasses = [];

    protected ?string $connection = 'default';
}
