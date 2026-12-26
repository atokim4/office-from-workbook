<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Only the owner's login: an empty app, ready for its first workbook. */
class OwnerSeeder extends Seeder
{
    public function run(): void
    {
        DatabaseSeeder::login('Maeve Dunmore', 'owner');
    }
}
