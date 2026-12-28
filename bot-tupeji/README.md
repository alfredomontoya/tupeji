# bot-tupeji

Bot de Telegram de **TUPEJI** para consulta **pública** de deuda RUAT en vivo.

- Comandos: `/start`, `/ayuda`, `/estado`, `/bitacora`, `/cancelar` y `/deuda <placa | póliza | placa anterior | COPO>` (también acepta el dato directo, sin comando).
- Atajos sin barra (evitan la búsqueda doble): `pol 123456` (PÓLIZA), `cop 123456` (COPO), `pta 847eay` (PLACA PTA), `ant scz123` (PLACA ANTERIOR). También funcionan con `/deuda` delante y pegados al dato (`POL123456`).
- Número puro de **3–4 cifras** (ej. `1234`): se resuelve directo como **COPO**.
- Si el dato es **numérico puro de 5–15 cifras** (ej. `18378095`), se busca primero por **PÓLIZA**; si RUAT no devuelve registros, se consulta automáticamente por **COPO**. Si PÓLIZA encuentra resultados o falla por error técnico, no se pide un segundo CAPTCHA.
- `/deuda` es público: **no exige vínculo, rol ni credenciales** y funciona aunque el backend esté apagado.
- La consulta se hace siempre en el portal público de RUAT (`InicioBusquedaVehiculo.jsf`), con CAPTCHA resuelto manualmente (foto escalada 4x; máximo 3 intentos, 5 minutos). El documento sin compresión se envía solo si `BOT_CAPTCHA_SEND_DOCUMENT=1`.
- El backend solo se usa para **escribir** snapshot (`POST /api/bot/sync/deuda`) y bitácora (`POST /api/bot/deuda/registrar-log`), ambas protegidas con `X-Bot-Secret`; nunca se leen datos ni caché desde la BD.

## Modo público offline-first y consultas autenticadas

| Función | Requiere backend | Si el backend está caído |
|---|---|---|
| `/deuda`, texto directo, CAPTCHA, `/cancelar`, `/start`, `/ayuda` | No | Consulta RUAT normal; no se registra snapshot ni bitácora |
| `/estado` | No | Informa backend desconectado y bitácora inactiva |
| `/bitacora` y futuras consultas privadas | Sí | Se bloquean con aviso de servicio inactivo; la autorización siempre la valida el backend en vivo |

- El token se obtiene cifrado del backend (`GET /api/bot/config/token`) y se guarda en un cache local cifrado (`storage/.bot-token-cache`, ignorado por git), de modo que el bot puede arrancar sin backend. Si el administrador borra el token en `/admin/bot`, el cache se elimina.
- En el panel `/admin/bot` y `/admin/bitacora` se muestra **Bitácora activa / inactiva** según la última señal del bot (45 s).

## Requisitos

- Node.js 20+
- Bot creado en @BotFather (`BOT_TOKEN`)
- Playwright (sin descargar Chromium) **o** Chrome/Edge local instalado. El bot resuelve una sola vez `chromium.executablePath()` de Playwright y, si no existe, usa `BOT_CHROME_PATH` → Chrome local → Edge local.

## Configuración

```powershell
cd bot-tupeji
npm install
copy .env.example .env
```

Variables en `.env`:

- `BOT_TOKEN`: respaldo local opcional; el token principal se actualiza cifrado desde `/admin/bot` del backend y el bot lo adopta en caliente cada `TOKEN_POLL_SECONDS` (30 s por defecto, modo polling)
- `BACKEND_URL`: `http://localhost:8001`
- `BOT_API_SECRET`: debe coincidir con `BOT_API_SECRET` de `backend-tupeji/.env`; también deriva la clave del cache local del token
- `BOT_CHROME_PATH` (opcional): ruta absoluta a `chrome.exe` si se quiere forzar un navegador específico
- `BOT_TOKEN_CACHE_PATH` (opcional): ruta del cache cifrado del token; por defecto `storage/.bot-token-cache`
- `BOT_CAPTCHA_SEND_DOCUMENT` (opcional, `0` por defecto): envía además el CAPTCHA como documento sin compresión
- `RUAT_DEUDA_FALLBACK_IP`: IP fija de `ruat.gob.bo` si el DNS local falla

## Ejecutar

```powershell
npm run typecheck
npm run build
npm run dev
```
