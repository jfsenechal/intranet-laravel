<?php

declare(strict_types=1);

namespace AcMarche\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Laravel\Scout\Searchable;
use Override;
use Symfony\Component\Finder\Finder;
use Throwable;

/**
 * Re-imports every Scout model, so an index catches up with changes made
 * without Eloquent events (raw queries, imports, a Meilisearch outage).
 */
final class ScoutImportCommand extends Command
{
    #[Override]
    protected $signature = 'app:scout-import';

    #[Override]
    protected $description = 'Import every model using Scout\'s Searchable trait into its search index';

    public function handle(): int
    {
        $failed = false;

        foreach ($this->searchableModels() as $model) {
            try {
                $imported = Artisan::call('scout:import', ['model' => $model]) === self::SUCCESS;
                $this->components->twoColumnDetail($model, $imported ? '<fg=green>DONE</>' : '<fg=red>FAIL</>');
                $failed = $failed || ! $imported;
            } catch (Throwable $throwable) {
                report($throwable);
                $this->components->error($model.': '.$throwable->getMessage());
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * The models of the application and of every module that use Searchable,
     * found on disk so a new searchable model needs no registration here.
     *
     * @return list<class-string<Model>>
     */
    public function searchableModels(): array
    {
        $finder = Finder::create()
            ->files()
            ->name('*.php')
            ->in([base_path('app/Models'), ...glob(base_path('modules/*/src/Models'), GLOB_ONLYDIR) ?: []]);

        $models = [];
        foreach ($finder as $file) {
            $class = $this->className((string) file_get_contents($file->getRealPath()));

            if ($class === null || ! class_exists($class) || ! is_subclass_of($class, Model::class)) {
                continue;
            }

            if (in_array(Searchable::class, class_uses_recursive($class), true)) {
                $models[] = $class;
            }
        }

        sort($models);

        return $models;
    }

    private function className(string $source): ?string
    {
        if (preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) !== 1) {
            return null;
        }

        if (preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*class\s+(\w+)/m', $source, $class) !== 1) {
            return null;
        }

        return $namespace[1].'\\'.$class[1];
    }
}
