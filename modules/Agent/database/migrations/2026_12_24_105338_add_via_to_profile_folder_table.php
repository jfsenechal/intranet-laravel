<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ids of the folders whose group the account is a direct member of and that lead, through
 * nested groups, to the linked folder. Null when the account is a direct member of the group.
 * Written by agent:sync-folders.
 */
return new class extends Migration
{
    protected $connection = 'maria-agent';

    public function up(): void
    {
        Schema::connection('maria-agent')->table('profile_folder', function (Blueprint $table): void {
            $table->json('via')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('maria-agent')->table('profile_folder', function (Blueprint $table): void {
            $table->dropColumn('via');
        });
    }
};
