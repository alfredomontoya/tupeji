import "dotenv/config";
import { z } from "zod";

const envSchema = z.object({
  // Opcional: el token se obtiene cifrado desde el backend (/api/bot/config/token).
  BOT_TOKEN: z.string().optional().default(""),
  BOT_MODE: z.enum(["polling", "webhook"]).default("polling"),
  TOKEN_POLL_SECONDS: z.coerce.number().int().min(3).max(300).default(30),
  BACKEND_URL: z.string().url().default("http://localhost:8001"),
  BOT_API_SECRET: z.string().min(1, "BOT_API_SECRET es requerido"),
  // Cache local cifrado del token: permite arrancar sin backend.
  BOT_TOKEN_CACHE_PATH: z.string().optional().default(""),
  // Enviar además el CAPTCHA como documento sin compresión (desactivado por defecto).
  BOT_CAPTCHA_SEND_DOCUMENT: z.enum(["0", "1", "true", "false"]).default("0"),
  WEBHOOK_URL: z.string().optional().default(""),
  WEBHOOK_SECRET: z.string().optional().default(""),
  PORT: z.coerce.number().int().positive().default(3002),
  SESSION_TTL_MINUTES: z.coerce.number().int().min(1).max(120).default(20),
  BOT_TRACE: z.string().optional().default("0"),
  // DNS local no resuelve ruat.gob.bo; se usa IP fija como último recurso.
  RUAT_DEUDA_FALLBACK_IP: z.string().optional().default("38.75.210.24"),
});

export const env = envSchema.parse(process.env);
