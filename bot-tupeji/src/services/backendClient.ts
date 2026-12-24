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
