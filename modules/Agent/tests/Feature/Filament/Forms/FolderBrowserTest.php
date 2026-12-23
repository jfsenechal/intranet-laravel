<?php

declare(strict_types=1);

use AcMarche\Agent\Filament\Forms\Components\FolderBrowser;
use AcMarche\Agent\Models\Folder;

it('labels a folder with its share path and a branch with its name', function (): void {
    $branch = Folder::query()->create(['name' => 'AC']);
    $group = Folder::query()->create([
        'name' => 'travaux_cimetieres',
        'description' => 'M:\travaux\cimetieres',
        'parent_id' => $branch->id,
    ]);

    $browser = FolderBrowser::make('folders');

    expect($browser->getTree())->toBe([
        '0' => [['id' => $branch->id, 'name' => 'AC']],
        (string) $branch->id => [['id' => $group->id, 'name' => 'M:\travaux\cimetieres']],
    ])
        ->and($browser->getBreadcrumbs())->toBe([
            $branch->id => 'AC',
            $group->id => 'M:\travaux\cimetieres',
        ]);
});

it('sorts the folders of a branch by their share path', function (): void {
    $branch = Folder::query()->create(['name' => 'AC']);
    Folder::query()->create(['name' => 'a_group', 'description' => 'M:\travaux', 'parent_id' => $branch->id]);
    Folder::query()->create(['name' => 'z_group', 'description' => 'M:\pcs\commun', 'parent_id' => $branch->id]);

    $labels = array_column(FolderBrowser::make('folders')->getTree()[(string) $branch->id], 'name');

    expect($labels)->toBe(['M:\pcs\commun', 'M:\travaux']);
});
