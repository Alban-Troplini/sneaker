<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NAME = 'Scarpe EU';

    private const FIRST = 36;

    private const LAST = 50;

    /**
     * Run the migrations.
     *
     * Le taglie da 16 a 35 stanno in "Scarpe bambino EU". Quelle già usate da
     * una variante restano: hanno un codice e forse una giacenza.
     */
    public function up(): void
    {
        $systemId = $this->systemId();

        if ($systemId === null) {
            return;
        }

        $small = DB::table('sizes')
            ->where('size_system_id', $systemId)
            ->whereNotIn('id', DB::table('variants')->select('size_id'))
            ->pluck('value', 'id')
            ->filter(fn (string $value) => is_numeric($value) && (float) $value < self::FIRST);

        DB::table('sizes')->whereIn('id', $small->keys())->delete();

        $this->add($systemId, range(self::FIRST, self::LAST));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $systemId = $this->systemId();

        if ($systemId !== null) {
            $this->add($systemId, range(16, self::FIRST - 1));
        }
    }

    private function systemId(): ?int
    {
        return DB::table('size_systems')->where('name', self::NAME)->value('id');
    }

    /**
     * Aggiunge solo le taglie che mancano, nella posizione dell'elenco iniziale (16 = 1).
     *
     * @param  list<int>  $values
     */
    private function add(int $systemId, array $values): void
    {
        DB::table('sizes')->insertOrIgnore(array_map(fn (int $value) => [
            'size_system_id' => $systemId,
            'value' => (string) $value,
            'sort_order' => $value - 15,
            'created_at' => now(),
            'updated_at' => now(),
        ], $values));
    }
};
