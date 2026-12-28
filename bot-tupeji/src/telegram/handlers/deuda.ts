import { Bot, InputFile, InlineKeyboard } from "grammy";
import {
  DEUDA_CRITERIO_LABEL,
  DEUDA_CRITERIO_MAX_LEN,
  detectDeudaSelection,
  isDeudaCriterio,
  type DeudaCriterio,
  type DeudaSelection,
} from "../../search/deudaOptions.js";
import { newEventId, nowIso } from "../../search/offline/util.js";
import {
  getSession,
  makeSessionId,
  setSession,
  type SearchSession,
} from "../../search/sessionStore.js";
import {
  ruatDeudaSessionManager,
  type DeudaCaptchaChallenge,
} from "../../services/ruatDeudaSessionManager.js";
import { upscaleCaptchaPng } from "../../services/ruatCaptchaImage.js";
import {
  isBackendUnavailable,
  logPublicDeuda,
  syncDeuda,
} from "../../services/backendClient.js";
import { backendStatus } from "../../services/backendStatus.js";
import { env } from "../../config/env.js";
import { escapeHtml, formatDeudaResult } from "../../ui/messages.js";
import { deudaCriterionKeyboard } from "../../ui/keyboards.js";
import {
  createProgressReporter,
  type ProgressReporter,
} from "../progress.js";
import type { MyContext } from "../bot.js";

const USO_DEUDA = [
  "Uso: /deuda <placa | póliza | placa anterior | COPO>",
  "También podés escribir el dato directo, sin barra:",
  "  pta 847EAY      (PLACA PTA)",
  "  pol 18378095    (PÓLIZA)",
  "  ant SCZ123      (PLACA ANTERIOR)",
  "  cop 912345      (COPO)",
  "  847EAY          (PLACA PTA)",
  "  1234            (COPO directo, 3–4 cifras)",
  "  18378095        (PÓLIZA → si no hay resultados, COPO)",
  "  /deuda          (elegir criterio)",
].join("\n");

type PersistedState = "saved" | "duplicate" | "offline" | "error" | "skipped";

type DeudaBatch = {
  telegramUserId: number;
  identificador: string;
  criterios: DeudaCriterio[];
  index: number;
  resultados: string[];
  startedAt: number;
  username?: string;
};

const deudaBatches = new Map<number, DeudaBatch>();

export function ensureSession(ctx: MyContext): SearchSession {
  const chatId = ctx.chat?.id ?? 0;
  const existing = getSession(chatId);
  if (existing) return existing;

  const session: SearchSession = {
    sessionId: makeSessionId(),
    chatId,
    telegramUserId: ctx.from?.id ?? 0,
    query: "",
    updatedAt: Date.now(),
    pending: null,
  };

  setSession(session);
  return session;
}

/**
 * Envía la imagen del CAPTCHA público de deuda RUAT escalada 4x
 * y una copia sin compresión.
 */
export function bindRuatDeudaCaptchaFlow(bot: Bot<MyContext>): void {
  ruatDeudaSessionManager.setCaptchaListener(
    async (challenge: DeudaCaptchaChallenge, retry: boolean) => {
      const caption = (
        retry
          ? "❌ El código no fue válido. Respondé solo el nuevo código CAPTCHA:"
          : "🔐 RUAT requiere verificación manual. Respondé solo el código CAPTCHA de la imagen:"
      )
        + `\nCriterio: <b>${escapeHtml(DEUDA_CRITERIO_LABEL[challenge.criterio])}</b>`
        + ` · <code>${escapeHtml(challenge.identificador)}</code>`
        + `\nIntento ${challenge.attempt}/${challenge.maxAttempts}.`;

      const image = upscaleCaptchaPng(challenge.image, 4);

      await bot.api.sendPhoto(
        challenge.telegramUserId,
        new InputFile(image, "captcha.png"),
        { caption, parse_mode: "HTML" },
      );

      if (env.BOT_CAPTCHA_SEND_DOCUMENT === "1" || env.BOT_CAPTCHA_SEND_DOCUMENT === "true") {
        await bot.api.sendDocument(
          challenge.telegramUserId,
          new InputFile(image, "captcha.png"),
          {
            caption: "📎 Captcha sin compresión (abrilo si la imagen inline no se lee completa)",
          },
        );
      }
    },
  );
}

/**
 * Inicia una consulta individual.
 * Devuelve true si RUAT aceptó iniciar el proceso CAPTCHA.
 */
