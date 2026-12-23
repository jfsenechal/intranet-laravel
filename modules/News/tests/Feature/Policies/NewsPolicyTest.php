<?php

declare(strict_types=1);

use AcMarche\News\Enums\DepartmentEnum;
use AcMarche\News\Enums\RolesEnum;
use AcMarche\News\Models\News;
use AcMarche\Security\Models\Role;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
});

it('allows any user to view any news', function (): void {
    expect(auth()->user()->can('viewAny', News::class))->toBeTrue();
});

it('lets a user view common news and news of their department', function (DepartmentEnum $department): void {
    auth()->user()->addRole(Role::query()->firstOrCreate(['name' => RolesEnum::ROLE_NEWS_CPAS->value]));
    $news = News::factory()->create(['department' => $department->value]);

    expect(auth()->user()->can('view', $news))->toBeTrue();
})->with([DepartmentEnum::COMMON, DepartmentEnum::CPAS]);

it('denies a user to view news of another department', function (): void {
    auth()->user()->update(['email' => 'jdoe@example.com']);
    auth()->user()->addRole(Role::query()->firstOrCreate(['name' => RolesEnum::ROLE_NEWS_CPAS->value]));
    $news = News::factory()->create(['department' => DepartmentEnum::VILLE->value]);
    $news->updateQuietly(['user_add' => 'other-user']);

    expect(auth()->user()->can('view', $news))->toBeFalse();
});

it('lets a user view the news of the department of their email domain only', function (string $email, DepartmentEnum $department, bool $allowed): void {
    auth()->user()->update(['email' => $email]);
    $news = News::factory()->create(['department' => $department->value]);
    $news->updateQuietly(['user_add' => 'other-user']);

    expect(auth()->user()->can('view', $news))->toBe($allowed);
})->with([
    'ac on ville' => ['jdoe@ac.marche.be', DepartmentEnum::VILLE, true],
    'ac on cpas' => ['jdoe@ac.marche.be', DepartmentEnum::CPAS, false],
    'cpas on cpas' => ['jdoe@cpas.marche.be', DepartmentEnum::CPAS, true],
    'cpas on ville' => ['jdoe@cpas.marche.be', DepartmentEnum::VILLE, false],
    'marche on ville' => ['jdoe@marche.be', DepartmentEnum::VILLE, true],
    'marche on cpas' => ['jdoe@marche.be', DepartmentEnum::CPAS, false],
    'other domain on ville' => ['jdoe@example.com', DepartmentEnum::VILLE, false],
]);

it('lets the role of the other department add its news to the email domain ones', function (): void {
    auth()->user()->update(['email' => 'jdoe@cpas.marche.be']);
    auth()->user()->addRole(Role::query()->firstOrCreate(['name' => RolesEnum::ROLE_NEWS_VILLE->value]));
    $ville = News::factory()->create(['department' => DepartmentEnum::VILLE->value]);
    $cpas = News::factory()->create(['department' => DepartmentEnum::CPAS->value]);
    News::query()->update(['user_add' => 'other-user']);

    expect(auth()->user()->can('view', $ville->fresh()))->toBeTrue()
        ->and(auth()->user()->can('view', $cpas->fresh()))->toBeTrue();
});

it('lets the author view their own news of another department', function (): void {
    $user = auth()->user();
    $user->addRole(Role::query()->firstOrCreate(['name' => RolesEnum::ROLE_NEWS_CPAS->value]));
    $news = News::factory()->create(['department' => DepartmentEnum::VILLE->value]);
    $news->updateQuietly(['user_add' => $user->username]);

    expect($user->can('view', $news))->toBeTrue();
});

it('lets an administrator view news of any department', function (): void {
    auth()->user()->update(['is_administrator' => true]);
    auth()->user()->addRole(Role::query()->firstOrCreate(['name' => RolesEnum::ROLE_NEWS_VILLE->value]));
    $news = News::factory()->create(['department' => DepartmentEnum::CPAS->value]);
    $news->updateQuietly(['user_add' => 'other-user']);

    expect(auth()->user()->can('view', $news))->toBeTrue();
});

