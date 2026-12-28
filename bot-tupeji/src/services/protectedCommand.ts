import {
  BackendUnavailableError,
  fetchAuthStatus,
  type BotAuthStatus,
} from "./backendClient.js";

export type AuthGuardResult =
  | { ok: true; auth: BotAuthStatus }
  | { ok: false; reason: "backend_offline" | "not_linked" | "not_approved" | "forbidden"; message: string };

export type ReplyCapable = {
  reply: (text: string) => Promise<unknown>;
};

const OFFLINE_MESSAGE =
  "⚠️ Servicio inactivo: sin conexión con el backend. "
  + "Esta consulta requiere autenticación y no puede ejecutarse ahora. "
  + "Las consultas públicas de deuda RUAT siguen funcionando en vivo.";

/**
 * Valida que el backend esté activo y que el usuario tenga vínculo/rol aprobado.
 * La decisión siempre la toma el backend en vivo: nunca se cachea autorización.
 */
export async function authorizeBackendCommand(
  telegramUserId: number,
  requiredRole?: string,
): Promise<AuthGuardResult> {
  try {
    const auth = await fetchAuthStatus(telegramUserId);

    if (!auth.linked) {
      return {
        ok: false,
        reason: "not_linked",
        message: "🔒 Esta consulta requiere vincular tu cuenta de Telegram con el backend (/vincular).",
      };
    }
    if (!auth.approved) {
      return {
        ok: false,
        reason: "not_approved",
        message: "⏳ Tu cuenta aún no está aprobada en el backend.",
      };
    }
    if (requiredRole && !auth.roles.includes(requiredRole) && !auth.is_admin) {
      return {
        ok: false,
        reason: "forbidden",
        message: `⛔ No tenés el rol requerido (${requiredRole}) para esta consulta.`,
      };
    }

    return { ok: true, auth };
  } catch (err) {
    if (err instanceof BackendUnavailableError) {
      return { ok: false, reason: "backend_offline", message: OFFLINE_MESSAGE };
    }
    console.error("[bot] error validando autenticación contra el backend", err);
    return { ok: false, reason: "backend_offline", message: OFFLINE_MESSAGE };
  }
}

/** Envuelve un comando autenticado: responde el motivo y aborta si no hay acceso. */
export async function withBackendAuth<T>(
  ctx: ReplyCapable,
  telegramUserId: number,
  requiredRole: string | undefined,
  action: (auth: BotAuthStatus) => Promise<T>,
): Promise<T | undefined> {
  const guard = await authorizeBackendCommand(telegramUserId, requiredRole);
  if (!guard.ok) {
    await ctx.reply(guard.message);
    return undefined;
  }
  return action(guard.auth);
}
