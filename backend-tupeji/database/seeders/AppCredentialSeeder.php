<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class AppCredentialSeeder extends Seeder
{
    /**
     * Las credenciales de aplicaciones externas NO se siembran ni se guardan en .env:
     * se cargan cifradas desde el panel web (/admin/aplicaciones) y se sirven
     * únicamente a través de GET /api/bot/config/credentials con X-Bot-Secret.
     * La consulta pública de deuda no utiliza credenciales.
     */
    public function run(): void
    {
        // Sin credenciales predeterminadas.
    }
}
