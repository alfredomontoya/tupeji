<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /** @var array<string, string> */
    public const ROLES = [
        'admin' => 'Administrador',
        'bsisa' => 'Consulta BSISA',
        'ruat' => 'Consulta RUAT',
        'diprove' => 'Consulta DIPROVE',
        'deuda' => 'Consulta Deuda RUAT',
    ];

    public function run(): void
    {
        foreach (self::ROLES as $slug => $nombre) {
            Role::query()->updateOrCreate(['slug' => $slug], ['nombre' => $nombre]);
        }
    }
}
