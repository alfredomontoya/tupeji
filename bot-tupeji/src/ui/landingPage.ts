import { readFile } from "node:fs/promises";
import type { IncomingMessage, ServerResponse } from "node:http";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { env } from "../config/env.js";
import { backendStatus } from "../services/backendStatus.js";
import { escapeHtml } from "./messages.js";

export type BotRuntimeState = {
  mode: "polling" | "webhook";
  isRunning: boolean;
  username: string | null;
  tokenSource: "database" | "env" | "cache" | null;
  startedAt: number;
};

export type BotStatusPayload = {
  service: "ok";
  mode: "polling" | "webhook";
  bot: {
    state: "running" | "starting" | "no_token";
    username: string | null;
    token_source: "database" | "env" | "cache" | null;
  };
  backend: {
    state: "online" | "offline" | "unknown";
    last_ok_at: string | null;
  };
  public_queries: "active";
  bitacora: "active" | "inactive";
  uptime_seconds: number;
  server_time: string;
  config: {
    port: number;
    token_poll_seconds: number;
    session_ttl_minutes: number;
    backend_host: string;
    webhook_configured: boolean;
  };
};

const FAVICON_FILES: Record<string, string> = {
  "favicon.ico": "image/x-icon",
  "favicon-16x16.png": "image/png",
  "favicon-32x32.png": "image/png",
  "apple-touch-icon.png": "image/png",
  "android-chrome-192x192.png": "image/png",
  "android-chrome-512x512.png": "image/png",
  "site.webmanifest": "application/manifest+json",
};

const PUBLIC_DIR = path.join(path.dirname(fileURLToPath(import.meta.url)), "..", "..", "public");

const TIME_ZONE = "America/La_Paz";

function formatTime(timestamp: number): string {
  return new Date(timestamp).toLocaleString("es-BO", {
    timeZone: TIME_ZONE,
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
  });
}

function backendHost(): string {
  try {
    const url = new URL(env.BACKEND_URL);
    return url.host;
  } catch {
    return "No configurado";
  }
}

export async function buildBotStatus(runtime: BotRuntimeState): Promise<BotStatusPayload> {
  await backendStatus.check();
  const snapshot = backendStatus.snapshot();
  const backendOnline = snapshot.state === "online";
  const botState = runtime.isRunning || (runtime.mode === "webhook" && runtime.username)
    ? "running"
    : (runtime.username || runtime.tokenSource ? "starting" : "no_token");

  return {
    service: "ok",
    mode: runtime.mode,
    bot: {
      state: botState,
      username: runtime.username,
      token_source: runtime.tokenSource,
    },
    backend: {
      state: snapshot.state,
      last_ok_at: snapshot.lastOkAt ? formatTime(snapshot.lastOkAt) : null,
    },
    public_queries: "active",
    bitacora: backendOnline ? "active" : "inactive",
    uptime_seconds: Math.floor((Date.now() - runtime.startedAt) / 1000),
    server_time: formatTime(Date.now()),
    config: {
      port: env.PORT,
      token_poll_seconds: env.TOKEN_POLL_SECONDS,
      session_ttl_minutes: env.SESSION_TTL_MINUTES,
      backend_host: backendHost(),
      webhook_configured: Boolean(env.WEBHOOK_URL),
    },
  };
}

function badge(id: string, tone: "success" | "warning" | "neutral" | "danger", label: string): string {
  return `<span id="${id}" class="badge badge-${tone}">${escapeHtml(label)}</span>`;
}

function statusCard(title: string, icon: string, badgeHtml: string, detail: string): string {
  return `<div class="card stat-card">
    <div class="stat-label">${icon} ${escapeHtml(title)}</div>
    <div class="stat-value">${badgeHtml}</div>
    <p class="stat-detail">${detail}</p>
  </div>`;
}

