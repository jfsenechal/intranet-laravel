<?php

declare(strict_types=1);

use AcMarche\Security\Ldap\UserLdap;

it('flags an account as disabled from its userAccountControl bits', function (string $userAccountControl, bool $isDisabled): void {
    $userLdap = new UserLdap(['userAccountControl' => [$userAccountControl]]);

    expect($userLdap->isDisabled())->toBe($isDisabled);
})->with([
    'normal account' => ['512', false],
    'normal, password never expires' => ['66048', false],
    'disabled account' => ['514', true],
    'disabled, password never expires' => ['66050', true],
]);
