<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('type', 20);
            $table->timestamps();
        });

        $now = now();

        DB::table('locations')->insert(array_map(fn (string $name, string $type) => [
            'name' => $name,
            'type' => $type,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['Negozio', 'Magazzino', 'Difettosi'], ['negozio', 'magazzino', 'difettosi']));

        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            // Con segno: in cassa si può vendere un pezzo che risulta a zero.
            $table->integer('qty')->default(0);
            $table->unsignedInteger('min_qty')->nullable();
            $table->timestamps();

            $table->unique(['variant_id', 'location_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->integer('qty');
            $table->string('reason', 20);
            $table->string('source_type', 50);
            $table->unsignedBigInteger('source_id');
            $table->string('note')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['source_type', 'source_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_levels');
        Schema::dropIfExists('locations');
    }
};
