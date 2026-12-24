# Tupeji API (Laravel 13)

Backend REST y panel administrativo de **TUPEJI**, con base de datos MySQL `tupeji_db`.

## Requisitos

- PHP 8.3+ (`pdo_mysql`, `mbstring`, `openssl`)
- Composer 2.x
- MySQL con base `tupeji_db`

## Instalación

```powershell
cd D:\progra\TUPEJI\backend-tupeji
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8001
```

## Endpoints del bot (`X-Bot-Secret` obligatorio)

- `POST /api/bot/sync/deuda`: guarda snapshot de deuda **público** (`user_id = null`, sin `TelegramLink`, sin tocar `vehicles`).
- `POST /api/bot/deuda/registrar-log`: registra la consulta pública en `consultation_logs` (`aplicacion = RUAT`, `comando = /deuda`, `estatus = ok|empty|error`).
- `GET /api/bot/auth/status`, `POST /api/bot/auth/link`, `POST /api/bot/auth/unlink`: preparados para futuras consultas autenticadas.
- `GET /api/bot/config/credentials`: credenciales cifradas de aplicaciones externas, solo con `X-Bot-Secret` (no se siembran en `.env` ni en seeders).
- `GET /api/bot/config/token`: entrega el `BOT_TOKEN` cifrado en BD al bot (solo con `X-Bot-Secret`); si no hay token en BD, devuelve `null` y el bot usa el respaldo de su `.env`.
- `POST /api/bot/config/heartbeat`: reporte de estado del bot visible en `/admin/bot`.

## Panel web (`/admin`)

Solo usuarios con rol `admin`: CRUD de usuarios con roles múltiples (`admin`, `ruat`, `bsisa`, `diprove`, `deuda`), gestión de credenciales, **actualización del `BOT_TOKEN` cifrado en BD** (`/admin/bot`, con validación `getMe` y recambio en caliente del bot), y bitácora (`Hoy / Este mes / Por fecha / Entre fechas`; `usuario=todos` o `público` para ver consultas de deuda anónimas).

## Pruebas

```powershell
php artisan test --compact
vendor/bin/pint --dirty --format agent
```
