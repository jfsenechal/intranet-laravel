<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Folders now mirror the groups of Active Directory (see agent:sync-folders). The objectGUID
 * survives a rename of the group, so a renamed group keeps its id and its profiles.
 */
return new class extends Migration
{
    protected $connection = 'maria-agent';

    public function up(): void
    {
        Schema::connection('maria-agent')->table('folders', function (Blueprint $table): void {
            $table->string('ldap_guid', 36)->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::connection('maria-agent')->table('folders', function (Blueprint $table): void {
            $table->dropUnique(['ldap_guid']);
            $table->dropColumn('ldap_guid');
        });
    }
};