async function startDeudaQuery(
  ctx: MyContext,
  session: SearchSession,
  criterio: DeudaCriterio,
  identificador: string,
  progress?: ProgressReporter,
): Promise<boolean> {
  const tgId = ctx.from?.id;
  if (!tgId) return false;

  session.query = identificador;
  session.pending = null;
  session.updatedAt = Date.now();
  setSession(session);

  await progress?.update(`✅ Criterio detectado: ${DEUDA_CRITERIO_LABEL[criterio]}`);
  await progress?.update("🔐 Preparando verificación CAPTCHA en RUAT...");

  try {
    const begin = await ruatDeudaSessionManager.beginQuery(
      tgId,
      criterio,
      identificador,
    );

    if (begin.kind === "pending") {
      await progress?.finish("⏳ Ya hay un CAPTCHA de deuda pendiente");
      await ctx.reply(
        "Ya tenés una verificación CAPTCHA pendiente. Respondé solo el código o usá /cancelar.",
      );
      return false;
    }

    // El listener envía la foto del CAPTCHA. Se borra el progreso para no taparla.
    await progress?.clear();
    return true;
  } catch (err) {
    console.error("ruat deuda begin error", err);
    const motivo = (err instanceof Error ? err.message : String(err))
      .replace(/\s+/g, " ")
      .slice(0, 220);
    await progress?.finish("⚠️ No se pudo abrir la consulta de deuda en RUAT");
    await ctx.reply(
      `No pude iniciar la consulta de deuda en RUAT (${motivo}). Intentá nuevamente en unos minutos.`,
    );
    return false;
  }
}

/**
 * Inicia el siguiente criterio de una consulta numérica ambigua.
 *
 * El administrador RUAT mantiene una sola sesión CAPTCHA pendiente.
 * Por eso esta función se ejecuta únicamente después de que submitCaptcha()
 * haya terminado y el administrador haya cerrado la sesión anterior.
 * PÓLIZA tiene prioridad: COPO solo se consulta si PÓLIZA no encontró registros.
 */
async function startNextBatchQuery(
  ctx: MyContext,
  batch: DeudaBatch,
): Promise<void> {
  const session = ensureSession(ctx);

  while (batch.index < batch.criterios.length) {
    const criterio = batch.criterios[batch.index];
    const esFallbackCopo = criterio === "COPO" && batch.index > 0 && batch.criterios[batch.index - 1] === "POL";

    session.query = batch.identificador;
    session.pending = null;
    session.updatedAt = Date.now();
    setSession(session);

    try {
      await ctx.reply(
        esFallbackCopo
          ? `🔎 No se encontraron registros por <b>PÓLIZA</b>. Ahora probamos `
            + `<b>${escapeHtml(DEUDA_CRITERIO_LABEL[criterio])}</b> · `
            + `<code>${escapeHtml(batch.identificador)}</code>\n\n`
            + "Preparando CAPTCHA de RUAT..."
          : `🔎 Consulta ${batch.index + 1} de ${batch.criterios.length}: `
            + `<b>${escapeHtml(DEUDA_CRITERIO_LABEL[criterio])}</b> · `
            + `<code>${escapeHtml(batch.identificador)}</code>\n\n`
            + "Preparando CAPTCHA de RUAT...",
        { parse_mode: "HTML" },
      );

      const begin = await ruatDeudaSessionManager.beginQuery(
        batch.telegramUserId,
        criterio,
        batch.identificador,
      );

      if (begin.kind === "pending") {
        deudaBatches.delete(batch.telegramUserId);
        await ctx.reply(
          "⏳ No puedo iniciar la siguiente búsqueda porque todavía existe otra verificación CAPTCHA pendiente. "
          + "La consulta de deuda quedó detenida. Respondé el CAPTCHA pendiente o usá /cancelar.",
        );
        return;
      }

      // El CAPTCHA ya fue enviado por el listener. No se inicia el criterio siguiente aquí.
      return;
    } catch (err) {
      console.error(
        `ruat deuda batch begin error (${criterio})`,
        err,
      );

      batch.resultados.push(
        `❌ <b>${escapeHtml(DEUDA_CRITERIO_LABEL[criterio])}</b>: `
        + "No se pudo iniciar esta consulta en RUAT.",
      );

      batch.index++;

      // Un fallo técnico al iniciar PÓLIZA no debe disparar COPO automáticamente.
      if (criterio === "POL") {
        break;
      }
    }
  }

  await finishDeudaBatch(ctx, batch);
}

