import type { MyContext } from "./bot.js";
import type { TraceEvent } from "../search/trace.js";

export type ProgressReporter = {
  update: (eventOrText: TraceEvent | string) => Promise<void>;
  finish: (text: string) => Promise<void>;
  clear: () => Promise<void>;
};

function iconFor(event: TraceEvent): string {
  if (event.level === "error") return "❌";
  if (event.level === "warn" || event.ok === false) return "⚠️";
  if (event.ok === true) return "✅";
  return "⏳";
}

function textFor(eventOrText: TraceEvent | string): string {
  if (typeof eventOrText === "string") return eventOrText;
  return `${iconFor(eventOrText)} ${eventOrText.step}`;
}

export async function createProgressReporter(ctx: MyContext, titulo: string): Promise<ProgressReporter> {
  const chatId = ctx.chat?.id;
  let messageId: number | null = null;
  let steps: string[] = [];
  let queue: Promise<void> = Promise.resolve();

  const render = async (text: string): Promise<void> => {
    if (messageId === null || chatId === undefined) {
      const sent = await ctx.reply(text);
      messageId = sent.message_id;
      return;
    }
    await ctx.api.editMessageText(chatId, messageId, text).catch(() => {});
  };

  await render(titulo);

  return {
    update: (eventOrText) => {
      queue = queue.then(async () => {
        steps = [...steps, textFor(eventOrText)].slice(-8);
        await render([titulo, "", ...steps].join("\n"));
      });
      return queue;
    },
    finish: (text) => {
      queue = queue.then(() => render(text));
      return queue;
    },
    clear: () => queue.then(async () => {
      if (messageId === null || chatId === undefined) return;
      await ctx.api.deleteMessage(chatId, messageId).catch(() => {});
      messageId = null;
    }),
  };
}
