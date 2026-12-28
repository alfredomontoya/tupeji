import { createCipheriv, createDecipheriv, randomBytes, scryptSync } from "node:crypto";
import { existsSync, mkdirSync, readFileSync, renameSync, unlinkSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { env } from "../config/env.js";

const FORMAT_PREFIX = "v1";
const SALT = "tupeji-bot-token-cache-v1";
const DEFAULT_PATH = fileURLToPath(new URL("../../storage/.bot-token-cache", import.meta.url));

export const tokenCachePath = env.BOT_TOKEN_CACHE_PATH.trim() || DEFAULT_PATH;

function deriveKey(): Buffer {
  return scryptSync(env.BOT_API_SECRET, SALT, 32);
}

/** Lee el token cacheado localmente; devuelve null si no existe o no se puede descifrar. */
export function readCachedToken(): string | null {
  try {
    if (!existsSync(tokenCachePath)) return null;
    const raw = readFileSync(tokenCachePath, "utf8").trim();
    const parts = raw.split(":");
    if (parts.length !== 4 || parts[0] !== FORMAT_PREFIX) return null;

    const iv = Buffer.from(parts[1], "hex");
    const tag = Buffer.from(parts[2], "hex");
    const cipher = Buffer.from(parts[3], "hex");

    const decipher = createDecipheriv("aes-256-gcm", deriveKey(), iv);
    decipher.setAuthTag(tag);
    return Buffer.concat([decipher.update(cipher), decipher.final()]).toString("utf8") || null;
  } catch {
    return null;
  }
}

/** Guarda el token cifrado en disco para permitir el arranque sin backend. */
export function writeCachedToken(token: string): void {
  const clean = token.trim();
  if (!clean) {
    clearCachedToken();
    return;
  }

  try {
    const iv = randomBytes(12);
    const cipher = createCipheriv("aes-256-gcm", deriveKey(), iv);
    const encrypted = Buffer.concat([cipher.update(clean, "utf8"), cipher.final()]);
    const tag = cipher.getAuthTag();
    const payload = [FORMAT_PREFIX, iv.toString("hex"), tag.toString("hex"), encrypted.toString("hex")].join(":");

    mkdirSync(dirname(tokenCachePath), { recursive: true });
    const tempPath = `${tokenCachePath}.${process.pid}.tmp`;
    writeFileSync(tempPath, payload, { mode: 0o600 });
    renameSync(tempPath, tokenCachePath);
  } catch (err) {
    console.error("[bot] no se pudo guardar el token en cache local", err);
  }
}

/** Borra el token cacheado (por ejemplo, si el admin lo eliminó del backend). */
export function clearCachedToken(): void {
  try {
    if (existsSync(tokenCachePath)) unlinkSync(tokenCachePath);
  } catch (err) {
    console.error("[bot] no se pudo borrar el token en cache local", err);
  }
}
