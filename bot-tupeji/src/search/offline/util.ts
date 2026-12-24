import { randomUUID } from "node:crypto";
export const newEventId = () => randomUUID();
export const nowIso = () => new Date().toISOString();
export function isFresh(iso: string | null | undefined, hours: number): boolean {
  if (!iso) return false;
  const t = Date.parse(iso);
  if (Number.isNaN(t)) return false;
  return t >= Date.now() - hours * 60 * 60 * 1000;
}
export function normalizePlaca(v: string): string { return v.trim().toUpperCase(); }
