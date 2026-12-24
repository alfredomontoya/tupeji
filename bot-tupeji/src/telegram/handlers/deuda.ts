import { Bot, InputFile, InlineKeyboard } from "grammy";
import { DEUDA_CRITERIO_LABEL, DEUDA_CRITERIO_MAX_LEN, detectDeudaSelection, isDeudaCriterio, type DeudaCriterio } from "../../search/deudaOptions.js";
import { newEventId, nowIso } from "../../search/offline/util.js";
import { getSession, makeSessionId, setSession, type SearchSession } from "../../search/sessionStore.js";
import { ruatDeudaSessionManager, type DeudaCaptchaChallenge } from "../../services/ruatDeudaSessionManager.js";
import { upscaleCaptchaPng } from "../../services/ruatCaptchaImage.js";
import { isBackendUnavailable, logPublicDeuda, syncDeuda } from "../../services/backendClient.js";
import { escapeHtml, formatDeudaResult } from "../../ui/messages.js";
import { deudaCriterionKeyboard } from "../../ui/keyboards.js";
import { createProgressReporter, type ProgressReporter } from "../progress.js";
import type { MyContext } from "../bot.js";

const USO_DEUDA = [
  "Uso: /deuda <placa | póliza | placa anterior | COPO>",
  "Ejemplos:",
  "  /deuda 847EAY           (PLACA PTA)",
  "  /deuda POL 18378095     (PÓLIZA)",
  "  /deuda ABC123           (PLACA ANTERIOR)",
  "  /deuda COPO 912345      (COPO)",
  "  /deuda                  (elegir criterio)",
].join("\n");

type PersistedState = "saved" | "duplicate" | "error" | "skipped";

function ensureSession(ctx: MyContext): SearchSession {
  const chatId = ctx.chat?.id ?? 0;
  const existing = getSession(chatId);
  if (existing) return existing;
  const session: SearchSession = {
    sessionId: makeSessionId(), chatId, telegramUserId: ctx.from?.id ?? 0,
    query: "", updatedAt: Date.now(), pending: null,
  };
  setSession(session);
  return session;
}

/** Envía la imagen del CAPTCHA público de deuda RUAT escalada 4x sin compresión. */
export function bindRuatDeudaCaptchaFlow(bot: Bot<MyContext>): void {
  ruatDeudaSessionManager.setCaptchaListener(async (challenge: DeudaCaptchaChallenge, retry: boolean) => {
    const caption = (retry ? "❌ El código no fue válido. Respondé solo el nuevo código CAPTCHA:" : "🔐 RUAT requiere verificación manual. Respondé solo el código CAPTCHA de la imagen:")
      + `\nCriterio: <b>${escapeHtml(DEUDA_CRITERIO_LABEL[challenge.criterio])}</b> · <code>${escapeHtml(challenge.identificador)}</code>`
      + `\nIntento ${challenge.attempt}/${challenge.maxAttempts}.`;
    const image = upscaleCaptchaPng(challenge.image, 4);
    await bot.api.sendPhoto(challenge.telegramUserId, new InputFile(image, "captcha.png"), { caption, parse_mode: "HTML" });
    await bot.api.sendDocument(
      challenge.telegramUserId,
      new InputFile(image, "captcha.png"),
      { caption: "📎 Captcha sin compresión (abrilo si la imagen inline no se lee completa)" },
    );
  });
}

/** Comando público: sin vínculo, sin roles y sin credenciales. */
export async function handleDeudaCommand(ctx: MyContext): Promise<void> {
  const tgId = ctx.from?.id;
  if (!tgId) return;
  const text = (ctx.message?.text ?? "").trim();
  const args = text.replace(/^\/deuda(?:@[\w_]+)?/i, "").trim().split(/\s+/).filter(Boolean);
  const selection = detectDeudaSelection(args);
  const session = ensureSession(ctx);
  session.updatedAt = Date.now();
  setSession(session);

  if (selection.kind === "invalid") {
    await ctx.reply(selection.message + "\n\n" + USO_DEUDA);
    return;
  }
  if (selection.kind === "choose") {
    session.pending = { kind: "deuda_identifier", criterio: "PTA" };
    setSession(session);
    await ctx.reply("💰 <b>Consulta de deuda RUAT</b>\nElegí el criterio de búsqueda:", {
      parse_mode: "HTML",
      reply_markup: deudaCriterionKeyboard(session.sessionId),
    });
    return;
  }
  if (selection.kind === "ambiguous") {
    session.pending = null;
    setSession(session);
    await ctx.reply(`🔎 El dato <code>${escapeHtml(selection.identificador)}</code> puede corresponder a PÓLIZA o COPO. Elegí el criterio:`, {
      parse_mode: "HTML",
      reply_markup: deudaCriterionKeyboard(session.sessionId, selection.identificador),
    });
    return;
  }

  await startDeudaQuery(ctx, session, selection.criterio, selection.identificador);
}

