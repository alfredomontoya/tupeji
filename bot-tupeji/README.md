# bot-tupeji

Bot de Telegram de **TUPEJI** para consulta **pública** de deuda RUAT en vivo.

- Comandos: `/start`, `/ayuda`, `/cancelar` y `/deuda <placa | póliza | placa anterior | COPO>`.
- `/deuda` es público: **no exige vínculo, rol ni credenciales**.
- La consulta se hace siempre en el portal público de RUAT (`InicioBusquedaVehiculo.jsf`), con CAPTCHA resuelto manualmente (foto escalada 4x + documento sin compresión, máximo 3 intentos, 5 minutos).
- El backend solo se usa para **escribir** snapshot (`POST /api/bot/sync/deuda`) y bitácora (`POST /api/bot/deuda/registrar-log`), ambas protegidas con `X-Bot-Secret`; nunca se leen datos ni caché desde la BD.
- Si el backend está caído, `/deuda` **sigue consultando en vivo**, pero no guarda ni encola nada.

## Requisitos

- Node.js 20+
- Bot creado en @BotFather (`BOT_TOKEN`)
- Playwright con Chromium instalado

## Configuración

```powershell
cd bot-tupeji
npm install
copy .env.example .env
```

Variables en `.env`:

- `BOT_TOKEN`: respaldo local opcional; el token principal se actualiza cifrado desde `/admin/bot` del backend y el bot lo adopta en caliente cada `TOKEN_POLL_SECONDS` (15 s por defecto, modo polling)
- `BACKEND_URL`: `http://localhost:8001`
- `BOT_API_SECRET`: debe coincidir con `BOT_API_SECRET` de `backend-tupeji/.env`
- `RUAT_DEUDA_FALLBACK_IP`: IP fija de `ruat.gob.bo` si el DNS local falla

## Ejecutar

```powershell
npm run typecheck
npm run build
npm run dev
```