it('lets a news admin view news of any department', function (): void {
    auth()->user()->addRole(Role::query()->firstOrCreate(['name' => RolesEnum::ROLE_NEWS_VILLE->value]));
    auth()->user()->roles()->attach(Role::create(['name' => RolesEnum::ROLE_NEWS_ADMIN->value]));
    $news = News::factory()->create(['department' => DepartmentEnum::CPAS->value]);
    $news->updateQuietly(['user_add' => 'other-user']);

    expect(auth()->user()->can('view', $news))->toBeTrue();
});

it('lets a guest view common and ville news only', function (DepartmentEnum $department, bool $allowed): void {
    $news = News::factory()->create(['department' => $department->value]);
    auth()->logout();

    expect(Gate::allows('view', $news))->toBe($allowed);
})->with([
    'common' => [DepartmentEnum::COMMON, true],
    'ville' => [DepartmentEnum::VILLE, true],
    'cpas' => [DepartmentEnum::CPAS, false],
]);

it('allows any user to create news', function (): void {
    expect(auth()->user()->can('create', News::class))->toBeTrue();
});

it('allows an administrator to update news', function (): void {
    auth()->user()->update(['is_administrator' => true]);
    $news = News::factory()->create();

    expect(auth()->user()->can('update', $news))->toBeTrue();
});

it('allows a user with ROLE_NEWS_ADMIN to update news', function (): void {
    $role = Role::create(['name' => RolesEnum::ROLE_NEWS_ADMIN->value]);
    auth()->user()->roles()->attach($role);
    $news = News::factory()->create();

    expect(auth()->user()->can('update', $news))->toBeTrue();
});

it('allows the author to update their own news', function (): void {
    $user = auth()->user();
    $news = News::factory()->create(['user_add' => $user->username]);

    expect($user->can('update', $news))->toBeTrue();
});

it('denies a regular user to update news they did not create', function (): void {
    $news = News::factory()->create();
    $news->updateQuietly(['user_add' => 'other-user']);

    expect(auth()->user()->can('update', $news))->toBeFalse();
});

it('allows an administrator to delete news', function (): void {
    auth()->user()->update(['is_administrator' => true]);
    $news = News::factory()->create();

    expect(auth()->user()->can('delete', $news))->toBeTrue();
});

it('allows the author to delete their own news', function (): void {
    $user = auth()->user();
    $news = News::factory()->create(['user_add' => $user->username]);

    expect($user->can('delete', $news))->toBeTrue();
});

it('denies a regular user to delete news they did not create', function (): void {
    $news = News::factory()->create();
    $news->updateQuietly(['user_add' => 'other-user']);

    expect(auth()->user()->can('delete', $news))->toBeFalse();
});

it('denies restore for any user', function (): void {
    $news = News::factory()->create();

    expect(auth()->user()->can('restore', $news))->toBeFalse();
});

it('denies force delete for any user', function (): void {
    $news = News::factory()->create();

    expect(auth()->user()->can('forceDelete', $news))->toBeFalse();
});

it('allows an administrator to bulk delete news', function (): void {
    auth()->user()->update(['is_administrator' => true]);

    expect(auth()->user()->can('deleteAny', News::class))->toBeTrue();
});

it('allows a user with ROLE_NEWS_ADMIN to bulk delete news', function (): void {
    $role = Role::create(['name' => RolesEnum::ROLE_NEWS_ADMIN->value]);
    auth()->user()->roles()->attach($role);

    expect(auth()->user()->can('deleteAny', News::class))->toBeTrue();
});

it('denies a regular user to bulk delete news', function (): void {
    expect(auth()->user()->can('deleteAny', News::class))->toBeFalse();
});
