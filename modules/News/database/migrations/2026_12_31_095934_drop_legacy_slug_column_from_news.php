<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * News are addressed by id, both in the panel and on the public page: the
 * `slug` column is deprecated and nothing reads it any more. Its unique index
 * goes first, SQLite refuses to drop an indexed column.
 */
return new class extends Migration
{
    protected $connection = 'maria-news';

    public function up(): void
    {
        $schema = Schema::connection($this->connection);

        if (! $schema->hasColumn('news', 'slug')) {
            return;
        }

        $schema->table('news', function (Blueprint $table) use ($schema): void {
            if ($schema->hasIndex('news', 'news_slug_unique')) {
                $table->dropUnique('news_slug_unique');
            }

            $table->dropColumn('slug');
        });
    }
};
