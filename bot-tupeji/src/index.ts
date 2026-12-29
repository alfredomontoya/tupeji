import { createServer } from "node:http";
import { webhookCallback, type Bot } from "grammy";
import { env } from "./config/env.js";
import { createBot } from "./telegram/bot.js";
import {
  handleStart,
  handleHelp,
  handleCancel,
  handleEstado,
  handleBitacora,
} from "./telegram/handlers/basic.js";
import {
  handleDeudaCommand,
  bindRuatDeudaCaptchaFlow,
  handleRuatDeudaCaptchaReply,
  handleDeudaCriterionCallback,
  handleDeudaIdentifierText,
  runDeudaSelection,
  ensureSession,
} from "./telegram/handlers/deuda.js";
import { detectDeudaSelection } from "./search/deudaOptions.js";
import { ruatDeudaSessionManager } from "./services/ruatDeudaSessionManager.js";
import {
  fetchBotToken,
  isBackendUnavailable,
  sendBotHeartbeat,
} from "./services/backendClient.js";
import {
  clearCachedToken,
  readCachedToken,
  writeCachedToken,
} from "./services/tokenCache.js";
import { backendStatus } from "./services/backendStatus.js";
import { getSession, pruneExpired } from "./search/sessionStore.js";
import { handleLandingRequest, type BotRuntimeState } from "./ui/landingPage.js";
import type { MyContext } from "./telegram/bot.js";

const commandHandlers: Record<string, (ctx: MyContext) => Promise<void>> = {
  start: handleStart,
  ayuda: handleHelp,
  help: handleHelp,
  cancelar: handleCancel,
  cancel: handleCancel,
  deuda: handleDeudaCommand,
  estado: handleEstado,
  bitacora: handleBitacora,
};

function buildBot(token: string): Bot<MyContext> {
  const bot = createBot(token);

  bindRuatDeudaCaptchaFlow(bot);

  // Registro básico de mensajes.
  bot.use(async (ctx, next) => {
    if (ctx.message?.text) {
      const safeText = ctx.message.text.startsWith("/deuda")
        ? ctx.message.text.split(/\s+/).slice(0, 2).join(" ")
        : ctx.message.text;

      console.log(
        "[update] chat="
        + ctx.chat?.id
        + " text="
        + JSON.stringify(safeText),
      );
    }

    await next();
  });

  // Procesamiento de comandos.
  bot.on("message:text", async (ctx, next) => {
    const text = ctx.message?.text ?? "";

    const match = /^\/([A-Za-z_]+)(?:@[\w_]+)?(?:\s|$)/.exec(text);

    if (!match) {
      return next();
    }

    const handler = commandHandlers[match[1].toLowerCase()];

    if (!handler) {
      return next();
    }

    await handler(ctx);
  });

  // Procesamiento de botones del selector de criterios.
  bot.on("callback_query:data", async (ctx) => {
    const data = ctx.callbackQuery.data;
    const parts = data.split(":");

    const action = parts[0] ?? "";
    const sessionId = parts[1] ?? "";

    if (!["dcr", "dcs", "hcancel"].includes(action)) {
      await ctx.answerCallbackQuery();
      return;
    }

    const chatId = ctx.chat?.id;
    const session = chatId === undefined
      ? undefined
      : getSession(chatId);

    if (!session || session.sessionId !== sessionId) {
      await ctx.answerCallbackQuery({
        text: "Opción expirada. Enviá /deuda nuevamente.",
      });
      return;
    }

    await handleDeudaCriterionCallback(
      ctx,
      session,
      action,
      [action, ...parts.slice(2)],
    );
  });

  // Procesamiento de respuestas CAPTCHA.
  bot.on("message:text", async (ctx, next) => {
    const handled = await handleRuatDeudaCaptchaReply(ctx);
    if (!handled) await next();
  });

  // Procesamiento del identificador después de elegir un criterio.
  bot.on("message:text", async (ctx, next) => {
    const chatId = ctx.chat?.id;
    const session = chatId === undefined
      ? undefined
      : getSession(chatId);

    if (!session) {
      return next();
    }

    const text = ctx.message?.text ?? "";

    if (!text || text.startsWith("/")) {
      return next();
    }

    const handled = await handleDeudaIdentifierText(
      ctx,
      session,
      text,
    );

    if (!handled) {
      return next();
    }
  });

  // Consulta directa al escribir solo el dato (sin /deuda).
  // Va al final para no interceptar comandos, CAPTCHA ni identificador pendiente.
  bot.on("message:text", async (ctx, next) => {
    const tgId = ctx.from?.id;
    const text = (ctx.message?.text ?? "").trim();

    if (!tgId || !text || text.startsWith("/")) return next();
    if (ruatDeudaSessionManager.hasPendingCaptcha(tgId)) return next();

    const session = getSession(ctx.chat?.id ?? 0);
    if (session?.pending) return next();

    const selection = detectDeudaSelection([text]);
    if (selection.kind !== "resolved" && selection.kind !== "ambiguous") return next();

    await runDeudaSelection(ctx, selection, ensureSession(ctx));
  });

  bot.catch((err) => {
    console.error("bot error", err.error);
  });

  return bot;
}

