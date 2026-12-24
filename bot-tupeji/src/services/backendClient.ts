import axios, { AxiosError } from "axios";
import { env } from "../config/env.js";

const http = axios.create({
  baseURL: env.BACKEND_URL.replace(/\/$/, ""),
  timeout: 10000,
  headers: {
    "Content-Type": "application/json",
    Accept: "application/json",
    "X-Bot-Secret": env.BOT_API_SECRET,
  },
});

export function isBackendUnavailable(err: unknown): boolean {
  if (err instanceof AxiosError) {
    return !err.response || err.response.status >= 500;
  }
  return false;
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
  token_source: "database" | "env";
  mode: "polling" | "webhook";
}): Promise<void> {
  await http.post("/api/bot/config/heartbeat", input, { timeout: 5000 });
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
