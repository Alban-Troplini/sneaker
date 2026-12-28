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
        Schema::create('size_systems', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('sizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('size_system_id')->constrained()->cascadeOnDelete();
            $table->string('value', 20);
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->unique(['size_system_id', 'value']);
        });

        // Punto di partenza uguale per tutti: poi si modifica dalla pagina Taglie.
        $systems = [
            'Scarpe EU' => range(16, 50),
            'Scarpe US' => $this->halfSizes(3, 15),
            'Scarpe UK' => $this->halfSizes(2, 14),
            'XS-XXL' => ['XS', 'S', 'M', 'L', 'XL', 'XXL'],
            'Numeriche' => range(38, 60, 2),
            'Taglia unica' => ['Unica'],
        ];

        foreach ($systems as $name => $values) {
            $systemId = DB::table('size_systems')->insertGetId([
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('sizes')->insert(array_map(fn (int|string $value, int $position) => [
                'size_system_id' => $systemId,
                'value' => (string) $value,
                'sort_order' => $position + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ], $values, array_keys($values)));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sizes');
        Schema::dropIfExists('size_systems');
    }

    /**
     * Misure intere e mezze, scritte come sulle scatole: 7, 7.5, 8.
     *
     * @return list<string>
     */
    private function halfSizes(int $from, int $to): array
    {
        return array_map(
            fn (int $half) => $half % 2 === 0 ? (string) intdiv($half, 2) : intdiv($half, 2).'.5',
            range($from * 2, $to * 2),
        );
    }
};
