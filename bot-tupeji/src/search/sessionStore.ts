import type { DeudaCriterio } from "./deudaOptions.js";

export type DeudaIdentifierPending = {
  kind: "deuda_identifier";
  criterio: DeudaCriterio;
};

export type SearchSession = {
  sessionId: string;
  chatId: number;
  telegramUserId: number;
  query: string;
  updatedAt: number;
  pending: DeudaIdentifierPending | null;
};

const sessions = new Map<number, SearchSession>();

export function makeSessionId(): string {
  return Math.random().toString(36).slice(2, 12);
}

export function getSession(chatId: number): SearchSession | undefined {
  return sessions.get(chatId);
}

export function setSession(session: SearchSession): void {
  sessions.set(session.chatId, session);
}

export function pruneExpired(ttlMinutes: number): void {
  const cutoff = Date.now() - ttlMinutes * 60_000;
  for (const [chatId, session] of sessions) {
    if (session.updatedAt < cutoff) sessions.delete(chatId);
  }
}
