<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Una rettifica fatta a mano non nasce da un documento: al suo posto c'è il motivo in `note`.
     */
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('source_type', 50)->nullable()->change();
            $table->unsignedBigInteger('source_id')->nullable()->change();
            $table->index(['reason', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * I due campi restano facoltativi: le rettifiche già scritte non hanno un documento.
     */
    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['reason', 'id']);
        });
    }
};
