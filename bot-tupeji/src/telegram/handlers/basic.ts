import { escapeHtml } from "../../ui/messages.js";
import { ruatDeudaSessionManager } from "../../services/ruatDeudaSessionManager.js";
import { getSession, setSession } from "../../search/sessionStore.js";
import { backendStatus } from "../../services/backendStatus.js";
import { fetchBitacora } from "../../services/backendClient.js";
import { withBackendAuth } from "../../services/protectedCommand.js";
import { cancelDeudaBatch } from "./deuda.js";
import type { MyContext } from "../bot.js";

export async function handleStart(ctx: MyContext): Promise<void> {
  const connected = await backendStatus.check();
  await ctx.reply(
    "👋 <b>Bienvenido a TUPEJI · Consulta de Deuda RUAT</b>\n\n"
    + "La consulta de deuda es <b>pública</b>: no necesitás vincular usuario ni credenciales "
    + "y funciona aunque el servidor de registros esté fuera de línea.\n\n"
    + "Uso: <code>/deuda &lt;placa | póliza | placa anterior | COPO&gt;</code>\n"
    + "O escribí directo, sin barra: <code>pta 847EAY</code>, <code>pol 18378095</code>, "
    + "<code>ant SCZ123</code>, <code>cop 912345</code> (o solo el dato).\n\n"
    + "El portal RUAT solicita resolver un CAPTCHA; te envío la imagen y respondés solo el código.\n\n"
    + `Bitácora y servicios autenticados: <b>${connected ? "activos" : "inactivos (sin conexión al backend)"}</b>.`,
    { parse_mode: "HTML" },
  );
}

export async function handleHelp(ctx: MyContext): Promise<void> {
  await ctx.reply(
    "💰 <b>Ayuda · Consulta de deuda RUAT</b>\n\n"
    + "• <code>pta 847EAY</code> o <code>/deuda 847EAY</code> → placa PTA\n"
    + "• <code>pol 18378095</code> o <code>/deuda POL 18378095</code> → póliza\n"
    + "• <code>ant SCZ123</code> o <code>/deuda ABC123</code> → placa anterior\n"
    + "• <code>cop 912345</code> o <code>/deuda COPO 912345</code> → copia de placa\n"
    + "• <code>18378095</code> → póliza; si no hay resultados, COPO\n"
    + "• <code>/deuda</code> → elegir criterio\n"
    + "• <code>/estado</code> → estado de conexión y bitácora\n"
    + "• <code>/bitacora</code> → últimas consultas registradas (requiere admin)\n"
    + "• <code>/cancelar</code> → cancelar CAPTCHA o consulta en curso\n\n"
    + "Respondé únicamente el código del CAPTCHA cuando te lo envíe. Máximo 3 intentos, 5 minutos de validez.",
    { parse_mode: "HTML" },
  );
}

export async function handleEstado(ctx: MyContext): Promise<void> {
  const connected = await backendStatus.check(true);
  const snapshot = backendStatus.snapshot();
  const lastOk = snapshot.lastOkAt
    ? new Date(snapshot.lastOkAt).toLocaleString("es-BO", { timeZone: "America/La_Paz" })
    : "nunca";

  await ctx.reply(
    "📊 <b>Estado del bot</b>\n\n"
    + "• Consultas públicas de deuda RUAT: <b>✅ Activas</b> (funcionan sin backend)\n"
    + `• Backend: <b>${connected ? "✅ Conectado" : "⚠️ Sin conexión"}</b>\n`
    + `• Bitácora y registro: <b>${connected ? "✅ Activa" : "⚠️ Inactiva"}</b>\n`
    + `• Consultas autenticadas: <b>${connected ? "✅ Disponibles" : "⚠️ Inactivas (requieren backend)"}</b>\n\n`
    + `Última conexión correcta: <code>${escapeHtml(lastOk)}</code>`,
    { parse_mode: "HTML" },
  );
}

export async function handleBitacora(ctx: MyContext): Promise<void> {
  const connected = await backendStatus.check();
  if (!connected) {
    await ctx.reply(
      "⚠️ <b>Bitácora inactiva</b>: sin conexión con el backend.\n"
      + "Las consultas públicas de deuda siguen funcionando en vivo, pero no se registran.",
      { parse_mode: "HTML" },
    );
    return;
  }

  const tgId = ctx.from?.id;
  if (!tgId) return;

  await withBackendAuth(ctx, tgId, "admin", async () => {
    let result;
    try {
      result = await fetchBitacora({
        telegram_user_id: tgId,
        usuario: "todos",
        filtro: "hoy",
      });
    } catch (err) {
      if (err instanceof Error && "response" in err) {
        const status = (err as { response?: { status?: number } }).response?.status;
        if (status === 403) {
          await ctx.reply("⛔ Solo administradores pueden consultar la bitácora.");
          return;
        }
      }
      throw err;
    }

    if (!result.data.length) {
      await ctx.reply("📭 No hay consultas registradas hoy.");
      return;
    }

    const lineas = result.data.slice(0, 10).map((row) => {
      const estado = row.estatus === "ok" ? "✅" : row.estatus === "empty" ? "📭" : "❌";
      return `${estado} <code>${escapeHtml(row.dato_consultado)}</code> · `
        + `${escapeHtml(row.aplicacion)} · ${escapeHtml(row.usuario ?? "público")} · `
        + `${escapeHtml(row.fecha_hora ?? "")}`;
    });

    await ctx.reply(
      `📋 <b>Bitácora de hoy</b> (${result.total} registros)\n\n` + lineas.join("\n"),
      { parse_mode: "HTML" },
    );
  });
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
