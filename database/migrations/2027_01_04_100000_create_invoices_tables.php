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
        // Una riga per tipo di documento e anno: bloccarla mette in fila chi emette.
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number');
            $table->timestamps();

            $table->unique(['type', 'year']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('number');
            $table->dateTime('issued_at');
            // La vendita fatturata. Una nota di credito usa `return_id`: di una vendita ce ne può essere più d'una.
            $table->foreignId('sale_id')->nullable()->constrained()->restrictOnDelete();
            // La chiave esterna arriva con la tabella dei resi.
            $table->unsignedBigInteger('return_id')->nullable();
            // Per una nota di credito, la fattura che corregge.
            $table->foreignId('related_invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            // Copiato da `customer_data`, per la ricerca.
            $table->string('customer_name');
            // Tutto com'era all'emissione: la ristampa e il futuro XML leggono solo da qui.
            $table->json('company_data');
            $table->json('customer_data');
            $table->json('lines_data');
            $table->json('totals_data');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['type', 'year', 'number']);
            $table->unique(['type', 'sale_id']);
            $table->unique(['type', 'return_id']);
            $table->index('issued_at');
            $table->index('customer_name');
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->string('recipient');
            $table->string('status', 20);
            $table->dateTime('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('document_sequences');
    }
};
