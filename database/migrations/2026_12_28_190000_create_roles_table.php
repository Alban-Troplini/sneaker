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
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->json('permissions');
            $table->timestamps();
        });

        // I ruoli servono all'app per funzionare, quindi nascono qui e non in un seeder.
        // I valori sono scritti per esteso: una migrazione non deve cambiare con il codice.
        DB::table('roles')->insert([
            [
                'name' => 'admin',
                'permissions' => json_encode(['*']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'venditore',
                'permissions' => json_encode([
                    'sales.create',
                    'documents.issue',
                    'stock.view',
                    'stock.transfer',
                    'returns.create',
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