async function main(): Promise<void> {
  let shuttingDown = false;
  let activeBot: Bot<MyContext> | null = null;
  let activeStart: Promise<void> | null = null;
  let activeToken: string | null = null;
  let activeTokenSource: "database" | "env" | "cache" | null = null;
  let switching = false;
  let httpServer: ReturnType<typeof createServer> | null = null;
  const startedAt = Date.now();

  const runtimeState = (): BotRuntimeState => ({
    mode: env.BOT_MODE,
    isRunning: activeBot?.isRunning() ?? false,
    username: activeBot?.botInfo?.username ?? null,
    tokenSource: activeTokenSource,
    startedAt,
  });

  const shutdown = async (): Promise<void> => {
    if (shuttingDown) return;

    shuttingDown = true;

    try {
      if (activeBot) {
        await activeBot.stop();
        await activeStart?.catch(() => {});
      }

      if (httpServer?.listening) {
        await new Promise<void>((resolve, reject) => {
          httpServer?.close((err) => {
            if (err) {
              reject(err);
              return;
            }

            resolve();
          });
        }).catch((err) => {
          console.error("[health] error cerrando servidor HTTP", err);
        });
      }

      await ruatDeudaSessionManager.shutdown();
    } finally {
      process.exit(0);
    }
  };

  process.once("SIGINT", () => {
    void shutdown();
  });

  process.once("SIGTERM", () => {
    void shutdown();
  });

  const applyPollingToken = async (
    token: string,
    source: "database" | "env" | "cache",
  ): Promise<void> => {
    if (shuttingDown || switching) return;

    if (activeToken === token && activeBot?.isRunning()) {
      return;
    }

    switching = true;

    try {
      const next = buildBot(token);

      // Validar primero: si el token es inválido,
      // el polling anterior sigue activo.
      await next.api.getMe();
      await next.api.deleteWebhook({
        drop_pending_updates: false,
      });

      if (activeBot) {
        console.log(
          "[bot] BOT_TOKEN actualizado en el panel; reiniciando polling...",
        );

        await activeBot.stop();
        await activeStart?.catch(() => {});

        activeBot = null;
        activeStart = null;
      }

      activeToken = token;
      activeTokenSource = source;
      activeBot = next;

      activeStart = next.start({
        drop_pending_updates: false,
        onStart: async (me) => {
          console.log(
            `Bot @${me.username} listo (polling · token ${source})`,
          );

          try {
            await sendBotHeartbeat({
              username: me.username,
              token_source: source,
              mode: "polling",
            });
          } catch (err) {
            if (!isBackendUnavailable(err)) {
              console.error("[bot] heartbeat error", err instanceof Error ? err.message : err);
            }
          }
        },
      });

      activeStart.catch((err) => {
        if (!shuttingDown) {
          console.error("[bot] polling detenido", err);
        }
      });
    } catch (err) {
      console.error(
        "[bot] no se pudo iniciar polling con el token actual",
        err,
      );
    } finally {
      switching = false;
    }
  };

  const resolveToken = async (): Promise<{
    token: string | null;
    source: "database" | "env" | "cache";
  }> => {
    try {
      const cfg = await fetchBotToken();

      if (cfg.bot_token) {
        writeCachedToken(cfg.bot_token);

        return {
          token: cfg.bot_token,
          source: "database",
        };
      }

      // El administrador eliminó el token de BD: no resurrectar el cache local.
      clearCachedToken();
    } catch (err) {
      if (!isBackendUnavailable(err)) {
        console.error(
          "[bot] error leyendo token del backend",
          err,
        );
      }

      const cached = readCachedToken();
      if (cached) {
        return {
          token: cached,
          source: "cache",
        };
      }
    }

    return {
      token: env.BOT_TOKEN || null,
      source: "env",
    };
  };

  setInterval(
    () => pruneExpired(env.SESSION_TTL_MINUTES),
    5 * 60 * 1000,
  ).unref();

  const initial = await resolveToken();

  if (env.BOT_MODE === "webhook") {
    const token = initial.token;

    if (!token) {
      throw new Error(
        "BOT_TOKEN requerido en .env o en /admin/bot para modo webhook",
      );
    }

    if (!env.WEBHOOK_URL) {
      throw new Error(
        "WEBHOOK_URL es requerido en modo webhook",
      );
    }

    const bot = buildBot(token);
    activeBot = bot;
    activeTokenSource = initial.source;
    const secret = env.WEBHOOK_SECRET || undefined;

    const handler = webhookCallback(bot, "http", {
      secretToken: secret,
    });

    const server = createServer((req, res) => {
      void (async () => {
        if (await handleLandingRequest(req, res, runtimeState())) {
          return;
        }

        if (req.url === "/health") {
          res.writeHead(200, {
            "content-type": "application/json",
          });

          res.end(JSON.stringify({
            status: "ok",
            mode: "webhook",
          }));

          return;
        }

        if (req.method === "POST") {
          handler(req, res).catch((e) => {
            console.error("webhook handler error", e);
            res.writeHead(500).end();
          });

          return;
        }

        res.writeHead(404).end();
      })().catch((err) => {
        console.error("[web] error", err);
        if (!res.headersSent) {
          res.writeHead(500).end();
        }
      });
    });

    httpServer = server;

    server.listen(env.PORT, "0.0.0.0", async () => {
      await bot.api.setWebhook(env.WEBHOOK_URL, {
        secret_token: secret,
      });

      const me = await bot.api.getMe();

      console.log(
        "bot-tupeji webhook listening on :"
        + env.PORT
        + " @"
        + me.username,
      );

      await sendBotHeartbeat({
        username: me.username,
        token_source: initial.source,
        mode: "webhook",
      }).catch((err) => {
        if (!isBackendUnavailable(err)) {
          console.error("[bot] heartbeat error", err instanceof Error ? err.message : err);
        }
      });
    });

    return;
  }

  // En polling también abrimos un puerto HTTP para que Render Web Service
  // detecte que el servicio está escuchando.
  const healthServer = createServer((req, res) => {
    void (async () => {
      if (await handleLandingRequest(req, res, runtimeState())) {
        return;
      }

      const pathname = req.url?.split("?")[0];

      if (req.method === "GET" && pathname === "/health") {
        res.writeHead(200, {
          "content-type": "application/json",
        });

        res.end(JSON.stringify({
          status: "ok",
          mode: "polling",
          bot: activeBot?.isRunning() ? "running" : "starting",
        }));

        return;
      }

      res.writeHead(404).end();
    })().catch((err) => {
      console.error("[health] error", err);
      if (!res.headersSent) {
        res.writeHead(500).end();
      }
    });
  });

  httpServer = healthServer;

  healthServer.on("error", (err) => {
    console.error("[health] error en servidor HTTP", err);
  });

  healthServer.listen(env.PORT, "0.0.0.0", () => {
    console.log(`[health] servidor HTTP escuchando en :${env.PORT} (polling)`);
  });

  // Modo polling: consulta periódicamente el token cifrado en BD
  // y lo aplica en caliente.
  if (!initial.token) {
    console.warn(
      "[bot] Sin BOT_TOKEN; configurá uno en /admin/bot o en .env",
    );
  } else {
    await applyPollingToken(
      initial.token,
      initial.source,
    );
  }

  const pollToken = async (): Promise<void> => {
    if (shuttingDown) return;

    try {
      const current = await resolveToken();

      if (current.token) {
        await applyPollingToken(
          current.token,
          current.source,
        );

        // El heartbeat es best-effort: si el backend está caído no se reintenta
        // ni se ensucia la consola en cada ciclo de polling.
        if (backendStatus.isOnline()) {
          await sendBotHeartbeat({
            username: activeBot?.botInfo?.username ?? null,
            token_source: current.source,
            mode: "polling",
          });
        }
      }
    } catch (err) {
      if (isBackendUnavailable(err)) {
        backendStatus.recordResponse(false);
      } else {
        console.error(
          "[bot] config poll error",
          err instanceof Error ? err.message : err,
        );
      }
    }
  };

  setInterval(
    () => {
      void pollToken();
    },
    env.TOKEN_POLL_SECONDS * 1000,
  ).unref();
}

main().catch((err) => {
  console.error("fatal", err);
  process.exit(1);
});