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
        Schema::create('printers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('type', 20);
            $table->unsignedSmallInteger('paper_width_mm');
            $table->unsignedSmallInteger('paper_height_mm')->nullable();
            $table->string('system_name')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        $now = now();

        // Formati di partenza: si cambiano da /stampanti.
        DB::table('printers')->insert(array_map(fn (array $printer) => [
            'name' => $printer[0],
            'type' => $printer[1],
            'paper_width_mm' => $printer[2],
            'paper_height_mm' => $printer[3],
            'created_at' => $now,
            'updated_at' => $now,
        ], [
            ['Etichette', 'etichette', 50, 30],
            ['Ricevute', 'ricevute', 80, null],
            ['Fatture', 'fatture', 210, 297],
        ]));

        Schema::create('print_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printer_id')->constrained()->restrictOnDelete();
            $table->string('document_type', 20);
            $table->unsignedBigInteger('document_id')->nullable();
            $table->string('file_name', 100)->unique();
            // Le etichette non sono un documento salvato: servono per rifare il PDF.
            $table->json('labels')->nullable();
            $table->string('status', 20);
            $table->text('error')->nullable();
            $table->dateTime('sent_at');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['document_type', 'document_id']);
            $table->index(['status', 'sent_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('print_jobs');
        Schema::dropIfExists('printers');
    }
};
