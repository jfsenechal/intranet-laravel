<?php

declare(strict_types=1);

use AcMarche\Hrm\Enums\StatusEnum;
use AcMarche\Hrm\Filament\Pages\EmployeesWithoutProfessionalEmail;
use AcMarche\Hrm\Mail\EmployeeMessageMail;
use AcMarche\Hrm\Models\Contract;
use AcMarche\Hrm\Models\Employee;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('hrm-panel'));
    auth()->user()->update(['is_administrator' => true]);
});

function hrmEmployeeForEmailList(array $attributes = [], bool $withActiveContract = true): Employee
{
    $employee = Employee::factory()->create([
        'status' => StatusEnum::AGENT->value,
        ...$attributes,
    ]);

    Contract::factory()->create([
        'employee_id' => $employee->id,
        'is_closed' => ! $withActiveContract,
        'is_suspended' => false,
        'end_date' => $withActiveContract ? now()->addMonth() : now()->subDay(),
    ]);

    return $employee;
}

it('can render the page', function (): void {
    livewire(EmployeesWithoutProfessionalEmail::class)
        ->assertOk();
});

it('lists an eligible agent without a professional email but with a private one', function (): void {
    $employee = hrmEmployeeForEmailList([
        'professional_email' => null,
        'private_email' => 'bob.dupont@example.com',
    ]);

    livewire(EmployeesWithoutProfessionalEmail::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$employee]);
});

it('does not list an agent who has a professional email', function (): void {
    $employee = hrmEmployeeForEmailList([
        'professional_email' => 'alice.martin@marche.be',
        'private_email' => 'alice@example.com',
    ]);

    livewire(EmployeesWithoutProfessionalEmail::class)
        ->loadTable()
        ->assertCanNotSeeTableRecords([$employee]);
});

it('does not list an agent whose private email is missing or empty', function (?string $privateEmail): void {
    $employee = hrmEmployeeForEmailList([
        'professional_email' => null,
        'private_email' => $privateEmail,
    ]);

    livewire(EmployeesWithoutProfessionalEmail::class)
        ->loadTable()
        ->assertCanNotSeeTableRecords([$employee]);
})->with([null, '']);

it('does not list an employee who is not an eligible agent', function (): void {
    $student = hrmEmployeeForEmailList([
        'status' => StatusEnum::STUDENT->value,
        'professional_email' => null,
        'private_email' => 'student@example.com',
    ]);

    $withoutActiveContract = hrmEmployeeForEmailList([
        'professional_email' => null,
        'private_email' => 'inactive@example.com',
    ], withActiveContract: false);

    livewire(EmployeesWithoutProfessionalEmail::class)
        ->loadTable()
        ->assertCanNotSeeTableRecords([$student, $withoutActiveContract]);
});

it('is not accessible without the GRH admin role', function (): void {
    auth()->user()->update(['is_administrator' => false]);

    expect(EmployeesWithoutProfessionalEmail::canAccess())->toBeFalse();
});

it('has column', function (string $column): void {
    livewire(EmployeesWithoutProfessionalEmail::class)
        ->assertTableColumnExists($column);
})->with(['last_name', 'first_name', 'private_email']);

it('sends the message to every listed agent from the connected user address', function (): void {
    Mail::fake();

    hrmEmployeeForEmailList(['professional_email' => null, 'private_email' => 'first@example.com']);
    hrmEmployeeForEmailList(['professional_email' => null, 'private_email' => 'second@example.com']);
    hrmEmployeeForEmailList(['professional_email' => 'pro@marche.be', 'private_email' => 'pro@example.com']);

    livewire(EmployeesWithoutProfessionalEmail::class)
        ->callAction('sendMessage', data: [
            'subject' => 'Nouvelles du service',
            'content' => '<p>Bonjour à tous</p>',
        ])
        ->assertHasNoFormErrors();

    Mail::assertQueuedCount(2);

    foreach (['first@example.com', 'second@example.com'] as $email) {
        Mail::assertQueued(EmployeeMessageMail::class, fn (EmployeeMessageMail $mail): bool => $mail->hasTo($email)
            && $mail->envelope()->from->address === auth()->user()->email
            && $mail->envelope()->subject === 'Nouvelles du service');
    }

    Mail::assertNotQueued(EmployeeMessageMail::class, fn (EmployeeMessageMail $mail): bool => $mail->hasTo('pro@example.com'));
});

it('requires a subject and a message', function (): void {
    Mail::fake();

    livewire(EmployeesWithoutProfessionalEmail::class)
        ->callAction('sendMessage', data: ['subject' => '', 'content' => ''])
        ->assertHasFormErrors(['subject' => 'required', 'content']);

    Mail::assertNothingQueued();
});
