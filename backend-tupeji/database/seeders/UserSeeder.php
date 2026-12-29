<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UserSeeder extends Seeder
{
    /**
     * Usuarios de prueba creados con UserFactory. La contraseña se hashea
     * automáticamente gracias al cast `hashed` del modelo User.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        $users = [
            [
                'nombres' => 'Juan Pérez',
                'ci' => '1234567-LP',
                'fecha_nacimiento' => '1985-04-12',
                'direccion' => 'Av. Central 123',
                'telefono' => '71234567',
                'username' => 'jperez',
                'password' => 'Policia123',
                'estado' => 'aprobado',
                'rol' => 'policía',
                'device_id' => null,
                'approved_at' => now()->subDays(10),
            ],
            [
                'nombres' => 'María López',
                'ci' => '7654321-LP',
                'fecha_nacimiento' => '1990-08-20',
                'direccion' => 'Calle Sur 45',
                'telefono' => '76543210',
                'username' => 'mlopez',
                'password' => 'Policia123',
                'estado' => 'pendiente',
                'rol' => 'ciudadano',
                'device_id' => null,
                'approved_at' => null,
            ],
            [
                'nombres' => 'Carlos Ramírez',
                'ci' => '1122334-LP',
                'fecha_nacimiento' => '1988-11-05',
                'direccion' => 'Av. Norte 78',
                'telefono' => '79876543',
                'username' => 'cramirez',
                'password' => 'Policia123',
                'estado' => 'rechazado',
                'rol' => 'ciudadano',
                'device_id' => null,
                'motivo_rechazo' => 'Documentación incompleta',
                'approved_at' => null,
            ],
            [
                'nombres' => 'Alfredo Montoya',
                'ci' => '8888228-LP',
                'fecha_nacimiento' => '1990-01-01',
                'direccion' => 'Av. Prueba 999',
                'telefono' => '79999999',
                'username' => 'amontoya',
                'password' => '123456789',
                'estado' => 'aprobado',
                'rol' => 'policía',
                'device_id' => null,
                'approved_at' => now()->subDays(1),
            ],
            [
                'nombres' => 'Sgto Guarachi',
                'ci' => '8888888-LP',
                'fecha_nacimiento' => '1990-01-01',
                'direccion' => 'Av. Prueba 999',
                'telefono' => '79999991',
                'username' => 'guarachi',
                'password' => '123456789',
                'estado' => 'aprobado',
                'rol' => 'policía',
                'device_id' => null,
                'approved_at' => now()->subDays(1),
            ],
            [
                'nombres' => 'Policía Uno',
                'grado' => 'Cabo',
                'ci' => '7777001-LP',
                'fecha_nacimiento' => '1991-03-15',
                'direccion' => 'Av. Diprove 12',
                'telefono' => '77770001',
                'username' => 'policia1',
                'password' => 'Policia123',
                'estado' => 'aprobado',
                'rol' => 'policía',
                'device_id' => null,
                'approved_at' => now()->subDays(1),
            ],
            [
                'nombres' => 'Policía Dos',
                'grado' => 'Sgto',
                'ci' => '7777002-LP',
                'fecha_nacimiento' => '1989-07-22',
                'direccion' => 'Av. Bsisa 34',
                'telefono' => '77770002',
                'username' => 'policia2',
                'password' => 'Policia123',
                'estado' => 'aprobado',
                'rol' => 'policía',
                'device_id' => null,
                'approved_at' => now()->subDays(1),
            ],
        ];

        $roleIds = DB::table('roles')->pluck('id', 'slug')->all();
        $assignments = [
            'amontoya' => ['admin'],
            'guarachi' => ['admin'],
            'policia1' => ['diprove'],
            'policia2' => ['bsisa', 'ruat'],
        ];

        foreach ($users as $data) {
            // Usa UserFactory para generar los campos faltantes y mantener
            // el seeder idempotente si se ejecuta más de una vez.
            $user = User::query()->where('username', $data['username'])->first()
                ?? User::factory()->create($data);

            foreach ($assignments[$data['username']] ?? [] as $slug) {
                if (isset($roleIds[$slug])) {
                    $user->roles()->syncWithoutDetaching([$roleIds[$slug]]);
                }
            }
        }

        // 20 usuarios aleatorios sin roles asignados en la tabla pivote role_user.
        User::factory()->count(50)->create();
    }
}
