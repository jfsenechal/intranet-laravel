<?php

declare(strict_types=1);

use AcMarche\App\Enums\DepartmentEnum;

Schedule::command('agent:prune-profiles')->daily();
Schedule::command('agent:sync-folders')->daily()->emailOutputOnFailure(config('agent.informatique_email'));
Schedule::command('agent:sync-mailboxes')->daily()->emailOutputOnFailure(config('agent.informatique_email'));
Schedule::command('intranet:sync-users')->daily();
Schedule::command('meal-delivery:prune-absences')->daily();
Schedule::command('guichet-hdv:archive-old-tickets')->daily();
Schedule::command('hrm:expire-new-hires')->daily();
Schedule::command('hrm:sync-employees')->daily();
Schedule::command('hrm:purge')->monthly();
Schedule::command('hrm:check-uploads')->daily()->emailOutputOnFailure(config('agent.informatique_email'));
Schedule::command('ad:remove-ineligible-subscribers')->dailyAt('04:00');
Schedule::command('courrier:sync')->daily();
Schedule::command('courrier:meili-indexer')->dailyAt('03:00')->withoutOverlapping();
// After the nightly user and employee syncs, which may bypass the Scout observers.
Schedule::command('app:scout-import')->dailyAt('05:00')->withoutOverlapping()->emailOutputOnFailure(config('agent.informatique_email'));
Schedule::command('cpas-library:reminder')->dailyAt('01:00');
Schedule::command('cpas-library:remove-expired')->dailyAt('01:00');
Schedule::command('cpas-library:resume')->weeklyOn(1, '01:00');
foreach (DepartmentEnum::cases() as $department) {
    Schedule::command('hrm:reminders '.mb_strtolower($department->value))->daily();
}
// SMS reaches people on their phone, so it waits until a decent hour.
Schedule::command('hrm:sms-reminders')->dailyAt('06:00');