const COMMANDS: ReadonlyArray<{ command: string; description: string }> = [
  { command: "/start", description: "Bienvenida y resumen de uso público" },
  { command: "/ayuda", description: "Criterios, atajos y reglas del CAPTCHA" },
  { command: "/deuda &lt;dato&gt;", description: "Consulta de deuda RUAT en vivo (pública)" },
  { command: "/estado", description: "Estado del bot y conexión con el backend" },
  { command: "/bitacora", description: "Últimas consultas (requiere rol admin)" },
  { command: "/cancelar", description: "Cancela el CAPTCHA o la consulta en curso" },
];

const CRITERIA: ReadonlyArray<{ key: string; label: string; example: string; detail: string }> = [
  { key: "PTA", label: "Placa PTA", example: "847EAY", detail: "Placa actual (atajo: pta)" },
  { key: "POL", label: "Póliza", example: "18378095", detail: "Número de póliza (atajo: pol)" },
  { key: "PANT", label: "Placa anterior", example: "ABC123", detail: "Antes del reemplaque (atajo: ant)" },
  { key: "COPO", label: "COPO", example: "912345", detail: "Copia de placa (atajo: cop)" },
];

export function renderLandingPage(status: BotStatusPayload): string {
  const botLabel = status.bot.state === "running"
    ? (status.bot.username ? `@${status.bot.username}` : "Activo")
    : status.bot.state === "starting" ? "Iniciando" : "Sin token";
  const botTone = status.bot.state === "running" ? "success" : status.bot.state === "starting" ? "warning" : "danger";
  const backendLabel = status.backend.state === "online"
    ? "Conectado"
    : status.backend.state === "offline" ? "Sin conexión" : "Verificando";
  const backendTone = status.backend.state === "online" ? "success" : status.backend.state === "offline" ? "warning" : "neutral";
  const bitacoraLabel = status.bitacora === "active" ? "Activa" : "Inactiva";
  const bitacoraTone = status.bitacora === "active" ? "success" : "warning";
  const telegramLink = status.bot.username
    ? `<a class="btn btn-primary" href="https://t.me/${encodeURIComponent(status.bot.username)}" target="_blank" rel="noopener noreferrer">Abrir bot en Telegram ↗</a>`
    : `<span class="btn btn-disabled">Configura BOT_TOKEN en /admin/bot</span>`;

  const commandRows = COMMANDS.map((item) => `<tr><td data-label="Comando"><code>${item.command}</code></td><td data-label="Descripción">${item.description}</td></tr>`).join("");
  const criteriaRows = CRITERIA.map((item) => `<tr><td data-label="Criterio"><span class="badge badge-criterio">${item.key}</span></td><td data-label="Nombre">${item.label}</td><td data-label="Ejemplo"><code>${item.example}</code></td><td data-label="Uso">${item.detail}</td></tr>`).join("");

  return `<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#20283b">
  <title>Tupeji · Bot de Telegram</title>
  <link rel="icon" href="/favicon_io/favicon.ico" sizes="any">
  <link rel="icon" type="image/png" sizes="16x16" href="/favicon_io/favicon-16x16.png">
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon_io/favicon-32x32.png">
  <link rel="apple-touch-icon" sizes="180x180" href="/favicon_io/apple-touch-icon.png">
  <link rel="manifest" href="/favicon_io/site.webmanifest">
  <script>
    (() => {
      let stored = null;
      try { stored = localStorage.getItem('tupeji.bot.theme'); } catch (_) { stored = null; }
      document.documentElement.dataset.theme = stored === 'light' || stored === 'dark'
        ? stored
        : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    })();
  </script>
  <style>
    :root{--slate-50:#f8fafc;--slate-100:#f1f5f9;--slate-200:#e2e8f0;--slate-300:#cbd5e1;--slate-500:#64748b;--slate-600:#475569;--slate-700:#334155;--slate-900:#0f172a;--white:#fff;--accent:#2563eb;--radius:.75rem}
    html[data-theme="dark"]{--slate-50:#111b2b;--slate-100:#0b1220;--slate-200:#223047;--slate-300:#33445e;--slate-500:#94a3b8;--slate-600:#cbd5e1;--slate-700:#e2e8f0;--slate-900:#f8fafc;--white:#151f31;--accent:#60a5fa}
    *,*::before,*::after{box-sizing:border-box}
    body{margin:0;min-height:100vh;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;line-height:1.5;color:var(--slate-900);background:radial-gradient(1200px 500px at 100% 0%,#e0e7ff 0%,transparent 60%),linear-gradient(180deg,#eef2f7 0%,var(--slate-100) 100%)}
    html[data-theme="dark"] body{background:radial-gradient(1200px 500px at 100% 0%,rgba(37,99,235,.18) 0%,transparent 60%),linear-gradient(180deg,#0b1220 0%,#0f172a 100%)}
    a{color:inherit;text-decoration:none}code{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:.9em;background:var(--slate-100);border:1px solid var(--slate-200);border-radius:.25rem;padding:.1rem .35rem}
    .wrap{max-width:72rem;margin:0 auto;padding:1.5rem 1.25rem 3rem}
    .topbar{display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-bottom:1.5rem}
    .brand{display:flex;align-items:center;gap:.8rem}
    .brand img{width:3rem;height:3rem;border-radius:.75rem;background:#fff;box-shadow:0 4px 14px rgba(0,0,0,.25)}
    .brand h1{font-size:1.35rem;margin:0;letter-spacing:-.02em}
    .brand p{margin:0;font-size:.8rem;color:var(--slate-600)}
    .top-actions{display:flex;align-items:center;gap:.5rem}
    .theme-switch{display:inline-flex;align-items:center;justify-content:center;width:2.35rem;height:2.35rem;padding:0;border:1px solid var(--slate-200);border-radius:.55rem;background:var(--white);color:var(--slate-700);cursor:pointer}
    .theme-switch:hover{border-color:var(--accent)}.theme-switch svg{width:1.05rem;height:1.05rem}
    .theme-switch .icon-sun{display:none}html[data-theme="dark"] .theme-switch .icon-sun{display:block}html[data-theme="dark"] .theme-switch .icon-moon{display:none}
    .hero{background:var(--white);border:1px solid var(--slate-200);border-radius:1rem;padding:1.5rem;margin-bottom:1.25rem;box-shadow:0 2px 12px rgba(15,23,42,.05)}
    .hero h2{font-size:1.6rem;margin:0 0 .4rem;letter-spacing:-.02em}
    .hero p{margin:0 0 1rem;color:var(--slate-600);max-width:52rem;font-size:.925rem}
    .hero-actions{display:flex;align-items:center;gap:.75rem;flex-wrap:wrap}
    .btn{display:inline-flex;align-items:center;gap:.4rem;padding:.55rem 1rem;border-radius:.5rem;font-size:.875rem;font-weight:600;border:1px solid transparent}
    .btn-primary{background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff}
    .btn-ghost{background:var(--white);border-color:var(--slate-300);color:var(--slate-700)}
    .btn-disabled{background:var(--slate-100);color:var(--slate-500);border-color:var(--slate-200)}
    .badge{display:inline-flex;align-items:center;padding:.2rem .65rem;border-radius:999px;font-size:.75rem;font-weight:700;white-space:nowrap}
    .badge-success{background:#dcfce7;color:#166534}.badge-warning{background:#fef3c7;color:#92400e}.badge-danger{background:#fee2e2;color:#991b1b}.badge-neutral{background:var(--slate-100);color:var(--slate-700)}
    html[data-theme="dark"] .badge-success{background:#082a21;color:#6ee7b7}html[data-theme="dark"] .badge-warning{background:#2c1f08;color:#fcd34d}html[data-theme="dark"] .badge-danger{background:#2e1218;color:#fca5a5}
    .badge-criterio{background:#e0e7ff;color:#3730a3}html[data-theme="dark"] .badge-criterio{background:#2e1f5e;color:#c4b5fd}
    .section-title{font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--slate-600);margin:1.5rem 0 .75rem}
    .stat-grid{display:grid;gap:.85rem;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))}
    .card{background:var(--white);border:1px solid var(--slate-200);border-radius:var(--radius);padding:1rem 1.15rem;box-shadow:0 1px 3px rgba(15,23,42,.04)}
    .stat-label{font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--slate-500)}
    .stat-value{margin-top:.5rem}
    .stat-detail{margin:.5rem 0 0;font-size:.78rem;color:var(--slate-600)}
    .table-card{overflow:hidden;padding:0}
    .responsive-table{width:100%;border-collapse:collapse;font-size:.875rem}
    .responsive-table thead th{background:var(--slate-50);color:var(--slate-600);font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;text-align:left;padding:.75rem 1rem;border-bottom:1px solid var(--slate-200)}
    .responsive-table tbody td{padding:.7rem 1rem;border-top:1px solid var(--slate-200)}
    .grid-2{display:grid;gap:1.25rem;grid-template-columns:repeat(auto-fit,minmax(320px,1fr))}
    .list{margin:0;padding:0;list-style:none;font-size:.875rem}
    .list li{padding:.45rem 0;border-top:1px solid var(--slate-200)}.list li:first-child{border-top:0}
    .footer{margin-top:2rem;font-size:.78rem;color:var(--slate-500);display:flex;justify-content:space-between;gap:.75rem;flex-wrap:wrap}
    @media (max-width:639px){
      .responsive-table,.responsive-table tbody,.responsive-table tr,.responsive-table td{display:block;width:100%}
      .responsive-table thead{display:none}.responsive-table tbody{padding:.6rem;display:grid;gap:.6rem}
      .responsive-table tbody tr{border:1px solid var(--slate-200);border-radius:.5rem;overflow:hidden}
      .responsive-table tbody td{border-top:1px solid var(--slate-100);display:flex;justify-content:space-between;gap:1rem;text-align:right}
      .responsive-table tbody td:first-child{border-top:0;background:var(--slate-50)}
      .responsive-table tbody td::before{content:attr(data-label);font-size:.68rem;font-weight:700;text-transform:uppercase;color:var(--slate-500);text-align:left}
    }
  </style>
</head>
<body>
  <div class="wrap">
    <header class="topbar">
      <div class="brand">
        <img src="/favicon_io/android-chrome-192x192.png" alt="Tupeji" width="48" height="48">
        <div><h1>Tupeji · Bot de Telegram</h1><p>Consulta pública de deuda RUAT en vivo</p></div>
      </div>
      <div class="top-actions">
        <span class="badge badge-neutral" id="mode-badge">Modo ${escapeHtml(status.mode)}</span>
        <button type="button" class="theme-switch" data-theme-switch aria-label="Cambiar a tema oscuro" title="Cambiar a tema oscuro">
          <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"></path></svg>
          <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"></path></svg>
        </button>
      </div>
    </header>

    <section class="hero">
      <h2>Servicio activo del bot TUPEJI</h2>
      <p>Consulta de deuda vehicular directamente en el portal público de RUAT, sin credenciales ni vínculo previo. El bot funciona en modo <strong>offline-first</strong>: las consultas públicas siguen operando incluso si el backend de registros está fuera de línea.</p>
      <div class="hero-actions">
        ${telegramLink}
        <a class="btn btn-ghost" href="/health">Healthcheck (/health)</a>
        <a class="btn btn-ghost" href="/status">Estado JSON (/status)</a>
      </div>
    </section>

    <h3 class="section-title">Estado en vivo</h3>
    <div class="stat-grid">
      ${statusCard("Servicio HTTP", "🟢", badge("badge-service", "success", "En línea"), `Puerto ${status.config.port} · actualizado automáticamente`)}
      ${statusCard("Bot de Telegram", "🤖", badge("badge-bot", botTone, botLabel), `Token: ${escapeHtml(status.bot.token_source ?? "sin fuente")}`)}
      ${statusCard("Backend de registros", "🔌", badge("badge-backend", backendTone, backendLabel), `Host: ${escapeHtml(status.config.backend_host)}`)}
      ${statusCard("Consultas públicas RUAT", "💰", badge("badge-public", "success", "Activas"), "Independientes del backend")}
      ${statusCard("Bitácora y registro", "📋", badge("badge-bitacora", bitacoraTone, bitacoraLabel), "Requiere conexión con el backend")}
    </div>
    <p class="footer" id="status-meta"><span> Última conexión correcta: <strong id="last-ok">${escapeHtml(status.backend.last_ok_at ?? "nunca")}</strong></span><span> Hora servidor: <strong id="server-time">${escapeHtml(status.server_time)}</strong> · Activo: <strong id="uptime">${status.uptime_seconds}s</strong></span></p>

    <h3 class="section-title">Comandos del bot</h3>
    <div class="card table-card">
      <table class="responsive-table">
        <thead><tr><th>Comando</th><th>Descripción</th></tr></thead>
        <tbody>${commandRows}</tbody>
      </table>
    </div>

    <h3 class="section-title">Métodos de consulta · Criterios RUAT</h3>
    <div class="card table-card">
      <table class="responsive-table">
        <thead><tr><th>Criterio</th><th>Nombre</th><th>Ejemplo</th><th>Uso</th></tr></thead>
        <tbody>${criteriaRows}</tbody>
      </table>
    </div>

    <div class="grid-2">
      <div>
        <h3 class="section-title">Atajos y reglas</h3>
        <div class="card">
          <ul class="list">
            <li>Escribí el dato directo sin comando: <code>pta 847EAY</code>, <code>pol 18378095</code>, <code>ant ABC123</code>, <code>cop 912345</code>.</li>
            <li>Prefijos pegados al dato: <code>POL18378095</code>, <code>PTA847EAY</code>, <code>COP912345</code>.</li>
            <li>3–4 cifras → <strong>COPO</strong> directo; 5–15 cifras → <strong>PÓLIZA</strong> y, si no hay registros, <strong>COPO</strong> automático.</li>
            <li>RUAT envía un CAPTCHA: respondé solo el código (3 intentos, 5 minutos).</li>
          </ul>
        </div>
      </div>
      <div>
        <h3 class="section-title">Endpoints y configuración</h3>
        <div class="card">
          <ul class="list">
            <li><code>GET /</code> · esta página de estado</li>
            <li><code>GET /status</code> · estado JSON para refresco automático</li>
            <li><code>GET /health</code> · healthcheck para Render</li>
            <li><code>POST /</code> · webhook de Telegram ${status.mode === "webhook" ? "(activo)" : "(solo en modo webhook)"}</li>
            <li>Modo: <strong>${escapeHtml(status.mode)}</strong> · Token poll: <strong>${status.config.token_poll_seconds}s</strong> · Sesión: <strong>${status.config.session_ttl_minutes} min</strong></li>
            <li>Webhook URL: <strong>${status.config.webhook_configured ? "configurada" : "no configurada"}</strong></li>
          </ul>
        </div>
      </div>
    </div>

    <footer class="footer"><span>Tupeji · Panel de estado del bot</span><span>Datos de estado sin credenciales ni información de usuarios</span></footer>
  </div>
  <script>
    (() => {
      const label = (theme) => theme === 'dark' ? 'Cambiar a tema claro' : 'Cambiar a tema oscuro';
      const apply = (theme) => {
        document.documentElement.dataset.theme = theme;
        document.querySelectorAll('[data-theme-switch]').forEach((b) => {
          b.setAttribute('aria-label', label(theme));
          b.setAttribute('title', label(theme));
          b.setAttribute('aria-pressed', String(theme === 'dark'));
        });
      };
      apply(document.documentElement.dataset.theme || 'light');
      document.querySelectorAll('[data-theme-switch]').forEach((b) => {
        b.addEventListener('click', () => {
          const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
          apply(next);
          try { localStorage.setItem('tupeji.bot.theme', next); } catch (_) {}
        });
      });
      if (window.matchMedia) {
        const media = window.matchMedia('(prefers-color-scheme: dark)');
        let stored = null;
        try { stored = localStorage.getItem('tupeji.bot.theme'); } catch (_) {}
        if (!stored) {
          const onChange = (e) => apply(e.matches ? 'dark' : 'light');
          if (media.addEventListener) media.addEventListener('change', onChange);
          else if (media.addListener) media.addListener(onChange);
        }
      }

      const setBadge = (id, tone, text) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.className = 'badge badge-' + tone;
        el.textContent = text;
      };

      const refresh = async () => {
        try {
          const response = await fetch('/status', { headers: { Accept: 'application/json' }, cache: 'no-store' });
          if (!response.ok) return;
          const data = await response.json();
          setBadge('badge-service', 'success', 'En línea');
          const botTone = data.bot.state === 'running' ? 'success' : data.bot.state === 'starting' ? 'warning' : 'danger';
          const botLabel = data.bot.state === 'running' ? (data.bot.username ? '@' + data.bot.username : 'Activo') : data.bot.state === 'starting' ? 'Iniciando' : 'Sin token';
          setBadge('badge-bot', botTone, botLabel);
          const backendTone = data.backend.state === 'online' ? 'success' : data.backend.state === 'offline' ? 'warning' : 'neutral';
          const backendLabel = data.backend.state === 'online' ? 'Conectado' : data.backend.state === 'offline' ? 'Sin conexión' : 'Verificando';
          setBadge('badge-backend', backendTone, backendLabel);
          setBadge('badge-public', 'success', 'Activas');
          const bitacoraActive = data.bitacora === 'active';
          setBadge('badge-bitacora', bitacoraActive ? 'success' : 'warning', bitacoraActive ? 'Activa' : 'Inactiva');
          const setText = (id, value) => {
            const el = document.getElementById(id);
            if (el) el.textContent = value;
          };
          setText('last-ok', data.backend.last_ok_at || 'nunca');
          setText('server-time', data.server_time);
          setText('uptime', data.uptime_seconds + 's');
        } catch (_) {
          setBadge('badge-service', 'warning', 'Reintentando');
        }
      };

      setInterval(() => { void refresh(); }, 20000);
    })();
  </script>
</body>
</html>`;
}

