<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('rating_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('sort_order');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['category_id', 'sort_order']);
        });

        Schema::create('product_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            // Un criterio con dei voti non si elimina: si disattiva.
            $table->foreignId('rating_criterion_id')->constrained('rating_criteria')->restrictOnDelete();
            // Da 1 a 5: lo controlla RatingService.
            $table->unsignedTinyInteger('score');
            $table->string('note', 500)->nullable();
            // Chi ha scritto il voto per ultimo.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'rating_criterion_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_ratings');
        Schema::dropIfExists('rating_criteria');
    }
};
