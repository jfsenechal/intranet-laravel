<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'maria-ad';

    public function up(): void
    {
        if (Schema::connection('maria-ad')->hasTable('ad_charters')) {
            return;
        }

        Schema::connection('maria-ad')->create('ad_charters', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->longText('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('maria-ad')->dropIfExists('ad_charters');
    }
};