async function startDeudaQuery(
  ctx: MyContext,
  session: SearchSession,
  criterio: DeudaCriterio,
  identificador: string,
  progress?: ProgressReporter,
): Promise<void> {
  const tgId = ctx.from?.id;
  if (!tgId) return;
  session.query = identificador;
  session.pending = null;
  session.updatedAt = Date.now();
  setSession(session);

  await progress?.update(`✅ Criterio detectado: ${DEUDA_CRITERIO_LABEL[criterio]}`);
  await progress?.update("🔐 Preparando verificación CAPTCHA en RUAT...");
  try {
    const begin = await ruatDeudaSessionManager.beginQuery(tgId, criterio, identificador);
    if (begin.kind === "pending") {
      await progress?.finish("⏳ Ya hay un CAPTCHA de deuda pendiente");
      await ctx.reply("Ya tenés una verificación CAPTCHA pendiente. Respondé solo el código o usá /cancelar.");
      return;
    }
    // El listener envía la foto del CAPTCHA: se borra el progreso antes para no taparla.
    await progress?.clear();
  } catch (err) {
    console.error("ruat deuda begin error", err);
    await progress?.finish("⚠️ No se pudo abrir la consulta de deuda en RUAT");
    await ctx.reply("No pude iniciar la consulta de deuda en RUAT. Intentá nuevamente en unos minutos.");
  }
}

/** Procesa los callbacks del selector de criterio (dcr / dcs) y cancelación (hcancel). */
export async function handleDeudaCriterionCallback(ctx: MyContext, session: SearchSession, action: string, parts: string[]): Promise<void> {
  if (action === "hcancel") {
    await ctx.answerCallbackQuery({ text: "Consulta cancelada" });
    await ruatDeudaSessionManager.cancelPending(ctx.from?.id);
    session.pending = null;
    setSession(session);
    await ctx.editMessageText("✅ Consulta de deuda cancelada.", { reply_markup: new InlineKeyboard() });
    return;
  }
  if (action === "dcr") {
    const identificador = (parts[1] ?? "").toUpperCase();
    const criterio = (parts[2] ?? "").toUpperCase();
    if (!isDeudaCriterio(criterio) || !/^[A-Z0-9]{3,15}$/.test(identificador) || identificador.length > DEUDA_CRITERIO_MAX_LEN[criterio]) {
      await ctx.answerCallbackQuery({ text: "Dato no válido para el criterio" });
      return;
    }
    await ctx.answerCallbackQuery({ text: `Consultando como ${DEUDA_CRITERIO_LABEL[criterio]}...` });
    const progress = await createProgressReporter(ctx, `🔎 Consultando deuda ${identificador}...`);
    await startDeudaQuery(ctx, session, criterio, identificador, progress);
    return;
  }
  if (action === "dcs") {
    const criterio = (parts[1] ?? "").toUpperCase();
    if (!isDeudaCriterio(criterio)) {
      await ctx.answerCallbackQuery({ text: "Criterio no válido" });
      return;
    }
    session.pending = { kind: "deuda_identifier", criterio };
    setSession(session);
    await ctx.answerCallbackQuery({ text: DEUDA_CRITERIO_LABEL[criterio] });
    await ctx.editMessageText(
      `💰 <b>Consulta de deuda RUAT</b>\nCriterio: <b>${escapeHtml(DEUDA_CRITERIO_LABEL[criterio])}</b>\nEscribí el dato (sin espacios ni guiones):`,
      { parse_mode: "HTML", reply_markup: new InlineKeyboard() },
    );
  }
}