/** Envía el resumen final de la consulta numérica (PÓLIZA → COPO). */
async function finishDeudaBatch(
  ctx: MyContext,
  batch: DeudaBatch,
): Promise<void> {
  deudaBatches.delete(batch.telegramUserId);

  const contenido = batch.resultados.length
    ? batch.resultados.join("\n\n━━━━━━━━━━━━━━━━━━\n\n")
    : "No se obtuvieron resultados de las consultas.";

  await ctx.reply(
    "📋 <b>Resultado de la consulta de deuda RUAT</b>\n"
    + `Dato consultado: <code>${escapeHtml(batch.identificador)}</code>\n\n`
    + contenido,
    { parse_mode: "HTML" },
  );
}

/** Inicia las dos búsquedas para un identificador numérico ambiguo. */
async function startDeudaBatch(
  ctx: MyContext,
  identificador: string,
): Promise<void> {
  const tgId = ctx.from?.id;
  if (!tgId) return;

  if (ruatDeudaSessionManager.hasPendingCaptcha(tgId)) {
    await ctx.reply(
      "Ya tenés una verificación CAPTCHA pendiente. Respondé ese código antes de iniciar otra consulta.",
    );
    return;
  }

  if (deudaBatches.has(tgId)) {
    await ctx.reply(
      "Ya tenés una consulta de deuda en proceso. Completá el CAPTCHA pendiente antes de iniciar otra.",
    );
    return;
  }

  const batch: DeudaBatch = {
    telegramUserId: tgId,
    identificador,
    criterios: ["POL", "COPO"],
    index: 0,
    resultados: [],
    startedAt: Date.now(),
    username: ctx.from?.username || undefined,
  };

  deudaBatches.set(tgId, batch);

  await ctx.reply(
    `🔎 El dato <code>${escapeHtml(identificador)}</code> se buscará primero por `
    + "<b>📄 PÓLIZA</b>.\n"
    + "Si no se encuentran registros, se consultará automáticamente por <b>🔢 COPO</b>.\n\n"
    + "Resolvé el CAPTCHA que te envío a continuación.",
    { parse_mode: "HTML" },
  );

  await startNextBatchQuery(ctx, batch);
}

/**
 * Permite limpiar el estado de una consulta doble cuando se cancela
 * desde /cancelar o desde el teclado de selección.
 */
export function cancelDeudaBatch(telegramUserId?: number): void {
  if (telegramUserId === undefined) {
    deudaBatches.clear();
    return;
  }

  deudaBatches.delete(telegramUserId);
}

/** Ejecuta una selección de criterio/dato compartida por /deuda y por texto directo. */
export async function runDeudaSelection(
  ctx: MyContext,
  selection: DeudaSelection,
  session: SearchSession,
): Promise<void> {
  session.updatedAt = Date.now();
  setSession(session);

  if (selection.kind === "invalid") {
    await ctx.reply(selection.message + "\n\n" + USO_DEUDA);
    return;
  }

  if (selection.kind === "choose") {
    session.pending = {
      kind: "deuda_identifier",
      criterio: "PTA",
    };

    setSession(session);

    await ctx.reply(
      "💰 <b>Consulta de deuda RUAT</b>\nElegí el criterio de búsqueda:",
      {
        parse_mode: "HTML",
        reply_markup: deudaCriterionKeyboard(session.sessionId),
      },
    );
    return;
  }

  if (selection.kind === "ambiguous") {
    session.pending = null;
    setSession(session);

    await startDeudaBatch(ctx, selection.identificador);
    return;
  }

  await startDeudaQuery(
    ctx,
    session,
    selection.criterio,
    selection.identificador,
  );
}

/** Comando público: sin vínculo, sin roles y sin credenciales. */
export async function handleDeudaCommand(ctx: MyContext): Promise<void> {
  const tgId = ctx.from?.id;
  if (!tgId) return;

  const text = (ctx.message?.text ?? "").trim();
  const args = text
    .replace(/^\/deuda(?:@[\w_]+)?/i, "")
    .trim()
    .split(/\s+/)
    .filter(Boolean);

  await runDeudaSelection(ctx, detectDeudaSelection(args), ensureSession(ctx));
}

