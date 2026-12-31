<?php

declare(strict_types=1);

use AcMarche\GuichetHdv\Models\Ticket;

it('archives tickets created more than 3 days ago', function (): void {
    $old = Ticket::factory()->create(['createdAt' => now()->subDays(3)->subMinute()]);

    $this->artisan('guichet-hdv:archive-old-tickets')->assertSuccessful();

    expect($old->refresh()->archive)->toBeTrue();
});

it('keeps tickets of the last 3 days active', function (): void {
    $recent = Ticket::factory()->create(['createdAt' => now()->subDays(3)->addMinute()]);

    $this->artisan('guichet-hdv:archive-old-tickets')->assertSuccessful();

    expect($recent->refresh()->archive)->toBeFalse();
});
