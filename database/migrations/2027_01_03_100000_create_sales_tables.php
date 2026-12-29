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
        Schema::create('register_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('register_id')->constrained()->restrictOnDelete();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('opened_at');
            $table->unsignedInteger('opening_cents');
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->unsignedInteger('counted_cents')->nullable();
            // Con i rimborsi in contanti può scendere sotto zero.
            $table->integer('expected_cents')->nullable();
            $table->timestamps();

            $table->index(['register_id', 'closed_at']);
            $table->index('closed_at');
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('register_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('total_cents');
            // Quanto ha dato il cliente: serve solo per il resto sulla ricevuta. Vuoto se non ci sono contanti.
            $table->unsignedInteger('cash_received_cents')->nullable();
            $table->dateTime('sold_at');
            $table->timestamps();

            $table->index(['user_id', 'sold_at']);
            $table->index('sold_at');
        });

        Schema::create('sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->unsignedInteger('list_price_cents');
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedTinyInteger('vat_rate');
            $table->decimal('unit_cost', 12, 4);
            $table->boolean('stock_anomaly')->default(false);
            // L'articolo era disattivato, ma stava già nel carrello.
            $table->boolean('inactive')->default(false);
            $table->timestamps();

            $table->unique(['sale_id', 'variant_id']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('register_session_id')->constrained()->restrictOnDelete();
            $table->string('method', 20);
            // Con segno: i rimborsi saranno negativi.
            $table->integer('amount_cents');
            $table->timestamps();

            $table->index(['register_session_id', 'method']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('sale_lines');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('register_sessions');
    }
};
