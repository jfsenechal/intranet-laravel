<?php

declare(strict_types=1);

use AcMarche\Security\Ldap\UserLdap;
use AcMarche\Security\Repository\UserRepository;
use LdapRecord\Laravel\Testing\DirectoryEmulator;

beforeEach(function (): void {
    DirectoryEmulator::setup('default');

    $withMail = new UserLdap;
    $withMail->cn = 'Alice Martin';
    $withMail->samaccountname = 'amartin';
    $withMail->sn = 'Martin';
    $withMail->givenname = 'Alice';
    $withMail->mail = 'alice.martin@marche.be';
    $withMail->save();

    $withoutMail = new UserLdap;
    $withoutMail->cn = 'Bob Dupont';
    $withoutMail->samaccountname = 'bdupont';
    $withoutMail->sn = 'Dupont';
    $withoutMail->givenname = 'Bob';
    $withoutMail->save();

    $disabled = new UserLdap;
    $disabled->cn = 'Claire Leroy';
    $disabled->samaccountname = 'cleroy';
    $disabled->sn = 'Leroy';
    $disabled->givenname = 'Claire';
    $disabled->mail = 'claire.leroy@marche.be';
    $disabled->userAccountControl = '514';
    $disabled->save();
});

afterEach(function (): void {
    DirectoryEmulator::tearDown();
});

it('excludes ldap users without a mail address by default', function (): void {
    expect(UserRepository::listLdapUsersForSelect())
        ->toBe(['amartin' => 'Martin Alice']);
});

it('includes ldap users without a mail address when asked to', function (): void {
    expect(UserRepository::listLdapUsersForSelect(withoutMail: true))
        ->toBe(['bdupont' => 'Dupont Bob', 'amartin' => 'Martin Alice']);
});

it('includes disabled ldap users when asked to', function (): void {
    expect(UserRepository::listLdapUsersForSelect(withDisabled: true))
        ->toBe(['cleroy' => 'Leroy Claire', 'amartin' => 'Martin Alice']);
});
