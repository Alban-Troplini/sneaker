<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->admin()->create([
            'name' => 'Amministratore di prova',
            'email' => 'test@example.com',
        ]);

        User::factory()->pinOnly('1234')->create([
            'name' => 'Venditore di prova',
        ]);
    }
}
