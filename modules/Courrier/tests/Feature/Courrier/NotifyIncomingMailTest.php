<?php

declare(strict_types=1);

use AcMarche\Courrier\Enums\DepartmentCourrierEnum;
use AcMarche\Courrier\Enums\RolesEnum;
use AcMarche\Courrier\Filament\Resources\IncomingMails\Pages\ViewIncomingMail;
use AcMarche\Courrier\Mail\IncomingMailNotification;
use AcMarche\Courrier\Models\IncomingMail;
use AcMarche\Courrier\Models\Recipient;
use AcMarche\Courrier\Models\Service;
use AcMarche\Security\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('courrier-panel'));
});

it('notifies the recipients of a mail already notified, with the note', function (): void {
    $this->actingAs(User::factory()->create(['is_administrator' => true]));
    Mail::fake();

    $mail = IncomingMail::factory()->create([
        'department' => DepartmentCourrierEnum::VILLE->value,
        'is_draft' => false,
        'is_notified' => true,
    ]);
    $direct = Recipient::factory()->create(['email' => 'direct@example.com']);
    $mail->recipients()->attach($direct->id, ['is_primary' => false]);
    $service = Service::factory()->create(['department' => DepartmentCourrierEnum::VILLE->value]);
    $throughService = Recipient::factory()->create(['email' => 'service@example.com']);
    $throughService->services()->attach($service->id);
    $mail->services()->attach($service->id, ['is_primary' => true]);
    Recipient::factory()->create(['email' => 'other@example.com']);

    livewire(ViewIncomingMail::class, ['record' => $mail->id])
        ->mountAction('notify')
        ->assertMountedActionModalSee('Le courrier sera envoyé à 2 destinataire(s)')
        ->fillForm(['note' => 'Destinataires modifiés'])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Notification en cours d\'envoi');

    Mail::assertSentCount(2);
    foreach (['direct@example.com', 'service@example.com'] as $email) {
        Mail::assertSent(
            IncomingMailNotification::class,
            fn (IncomingMailNotification $sent): bool => $sent->hasTo($email)
                && $sent->incomingMails->pluck('id')->all() === [$mail->id]
                && $sent->note === 'Destinataires modifiés',
        );
    }
});

it('marks a mail not yet notified as notified', function (): void {
    $this->actingAs(User::factory()->create(['is_administrator' => true]));
    Mail::fake();

    $mail = IncomingMail::factory()->create(['is_draft' => false, 'is_notified' => false]);
    $mail->recipients()->attach(Recipient::factory()->create()->id, ['is_primary' => true]);

    livewire(ViewIncomingMail::class, ['record' => $mail->id])
        ->callAction('notify', data: ['note' => null])
        ->assertHasNoActionErrors();

    expect($mail->refresh()->is_notified)->toBeTrue();
});

it('sends nothing when the mail has no recipient with an email', function (): void {
    $this->actingAs(User::factory()->create(['is_administrator' => true]));
    Mail::fake();

    $mail = IncomingMail::factory()->create(['is_draft' => false]);
    $mail->recipients()->attach(Recipient::factory()->create(['email' => null])->id, ['is_primary' => true]);

    livewire(ViewIncomingMail::class, ['record' => $mail->id])
        ->callAction('notify', data: ['note' => null])
        ->assertNotified('Aucun destinataire');

    Mail::assertNothingSent();
});

it('hides the action from a reader who does not administer the courrier', function (): void {
    $user = User::factory()->create();
    $user->addRole(Role::factory()->create(['name' => RolesEnum::ROLE_INDICATEUR_VILLE_INDEX->value]));
    $this->actingAs($user);

    $mail = IncomingMail::factory()->create([
        'department' => DepartmentCourrierEnum::VILLE->value,
        'is_draft' => false,
    ]);

    livewire(ViewIncomingMail::class, ['record' => $mail->id])
        ->assertActionHidden('notify');
});

it('hides the action on a draft', function (): void {
    $this->actingAs(User::factory()->create(['is_administrator' => true]));

    $mail = IncomingMail::factory()->create(['is_draft' => true]);

    livewire(ViewIncomingMail::class, ['record' => $mail->id])
        ->assertActionHidden('notify');
});

it('renders the note escaped in the notification', function (): void {
    $recipient = Recipient::factory()->create();
    $mail = IncomingMail::factory()->create(['is_draft' => false]);

    $notification = new IncomingMailNotification(
        $recipient,
        collect([$mail]),
        note: "<script>alert(1)</script>\nDeuxième ligne",
    );

    $notification->assertSeeInHtml('&lt;script&gt;alert(1)&lt;/script&gt;<br />', false)
        ->assertDontSeeInHtml('<script>alert(1)</script>', false);
});
