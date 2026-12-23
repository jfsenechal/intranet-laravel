<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shared mailboxes now mirror the mail lists of Active Directory (see agent:sync-mailboxes).
 *
 * The addresses ticked by hand in profiles.emails are carried over as suggestions, on
 * mailboxes without ldap_guid. The first sync links these mailboxes to their directory entry,
 * turns the suggestions the account already has into regular links, and deletes the mailboxes
 * gone from the directory. profiles.emails is no longer read, but kept as it was.
 */
return new class extends Migration
{
    protected $connection = 'maria-agent';

    public function up(): void
    {
        Schema::connection('maria-agent')->create('shared_mailboxes', function (Blueprint $table): void {
            $table->id();
            $table->string('ldap_guid', 36)->nullable()->unique();
            $table->string('email')->index();
            $table->string('name')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        // The legacy profiles table of production has a signed int key, a fresh one a bigint.
        $hasLegacyKey = Schema::connection('maria-agent')->getColumnType('profiles', 'id') === 'int';

        Schema::connection('maria-agent')->create('profile_shared_mailbox', function (Blueprint $table) use ($hasLegacyKey): void {
            $hasLegacyKey ? $table->integer('profile_id') : $table->unsignedBigInteger('profile_id');
            $table->foreign('profile_id')->references('id')->on('profiles')->cascadeOnDelete();
            $table->foreignId('shared_mailbox_id')->constrained('shared_mailboxes')->cascadeOnDelete();
            $table->boolean('suggestion')->default(false);

            $table->primary(['profile_id', 'shared_mailbox_id']);
        });

        $this->carryOverProfileEmails();
    }

    public function down(): void
    {
        Schema::connection('maria-agent')->dropIfExists('profile_shared_mailbox');
        Schema::connection('maria-agent')->dropIfExists('shared_mailboxes');
    }

    private function carryOverProfileEmails(): void
    {
        $connection = DB::connection('maria-agent');
        $mailboxIds = [];

        foreach ($connection->table('profiles')->orderBy('id')->get(['id', 'emails']) as $profile) {
            $emails = array_filter((array) json_decode((string) $profile->emails, true), is_string(...));
            $emails = array_unique(array_filter(array_map(
                fn (string $email): string => mb_strtolower(mb_trim($email)),
                $emails,
            )));

            foreach ($emails as $email) {
                $mailboxIds[$email] ??= $connection->table('shared_mailboxes')->insertGetId([
                    'email' => $email,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $connection->table('profile_shared_mailbox')->insert([
                    'profile_id' => $profile->id,
                    'shared_mailbox_id' => $mailboxIds[$email],
                    'suggestion' => true,
                ]);
            }
        }
    }
};
