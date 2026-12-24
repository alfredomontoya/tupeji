import { ruatDeudaSessionManager } from "../../services/ruatDeudaSessionManager.js";
import { getSession, setSession } from "../../search/sessionStore.js";
import { cancelDeudaBatch } from "./deuda.js";
import type { MyContext } from "../bot.js";

export async function handleStart(ctx: MyContext): Promise<void> {
  await ctx.reply(
    "👋 <b>Bienvenido a TUPEJI · Consulta de Deuda RUAT</b>\n\n"
    + "La consulta de deuda es <b>pública</b>: no necesitás vincular usuario ni credenciales.\n\n"
    + "Uso: <code>/deuda &lt;placa | póliza | placa anterior | COPO&gt;</code>\n"
    + "Ejemplo: <code>/deuda 847EAY</code>\n\n"
    + "El portal RUAT solicita resolver un CAPTCHA; te envío la imagen y respondés solo el código.",
    { parse_mode: "HTML" },
  );
}

export async function handleHelp(ctx: MyContext): Promise<void> {
  await ctx.reply(
    "💰 <b>Ayuda · Consulta de deuda RUAT</b>\n\n"
    + "• <code>/deuda 847EAY</code> → placa PTA\n"
    + "• <code>/deuda POL 18378095</code> → póliza\n"
    + "• <code>/deuda ABC123</code> → placa anterior\n"
    + "• <code>/deuda COPO 912345</code> → copia de placa\n"
    + "• <code>/deuda 123456789</code> → póliza y COPO\n"
    + "• <code>/deuda</code> → elegir criterio\n"
    + "• <code>/cancelar</code> → cancelar CAPTCHA o consulta doble\n\n"
    + "Respondé únicamente el código del CAPTCHA cuando te lo envíe. Máximo 3 intentos, 5 minutos de validez.",
    { parse_mode: "HTML" },
  );
}

export async function handleCancel(ctx: MyContext): Promise<void> {
  const tgId = ctx.from?.id;

  if (tgId) {
    // Elimina el estado de la secuencia PÓLIZA + COPO.
    cancelDeudaBatch(tgId);
  }

  const cancelled = tgId
    ? await ruatDeudaSessionManager.cancelPending(tgId)
    : false;

  if (ctx.chat) {
    const session = getSession(ctx.chat.id);

    if (session) {
      session.pending = null;
      setSession(session);
    }
  }

  await ctx.reply(
    cancelled
      ? "✅ Consulta de deuda cancelada."
      : "No hay una consulta de deuda pendiente para cancelar.",
  );
}