/** Procesa los callbacks del selector de criterio (dcr / dcs) y cancelación (hcancel). */
export async function handleDeudaCriterionCallback(
  ctx: MyContext,
  session: SearchSession,
  action: string,
  parts: string[],
): Promise<void> {
  if (action === "hcancel") {
    await ctx.answerCallbackQuery({ text: "Consulta cancelada" });

    cancelDeudaBatch(ctx.from?.id);
    await ruatDeudaSessionManager.cancelPending(ctx.from?.id);

    session.pending = null;
    setSession(session);

    await ctx.editMessageText(
      "✅ Consulta de deuda cancelada.",
      { reply_markup: new InlineKeyboard() },
    );
    return;
  }

  if (action === "dcr") {
    const identificador = (parts[1] ?? "").toUpperCase();
    const criterio = (parts[2] ?? "").toUpperCase();

    if (
      !isDeudaCriterio(criterio)
      || !/^[A-Z0-9]{3,15}$/.test(identificador)
      || identificador.length > DEUDA_CRITERIO_MAX_LEN[criterio]
    ) {
      await ctx.answerCallbackQuery({
        text: "Dato no válido para el criterio",
      });
      return;
    }

    await ctx.answerCallbackQuery({
      text: `Consultando como ${DEUDA_CRITERIO_LABEL[criterio]}...`,
    });

    const progress = await createProgressReporter(
      ctx,
      `🔎 Consultando deuda ${identificador}...`,
    );

    await startDeudaQuery(
      ctx,
      session,
      criterio,
      identificador,
      progress,
    );
    return;
  }

  if (action === "dcs") {
    const criterio = (parts[1] ?? "").toUpperCase();

    if (!isDeudaCriterio(criterio)) {
      await ctx.answerCallbackQuery({ text: "Criterio no válido" });
      return;
    }

    session.pending = {
      kind: "deuda_identifier",
      criterio,
    };

    setSession(session);

    await ctx.answerCallbackQuery({
      text: DEUDA_CRITERIO_LABEL[criterio],
    });

    await ctx.editMessageText(
      `💰 <b>Consulta de deuda RUAT</b>\n`
      + `Criterio: <b>${escapeHtml(DEUDA_CRITERIO_LABEL[criterio])}</b>\n`
      + "Escribí el dato (sin espacios ni guiones):",
      {
        parse_mode: "HTML",
        reply_markup: new InlineKeyboard(),
      },
    );
  }
}

/** Consume el texto posterior a la elección de criterio cuando se usó /deuda sin argumento. */
export async function handleDeudaIdentifierText(
  ctx: MyContext,
  session: SearchSession,
  text: string,
): Promise<boolean> {
  if (session.pending?.kind !== "deuda_identifier") {
    return false;
  }

  const criterio = session.pending.criterio;
  const identificador = text
    .trim()
    .toUpperCase()
    .replace(/[-\s]/g, "");

  if (
    !/^[A-Z0-9]{3,15}$/.test(identificador)
    || identificador.length > DEUDA_CRITERIO_MAX_LEN[criterio]
  ) {
    await ctx.reply(
      `El dato para ${DEUDA_CRITERIO_LABEL[criterio]} debe tener entre 3 y ${DEUDA_CRITERIO_MAX_LEN[criterio]} caracteres alfanuméricos, sin espacios ni guiones. Ejemplo: 847EAY`,
    );
    return true;
  }

  await startDeudaQuery(
    ctx,
    session,
    criterio,
    identificador,
  );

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
  if (!backendStatus.isOnline() && !(await backendStatus.check())) {
    return "offline";
  }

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

      persisted = response?.result === "duplicate"
        ? "duplicate"
        : "saved";
    } catch (err) {
      if (isBackendUnavailable(err)) {
        return "offline";
      }
      console.error("sync deuda error", err);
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
    if (isBackendUnavailable(err)) {
      return "offline";
    }
    console.error("log publico deuda error", err);
  }

  return persisted;
}

/** Construye el payload que se sincroniza con el backend. */
function buildDeudaPayload(deuda: {
  criterio: DeudaCriterio;
  identificador: string;
  identificacion: Record<string, unknown>;
  tecnica: Record<string, unknown>;
  filas: unknown[];
  total: unknown;
  notas: unknown;
  placa_duplicada: unknown;
}): Record<string, unknown> {
  return {
    criterio: deuda.criterio,
    identificador: deuda.identificador,
    vehiculo: {
      ...deuda.identificacion,
      ...deuda.tecnica,
    },
    deudas: deuda.filas,
    total: deuda.total,
    notas: deuda.notas,
    placa_duplicada: deuda.placa_duplicada,
  };
}

