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
        Schema::create('variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('color', 50);
            $table->foreignId('size_id')->constrained()->restrictOnDelete();
            $table->string('qr_code', 20)->unique();
            $table->unsignedInteger('price_cents')->nullable();
            $table->decimal('avg_cost', 12, 4)->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'color', 'size_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('variants');
    }
};
