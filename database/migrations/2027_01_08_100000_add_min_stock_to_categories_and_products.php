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
        // Vuoto: vale la soglia di sopra. Zero: nessun avviso.
        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedSmallInteger('min_stock')->nullable()->after('size_system_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('min_stock')->nullable()->after('vat_rate');
        });

        // La soglia scelta da Alban. Basta sulle categorie principali: le altre la prendono da lì.
        DB::table('categories')->whereNull('parent_id')->update(['min_stock' => 2]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('min_stock'));
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('min_stock'));
    }
};
