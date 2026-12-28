<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NAME = 'Scarpe bambino EU';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Se qualcuno l'ha già creato a mano da /taglie, resta il suo.
        if (DB::table('size_systems')->where('name', self::NAME)->exists()) {
            return;
        }

        $systemId = DB::table('size_systems')->insertGetId([
            'name' => self::NAME,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('sizes')->insert(array_map(fn (int $value, int $position) => [
            'size_system_id' => $systemId,
            'value' => (string) $value,
            'sort_order' => $position + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], range(16, 38), range(0, 22)));
    }

    /**
     * Reverse the migrations.
     *
     * Se una categoria lo usa l'elenco resta: toglierlo romperebbe i prodotti.
     */
    public function down(): void
    {
        DB::table('size_systems')
            ->where('name', self::NAME)
            ->whereNotIn('id', DB::table('categories')->select('size_system_id'))
            ->delete();
    }
};
