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
        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('register_session_id')->constrained()->restrictOnDelete();
            // Chi registra il reso.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Chi aveva fatto la vendita: il report toglie il reso a lui.
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->string('outcome', 20);
            // Di una vendita nata da un cambio il reso è uno solo.
            $table->foreignId('exchange_sale_id')->nullable()->unique()->constrained('sales')->restrictOnDelete();
            $table->unsignedInteger('total_cents');
            $table->dateTime('returned_at');
            $table->timestamps();

            $table->index(['user_id', 'returned_at']);
            $table->index(['seller_id', 'returned_at']);
            $table->index('returned_at');
        });

        Schema::create('return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained()->restrictOnDelete();
            $table->foreignId('sale_line_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->string('reason', 20);
            $table->string('condition', 20);
            // Copiati dalla riga di vendita: il reso toglie esattamente ciò che la vendita aveva aggiunto.
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedTinyInteger('vat_rate');
            $table->decimal('unit_cost', 12, 4);
            $table->timestamps();

            // Due pezzi uguali possono tornare per motivi diversi.
            $table->unique(['return_id', 'sale_line_id', 'reason', 'condition']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('return_id')->nullable()->after('sale_id')->constrained()->restrictOnDelete();
            // In un cambio: la parte del reso che paga la nuova vendita. Non passa né dal cassetto né dal POS.
            $table->boolean('exchanged')->default(false)->after('amount_cents');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreign('return_id')->references('id')->on('returns')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['return_id']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('return_id');
            $table->dropColumn('exchanged');
        });

        Schema::dropIfExists('return_lines');
        Schema::dropIfExists('returns');
    }
};
