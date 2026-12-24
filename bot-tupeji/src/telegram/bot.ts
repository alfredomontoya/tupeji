import { Bot, type Context } from "grammy";

export type MyContext = Context;

export function createBot(token: string): Bot<MyContext> {
  return new Bot<MyContext>(token);
}
