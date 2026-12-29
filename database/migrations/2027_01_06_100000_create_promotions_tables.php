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
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('type', 20);
            // Percentuale da 1 a 99 oppure prezzo in centesimi, secondo il tipo.
            $table->unsignedInteger('value');
            $table->dateTime('starts_at');
            // Da questo istante vale di nuovo il prezzo pieno.
            $table->dateTime('ends_at');
            $table->boolean('active')->default(true);
            // Solo se è stata fermata a mano: allora coincide con `ends_at`.
            $table->dateTime('stopped_at')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['active', 'ends_at']);
        });

        Schema::create('promotion_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_id')->constrained()->restrictOnDelete();
            // Uno dei due c'è sempre: lo controlla PromotionService.
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['promotion_id', 'product_id']);
            $table->unique(['promotion_id', 'category_id']);
        });

        Schema::table('price_history', function (Blueprint $table) {
            // Solo nelle righe di tipo "promozione".
            $table->foreignId('promotion_id')->nullable()->after('kind')->constrained()->restrictOnDelete();
        });

        Schema::table('sale_lines', function (Blueprint $table) {
            $table->foreignId('promotion_id')->nullable()->after('unit_cost')->constrained()->restrictOnDelete();
        });

        Schema::table('print_jobs', function (Blueprint $table) {
            // Etichette con il prezzo in promozione: serve per ripetere la stampa.
            $table->boolean('promotion_prices')->default(false)->after('labels');
        });

        // Questa riga non contiene niente: PricingService la blocca, così due
        // modifiche ai prezzi si mettono in fila.
        DB::table('settings')->insert(['key' => 'price_lock', 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('settings')->where('key', 'price_lock')->delete();
        DB::table('price_history')->where('kind', 'promozione')->delete();

        Schema::table('print_jobs', fn (Blueprint $table) => $table->dropColumn('promotion_prices'));
        Schema::table('sale_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('promotion_id'));
        Schema::table('price_history', fn (Blueprint $table) => $table->dropConstrainedForeignId('promotion_id'));
        Schema::dropIfExists('promotion_items');
        Schema::dropIfExists('promotions');
    }
};