export async function handleLandingRequest(
  req: IncomingMessage,
  res: ServerResponse,
  runtime: BotRuntimeState,
): Promise<boolean> {
  const url = new URL(req.url ?? "/", "http://localhost");
  const pathname = url.pathname;

  if (req.method === "GET" && (pathname === "/" || pathname === "/index.html")) {
    const status = await buildBotStatus(runtime);
    res.writeHead(200, {
      "content-type": "text/html; charset=utf-8",
      "cache-control": "no-store",
    });
    res.end(renderLandingPage(status));
    return true;
  }

  if (req.method === "GET" && pathname === "/status") {
    const status = await buildBotStatus(runtime);
    res.writeHead(200, {
      "content-type": "application/json; charset=utf-8",
      "cache-control": "no-store",
    });
    res.end(JSON.stringify(status));
    return true;
  }

  if (req.method === "GET" && pathname.startsWith("/favicon_io/")) {
    const filename = pathname.slice("/favicon_io/".length);
    const contentType = FAVICON_FILES[filename];
    if (contentType) {
      try {
        const content = await readFile(path.join(PUBLIC_DIR, "favicon_io", filename));
        res.writeHead(200, {
          "content-type": contentType,
          "cache-control": "public, max-age=3600",
        });
        res.end(content);
      } catch {
        res.writeHead(404).end();
      }
      return true;
    }
  }

  return false;
}
