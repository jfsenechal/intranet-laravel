<?php

declare(strict_types=1);

use AcMarche\News\Enums\RolesEnum as NewsRolesEnum;
use AcMarche\Security\Models\Module;
use AcMarche\Security\Models\Role;
use App\Models\User;

it('attaches the news module to the news role holders who lack it', function (): void {
    $newsModule = Module::factory()->create();
    $otherModule = Module::factory()->create();
    $ville = Role::query()->updateOrCreate(['name' => NewsRolesEnum::ROLE_NEWS_VILLE->value], ['module_id' => $newsModule->id]);
    $cpas = Role::query()->updateOrCreate(['name' => NewsRolesEnum::ROLE_NEWS_CPAS->value], ['module_id' => $newsModule->id]);
    $agent = Role::query()->create(['name' => 'ROLE_AGENT', 'module_id' => $otherModule->id]);

    $villeHolder = User::factory()->create();
    $villeHolder->roles()->attach($ville);
    $bothHolder = User::factory()->create();
    $bothHolder->roles()->attach([$ville->id, $cpas->id]);
    $alreadyAttached = User::factory()->create();
    $alreadyAttached->roles()->attach($cpas);
    $alreadyAttached->modules()->attach($newsModule);
    $otherRoleHolder = User::factory()->create();
    $otherRoleHolder->roles()->attach($agent);

    (require base_path('database/migrations/2026_12_23_110055_attach_news_module_to_news_role_holders.php'))->up();

    expect($villeHolder->modules()->pluck('modules.id')->all())->toBe([$newsModule->id])
        ->and($bothHolder->modules()->pluck('modules.id')->all())->toBe([$newsModule->id])
        ->and($alreadyAttached->modules()->pluck('modules.id')->all())->toBe([$newsModule->id])
        ->and($otherRoleHolder->modules()->pluck('modules.id')->all())->toBe([]);
});
