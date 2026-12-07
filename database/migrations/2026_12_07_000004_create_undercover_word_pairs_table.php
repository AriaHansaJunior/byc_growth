<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_word_pairs', function (Blueprint $table) {
            $table->id();
            $table->string('civilian_word', 100);
            $table->string('undercover_word', 100);
            $table->string('category', 60);
            $table->string('difficulty', 20)->default('medium');
            $table->string('source_type', 20)->default('built_in');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['category', 'difficulty', 'is_active'], 'uc_wp_filter_idx');
            $table->index(['source_type', 'is_active'], 'uc_wp_source_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_word_pairs');
    }
};
