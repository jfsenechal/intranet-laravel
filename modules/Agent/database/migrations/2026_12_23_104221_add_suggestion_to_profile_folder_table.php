<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A folder an agent admin suggests adding to the account in Active Directory is linked with
 * suggestion = true. agent:sync-folders keeps it, and sets it to false once the account is
 * a member of the group.
 */
return new class extends Migration
{
    protected $connection = 'maria-agent';

    public function up(): void
    {
        Schema::connection('maria-agent')->table('profile_folder', function (Blueprint $table): void {
            $table->boolean('suggestion')->default(false);
        });
    }

    public function down(): void
    {
        Schema::connection('maria-agent')->table('profile_folder', function (Blueprint $table): void {
            $table->dropColumn('suggestion');
        });
    }
};
