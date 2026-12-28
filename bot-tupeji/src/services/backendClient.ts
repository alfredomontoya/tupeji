import axios, { AxiosError } from "axios";
import { env } from "../config/env.js";
import { backendStatus, BackendUnavailableError } from "./backendStatus.js";

export { BackendUnavailableError, backendStatus } from "./backendStatus.js";

const http = axios.create({
  baseURL: env.BACKEND_URL.replace(/\/$/, ""),
  timeout: 10000,
  headers: {
    "Content-Type": "application/json",
    Accept: "application/json",
    "X-Bot-Secret": env.BOT_API_SECRET,
  },
});

http.interceptors.response.use(
  (response) => {
    backendStatus.recordResponse(true);
    return response;
  },
  (error) => {
    if (isBackendUnavailable(error)) {
      backendStatus.recordResponse(false);
    }
    return Promise.reject(error);
  },
);

export function isBackendUnavailable(err: unknown): boolean {
  if (err instanceof AxiosError) {
    return !err.response || err.response.status >= 500;
  }
  return err instanceof BackendUnavailableError;
}

/** Exige conexión con el backend antes de ejecutar una acción autenticada. */
export async function requireBackend(): Promise<void> {
  await backendStatus.requireOnline();
}

/** Guarda el snapshot de deuda solo si el backend está online (sin encolar). */
export async function syncDeuda(input: {
  telegram_user_id: number;
  identificador: string;
  client_event_id: string;
  fetched_at: string;
  payload: unknown;
}): Promise<unknown> {
  const { data } = await http.post("/api/bot/sync/deuda", input, { timeout: 8000 });
  return data;
}

export type BotTokenConfig = {
  bot_token: string | null;
  source: "database" | "env";
  bot_username: string | null;
  updated_at: string | null;
};

/** Obtiene el BOT_TOKEN cifrado en BD del backend (solo con X-Bot-Secret). */
export async function fetchBotToken(): Promise<BotTokenConfig> {
  const { data } = await http.get<BotTokenConfig>("/api/bot/config/token", { timeout: 5000 });
  return data;
}

/** Informa al backend qué token/modo está usando el bot para mostrarlo en /admin/bot. */
export async function sendBotHeartbeat(input: {
  username?: string | null;
  token_source: "database" | "env" | "cache";
  mode: "polling" | "webhook";
  public_mode?: "offline_first";
  log_enabled?: boolean;
}): Promise<void> {
  await http.post("/api/bot/config/heartbeat", {
    ...input,
    public_mode: input.public_mode ?? "offline_first",
    log_enabled: input.log_enabled ?? true,
  }, { timeout: 5000 });
}

/** Registra la consulta pública de deuda en la bitácora del backend (sin vínculo). */
export async function logPublicDeuda(input: {
  telegram_user_id: number;
  username?: string;
  identificador: string;
  estatus: "ok" | "empty" | "error";
  comando?: string;
  duracion_ms?: number;
}): Promise<unknown> {
  const { data } = await http.post("/api/bot/deuda/registrar-log", input, { timeout: 8000 });
  return data;
}

export type BitacoraFiltro = "hoy" | "mes" | "fecha" | "rango";

export type BitacoraRow = {
  id: number;
  usuario: string | null;
  aplicacion: string;
  dato_consultado: string;
  comando: string | null;
  estatus: string;
  fecha_hora: string | null;
};

/** Consulta la bitácora del backend; exige usuario vinculado con rol admin. */
export async function fetchBitacora(input: {
  telegram_user_id: number;
  usuario?: string;
  filtro?: BitacoraFiltro;
  fecha?: string;
  fecha_fin?: string;
}): Promise<{ total: number; data: BitacoraRow[] }> {
  await requireBackend();
  const { data } = await http.post<{ status: string; total: number; data: BitacoraRow[] }>(
    "/api/bot/bitacora/consultar",
    {
      telegram_user_id: input.telegram_user_id,
      usuario: input.usuario ?? "todos",
      filtro: input.filtro ?? "hoy",
      fecha: input.fecha ?? null,
      fecha_fin: input.fecha_fin ?? null,
    },
    { timeout: 8000 },
  );
  return { total: data.total ?? 0, data: Array.isArray(data.data) ? data.data : [] };
}

export type BotAuthStatus = {
  linked: boolean;
  approved: boolean;
  roles: string[];
  is_admin: boolean;
};

/**
 * Estado de vinculación/aprobación decidido siempre por el backend.
 * Nunca se cachea: si el backend está caído, lanza BackendUnavailableError.
 */
export async function fetchAuthStatus(telegramUserId: number): Promise<BotAuthStatus> {
  await requireBackend();
  const { data } = await http.get<{
    status: string;
    linked?: boolean;
    approved?: boolean;
    roles?: string[];
    is_admin?: boolean;
  }>("/api/bot/auth/status", {
    params: { telegram_user_id: telegramUserId },
    timeout: 5000,
  });

  return {
    linked: Boolean(data.linked),
    approved: Boolean(data.approved),
    roles: Array.isArray(data.roles) ? data.roles : [],
    is_admin: Boolean(data.is_admin),
  };
}
