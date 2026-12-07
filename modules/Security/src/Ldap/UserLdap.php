<?php

declare(strict_types=1);

namespace AcMarche\Security\Ldap;

use LdapRecord\Models\Attributes\AccountControl;
use LdapRecord\Models\Model;
use Override;

final class UserLdap extends Model
{
    /**
     * The object classes of the LDAP model.
     */
    #[Override]
    public static array $objectClasses = [
        'top',
        'person',
        'organizationalperson',
        'user',
    ];

    /**
     * Whether Active Directory flags the account as disabled (ACCOUNTDISABLE bit of userAccountControl).
     */
    public function isDisabled(): bool
    {
        $userAccountControl = (int) $this->getFirstAttribute('userAccountControl');

        return (new AccountControl($userAccountControl))->hasFlag(AccountControl::ACCOUNTDISABLE);
    }

    // public   $filter1 = "(&(|(sAMAccountName=$uid))(objectClass=person))";
    // public   $filter = '(&(objectClass=person)(!(uid=acmarche)))';
}
