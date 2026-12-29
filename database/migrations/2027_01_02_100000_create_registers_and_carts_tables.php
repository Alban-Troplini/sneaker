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
        Schema::create('registers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->foreignId('receipt_printer_id')->nullable()->constrained('printers')->restrictOnDelete();
            $table->foreignId('invoice_printer_id')->nullable()->constrained('printers')->restrictOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // Le stampanti possono avere già un altro nome: si riconoscono dal tipo.
        $printer = fn (string $type) => DB::table('printers')
            ->where('type', $type)
            ->orderByDesc('active')
            ->orderBy('id')
            ->value('id');
        $now = now();

        // Casse di partenza: si cambiano da /casse.
        DB::table('registers')->insert(array_map(fn (string $name) => [
            'name' => $name,
            'receipt_printer_id' => $printer('ricevute'),
            'invoice_printer_id' => $printer('fatture'),
            'created_at' => $now,
            'updated_at' => $now,
        ], ['Cassa 1', 'Cassa 2']));

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('register_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            // Resta anche dopo la ripresa: dice quali prezzi confrontare.
            $table->dateTime('suspended_at')->nullable();
            $table->timestamps();

            $table->index(['register_id', 'status']);
            $table->index(['status', 'suspended_at']);
        });

        Schema::create('cart_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->timestamps();

            $table->unique(['cart_id', 'variant_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cart_lines');
        Schema::dropIfExists('carts');
        Schema::dropIfExists('registers');
    }
};
