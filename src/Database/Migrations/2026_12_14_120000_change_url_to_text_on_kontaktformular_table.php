<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `site` darf 2048 Zeichen lang sein; `string(255)` scheiterte im strikten SQL-Modus (#3508).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kontaktformular', function (Blueprint $table) {
            $table->text('url')->change();
        });
    }

    public function down(): void
    {
        Schema::table('kontaktformular', function (Blueprint $table) {
            $table->string('url')->change();
        });
    }
};
