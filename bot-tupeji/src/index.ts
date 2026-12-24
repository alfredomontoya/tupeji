import { createServer } from "node:http";
import { webhookCallback } from "grammy";
import { env } from "./config/env.js";
import { createBot } from "./telegram/bot.js";
import { handleStart, handleHelp, handleCancel } from "./telegram/handlers/basic.js";
import {
  handleDeudaCommand,
  bindRuatDeudaCaptchaFlow,
  handleRuatDeudaCaptchaReply,
  handleDeudaCriterionCallback,
  handleDeudaIdentifierText,
} from "./telegram/handlers/deuda.js";
import { ruatDeudaSessionManager } from "./services/ruatDeudaSessionManager.js";
import { getSession, pruneExpired } from "./search/sessionStore.js";
import type { MyContext } from "./telegram/bot.js";

const commandHandlers: Record<string, (ctx: MyContext) => Promise<void>> = {
  start: handleStart,
  ayuda: handleHelp,
  help: handleHelp,
  cancelar: handleCancel,
  cancel: handleCancel,
  deuda: handleDeudaCommand,
};

async function main(): Promise<void> {
  const bot = createBot();
  bindRuatDeudaCaptchaFlow(bot);

  let shuttingDown = false;
  const shutdown = async (): Promise<void> => {
    if (shuttingDown) return;
    shuttingDown = true;
    try {
      await ruatDeudaSessionManager.shutdown();
    } finally {
      process.exit(0);
    }
  };
  process.once("SIGINT", () => { void shutdown(); });
  process.once("SIGTERM", () => { void shutdown(); });

  bot.use(async (ctx, next) => {
    if (ctx.message?.text) {
      const safeText = ctx.message.text.startsWith("/deuda")
        ? ctx.message.text.split(/\s+/).slice(0, 2).join(" ")
        : ctx.message.text;
      console.log("[update] chat=" + ctx.chat?.id + " text=" + JSON.stringify(safeText));
    }
    await next();
  });

  bot.on("message:text", async (ctx, next) => {
    const text = ctx.message?.text ?? "";
    const match = /^\/([A-Za-z_]+)(?:@[\w_]+)?(?:\s|$)/.exec(text);
    if (!match) return next();
    const handler = commandHandlers[match[1].toLowerCase()];
    if (!handler) return next();
    await handler(ctx);
  });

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
    const session = chatId === undefined ? undefined : getSession(chatId);
    if (!session || session.sessionId !== sessionId) {
      await ctx.answerCallbackQuery({ text: "Opción expirada. Enviá /deuda nuevamente." });
      return;
    }
    await handleDeudaCriterionCallback(ctx, session, action, [action, ...parts.slice(2)]);
  });

  bot.on("message:text", handleRuatDeudaCaptchaReply);
  bot.on("message:text", async (ctx, next) => {
    const chatId = ctx.chat?.id;
    const session = chatId === undefined ? undefined : getSession(chatId);
    if (!session) return next();
    const text = ctx.message?.text ?? "";
    if (!text || text.startsWith("/")) return next();
    await handleDeudaIdentifierText(ctx, session, text);
  });

  bot.catch((err) => {
    console.error("bot error", err.error);
  });

  setInterval(() => pruneExpired(env.SESSION_TTL_MINUTES), 5 * 60 * 1000).unref();

  if (env.BOT_MODE === "webhook") {
    if (!env.WEBHOOK_URL) throw new Error("WEBHOOK_URL es requerido en modo webhook");
    const secret = env.WEBHOOK_SECRET || undefined;
    const handler = webhookCallback(bot, "http", { secretToken: secret });
    const server = createServer((req, res) => {
      if (req.url === "/health") {
        res.writeHead(200, { "content-type": "application/json" });
        res.end(JSON.stringify({ status: "ok", mode: "webhook" }));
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
    });
    server.listen(env.PORT, async () => {
      await bot.api.setWebhook(env.WEBHOOK_URL, { secret_token: secret });
      console.log("bot-tupeji webhook listening on :" + env.PORT);
    });
  } else {
    await bot.api.deleteWebhook({ drop_pending_updates: false });
    console.log("bot-tupeji started in polling mode");
    await bot.start({
      drop_pending_updates: false,
      onStart: (me) => console.log("Bot @" + me.username + " listo (polling)"),
    });
  }
}

main().catch((err) => {
  console.error("fatal", err);
  process.exit(1);
});
