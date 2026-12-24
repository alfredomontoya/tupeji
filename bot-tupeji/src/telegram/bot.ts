import { Bot, type Context } from "grammy";
import { env } from "../config/env.js";

export type MyContext = Context;

export function createBot(): Bot<MyContext> {
  return new Bot<MyContext>(env.BOT_TOKEN);
}
