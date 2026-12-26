<?php

namespace Database\Seeders;

use App\Import\ImportService;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Demo data: the made-up firm's workbook goes through the same import as any other file, with nobody answering its questions yet. */
class DatabaseSeeder extends Seeder
{
    public const string PASSWORD = 'larkmoor-demo';

    public function run(ImportService $imports): void
    {
        $maeve = self::login('Maeve Dunmore', 'owner');
        $id = $imports->upload(env('DEMO_WORKBOOK', database_path('demo/larkmoor-office.xlsx')), 'Larkmoor office.xlsx', $maeve->id)['id'];
        $imports->commit($id, $imports->preview($id)->digest());
        self::login('Fern Castle', 'office');
        self::login('Tomasz Wilk', 'worker');
    }

    public static function login(string $name, string $role): User
    {
        $u = new User(['name' => $name, 'email' => strtolower(strtok($name, ' ')).'@larkmoor.example', 'password' => self::PASSWORD]);
        $u->role = $role;
        $u->staff_id = $role === 'worker' ? DB::table('staff')->where('name', $name)->value('id') : null;
        $u->save();

        return $u;
    }
}
