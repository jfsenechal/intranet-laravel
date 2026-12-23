<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The service mailboxes (OU=SERVICES) are accounts, not lists: Active Directory does not know
 * who uses them, so their links to the profiles are managed by hand.
 */
return new class extends Migration
{
    protected $connection = 'maria-agent';

    public function up(): void
    {
        Schema::connection('maria-agent')->table('shared_mailboxes', function (Blueprint $table): void {
            $table->boolean('is_service')->default(false);
        });
    }

    public function down(): void
    {
        Schema::connection('maria-agent')->table('shared_mailboxes', function (Blueprint $table): void {
            $table->dropColumn('is_service');
        });
    }
};
