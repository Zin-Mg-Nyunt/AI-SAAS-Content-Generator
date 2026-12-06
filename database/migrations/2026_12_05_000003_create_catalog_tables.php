<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Templates, categories and tones are small admin-managed tables, so they get
 * no sort or active-flag indexes (HLD C2 key indexes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('template_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            // A category can be deleted only when it has no templates (HLD B5.1).
            $table->foreignId('category_id')->constrained('template_categories')->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description', 200);
            $table->string('icon', 50);
            // Up to 20,000 characters; TEXT is too small for that in utf8mb4.
            $table->mediumText('system_prompt');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['category_id', 'name']);
        });

        Schema::create('system_tones', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description', 300)->nullable();
            $table->text('style_instructions');
            $table->text('sample_content')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('custom_tones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->text('sample_content');
            $table->string('description', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('credit_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('credits');
            $table->unsignedInteger('price_cents');
            $table->char('currency', 3)->default('usd');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_highlighted')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_packages');
        Schema::dropIfExists('custom_tones');
        Schema::dropIfExists('system_tones');
        Schema::dropIfExists('templates');
        Schema::dropIfExists('template_categories');
    }
};