/** Consume el texto posterior a la elección de criterio cuando se usó /deuda sin argumento. */
export async function handleDeudaIdentifierText(ctx: MyContext, session: SearchSession, text: string): Promise<boolean> {
  if (session.pending?.kind !== "deuda_identifier") return false;
  const criterio = session.pending.criterio;
  const identificador = text.trim().toUpperCase().replace(/[-\s]/g, "");
  if (!/^[A-Z0-9]{3,15}$/.test(identificador) || identificador.length > DEUDA_CRITERIO_MAX_LEN[criterio]) {
    await ctx.reply(`El dato para ${DEUDA_CRITERIO_LABEL[criterio]} debe tener entre 3 y ${DEUDA_CRITERIO_MAX_LEN[criterio]} caracteres alfanuméricos, sin espacios ni guiones. Ejemplo: 847EAY`);
    return true;
  }
  await startDeudaQuery(ctx, session, criterio, identificador);
  return true;
}

/** Persiste snapshot y bitácora solo si el backend está online; nunca encola ni lee de BD. */
async function persistPublicResult(
  tgId: number,
  username: string | undefined,
  identificador: string,
  payload: unknown,
  estatus: "ok" | "empty" | "error",
  durationMs: number,
): Promise<PersistedState> {
  let persisted: PersistedState = "skipped";
  if (estatus === "ok") {
    try {
      const response: any = await syncDeuda({
        telegram_user_id: tgId,
        identificador,
        client_event_id: newEventId(),
        fetched_at: nowIso(),
        payload,
      });
      persisted = response?.result === "duplicate" ? "duplicate" : "saved";
    } catch (err) {
      if (!isBackendUnavailable(err)) console.error("sync deuda error", err);
      persisted = "error";
    }
  }
  try {
    await logPublicDeuda({
      telegram_user_id: tgId,
      username,
      identificador,
      estatus,
      duracion_ms: durationMs,
    });
  } catch (err) {
    if (!isBackendUnavailable(err)) console.error("log publico deuda error", err);
  }
  return persisted;
}

/** Procesa la respuesta del CAPTCHA público y entrega la deuda compacta. */
export async function handleRuatDeudaCaptchaReply(ctx: MyContext): Promise<boolean> {
  const tgId = ctx.from?.id;
  const text = (ctx.message?.text ?? "").trim();
  if (!tgId || !text || text.startsWith("/") || !ruatDeudaSessionManager.hasPendingCaptcha(tgId)) return false;

  const session = ctx.chat?.id === undefined ? undefined : getSession(ctx.chat.id);
  const startedAt = session?.updatedAt ?? Date.now();
  const username = ctx.from?.username || undefined;
  const resultado = await ruatDeudaSessionManager.submitCaptcha(tgId, text);

  if (resultado.kind === "success") {
    const deuda = resultado.result;
    const estatus = deuda.filas.length > 0 ? "ok" : "empty";
    const payload = {
      criterio: deuda.criterio,
      identificador: deuda.identificador,
      vehiculo: { ...deuda.identificacion, ...deuda.tecnica },
      deudas: deuda.filas,
      total: deuda.total,
      notas: deuda.notas,
      placa_duplicada: deuda.placa_duplicada,
    };
    const persisted = await persistPublicResult(tgId, username, deuda.identificador, payload, estatus, Date.now() - startedAt);
    const nota = persisted === "saved" || persisted === "duplicate" ? "" : "\n\n<i>Consulta en vivo · sin registro en servidor</i>";
    await ctx.reply(formatDeudaResult(deuda) + nota, { parse_mode: "HTML" });
    return true;
  }
  if (resultado.kind === "empty") {
    await persistPublicResult(tgId, username, session?.query || "-", {}, "empty", Date.now() - startedAt);
    await ctx.reply(resultado.message ?? "No se encontraron registros de deuda.");
    return true;
  }
  if (resultado.kind === "expired" || resultado.kind === "failed") {
    await persistPublicResult(tgId, username, session?.query || "-", {}, "error", Date.now() - startedAt);
    await ctx.reply(resultado.message ?? "No se pudo completar la consulta de deuda en RUAT.");
    return true;
  }
  if ("message" in resultado && resultado.message) {
    await ctx.reply(resultado.message);
  }
  return true;
}