/**
 * Procesa la respuesta del CAPTCHA público.
 *
 * En una consulta individual, entrega el resultado inmediatamente.
 * En un dato numérico ambiguo, prioriza PÓLIZA: si encuentra registros
 * termina ahí; solo si no encuentra (empty) pasa a COPO.
 */
export async function handleRuatDeudaCaptchaReply(
  ctx: MyContext,
): Promise<boolean> {
  const tgId = ctx.from?.id;
  const text = (ctx.message?.text ?? "").trim();

  if (
    !tgId
    || !text
    || text.startsWith("/")
    || !ruatDeudaSessionManager.hasPendingCaptcha(tgId)
  ) {
    return false;
  }

  const session = ctx.chat?.id === undefined
    ? undefined
    : getSession(ctx.chat.id);

  const startedAt = session?.updatedAt ?? Date.now();
  const username = ctx.from?.username || undefined;
  const batch = deudaBatches.get(tgId);

  const resultado = await ruatDeudaSessionManager.submitCaptcha(
    tgId,
    text,
  );

  // CAPTCHA incorrecto, nuevo desafío o respuesta inválida:
  // no se avanza al siguiente criterio.
  if (
    resultado.kind === "challenge"
    || resultado.kind === "invalid"
    || resultado.kind === "none"
  ) {
    if ("message" in resultado && resultado.message) {
      await ctx.reply(resultado.message);
    }

    return true;
  }

  if (resultado.kind === "success") {
    const deuda = resultado.result;
    const estatus = deuda.filas.length > 0 ? "ok" : "empty";
    const payload = buildDeudaPayload(deuda);

    const persisted = await persistPublicResult(
      tgId,
      username,
      deuda.identificador,
      payload,
      estatus,
      Date.now() - startedAt,
    );

    const nota = persisted === "saved" || persisted === "duplicate"
      ? ""
      : persisted === "offline"
        ? "\n\n<i>Consulta en vivo · bitácora inactiva (sin conexión al servidor)</i>"
        : "\n\n<i>Consulta en vivo · sin registro en servidor</i>";

    if (batch && batch.criterios[batch.index] === "POL") {
      // PÓLIZA encontró resultados: no se consulta COPO.
      deudaBatches.delete(tgId);
      await ctx.reply(
        formatDeudaResult(deuda) + nota,
        { parse_mode: "HTML" },
      );
      return true;
    }

    if (batch) {
      batch.resultados.push(
        `<b>${escapeHtml(DEUDA_CRITERIO_LABEL[deuda.criterio])}</b>\n`
        + formatDeudaResult(deuda)
        + nota,
      );

      batch.index++;
      await startNextBatchQuery(ctx, batch);
      return true;
    }

    await ctx.reply(
      formatDeudaResult(deuda) + nota,
      { parse_mode: "HTML" },
    );

    return true;
  }

  if (resultado.kind === "empty") {
    await persistPublicResult(
      tgId,
      username,
      session?.query || "-",
      {},
      "empty",
      Date.now() - startedAt,
    );

    if (batch) {
      const criterio = batch.criterios[batch.index];

      batch.resultados.push(
        `📭 <b>${escapeHtml(DEUDA_CRITERIO_LABEL[criterio])}</b>\n`
        + escapeHtml(
          resultado.message
          ?? "No se encontraron registros de deuda.",
        ),
      );

      batch.index++;
      await startNextBatchQuery(ctx, batch);
      return true;
    }

    await ctx.reply(
      resultado.message ?? "No se encontraron registros de deuda.",
    );

    return true;
  }

  if (resultado.kind === "expired" || resultado.kind === "failed") {
    await persistPublicResult(
      tgId,
      username,
      session?.query || "-",
      {},
      "error",
      Date.now() - startedAt,
    );

    const mensaje = resultado.message
      ?? "No se pudo completar la consulta de deuda en RUAT.";

    if (batch) {
      const criterio = batch.criterios[batch.index];

      // Un error/expiración en PÓLIZA no es "no encontrado": no se consulta COPO.
      if (criterio === "POL") {
        deudaBatches.delete(tgId);
        await ctx.reply(mensaje);
        return true;
      }

      batch.resultados.push(
        `❌ <b>${escapeHtml(DEUDA_CRITERIO_LABEL[criterio])}</b>\n`
        + escapeHtml(mensaje),
      );

      batch.index++;
      await startNextBatchQuery(ctx, batch);
      return true;
    }

    await ctx.reply(mensaje);
    return true;
  }

  if ("message" in resultado && resultado.message) {
    await ctx.reply(resultado.message);
  }

  return true;
}