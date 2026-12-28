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
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->string('pin_hash')->nullable()->after('password');
            $table->foreignId('role_id')->nullable()->after('pin_hash')->constrained();
            $table->boolean('active')->default(true)->after('role_id');
        });

        // Il primo utente registrato diventa amministratore, gli eventuali altri venditori.
        DB::table('users')->update([
            'role_id' => DB::table('roles')->where('name', 'venditore')->value('id'),
        ]);

        DB::table('users')->where('id', DB::table('users')->min('id'))->update([
            'role_id' => DB::table('roles')->where('name', 'admin')->value('id'),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Email e password restano facoltative: potrebbero esserci venditori senza.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pin_hash', 'active']);
        });
    }
};
