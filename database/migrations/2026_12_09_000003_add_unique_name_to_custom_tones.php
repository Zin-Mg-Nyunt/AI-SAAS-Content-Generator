<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A user's tone names are unique (D-044); the table's case-insensitive collation makes
 * "Warm" and "warm" the same name. The action checks first; this index is the backstop.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_tones', function (Blueprint $table) {
            $table->unique(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('custom_tones', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'name']);
        });
    }
};
