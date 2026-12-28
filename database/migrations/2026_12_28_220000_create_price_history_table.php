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
        Schema::create('price_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('price_cents');
            $table->string('kind', 20);
            $table->dateTime('valid_from');
            $table->dateTime('valid_to')->nullable();
            // Vuoto solo nelle righe create qui sotto: chi ha scritto quei prezzi non si sa.
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'variant_id', 'valid_from']);
        });

        // Lo storico parte dai prezzi già in uso. Dall'ultima modifica del
        // prodotto il prezzo è di sicuro quello attuale; prima non si sa.
        $now = now();

        DB::table('price_history')->insertUsing(
            ['product_id', 'variant_id', 'price_cents', 'kind', 'valid_from', 'created_at', 'updated_at'],
            DB::table('products')
                ->selectRaw("id, null, base_price_cents, 'listino', coalesce(updated_at, ?), ?, ?", [$now, $now, $now])
                ->orderBy('id'),
        );

        DB::table('price_history')->insertUsing(
            ['product_id', 'variant_id', 'price_cents', 'kind', 'valid_from', 'created_at', 'updated_at'],
            DB::table('variants')
                ->selectRaw("product_id, id, price_cents, 'listino', coalesce(updated_at, ?), ?, ?", [$now, $now, $now])
                ->whereNotNull('price_cents')
                ->orderBy('id'),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('price_history');
    }
};
