import { env } from "../config/env.js";

export type TraceSource = "auth" | "ruat" | "bsisa" | "diprove" | "consumo" | "backend" | "sync";
export type TraceLevel = "info" | "warn" | "error";

export type TraceEvent = {
  level: TraceLevel;
  step: string;
  source: TraceSource;
  placa?: string;
  detail?: string;
  ok?: boolean;
};

export type ProgressHandler = (event: TraceEvent) => void | Promise<void>;

const TRACE_ENABLED = ["1", "true", "yes", "on"].includes((env.BOT_TRACE || "").toLowerCase());
const ICONS: Record<TraceLevel, string> = { info: "•", warn: "⚠", error: "✖" };

export function emitTrace(event: TraceEvent, onProgress?: ProgressHandler): void {
  if (TRACE_ENABLED || event.level !== "info") {
    const time = new Date().toISOString().slice(11, 19);
    const placa = event.placa ? ` ${event.placa}` : "";
    const detail = event.detail ? ` · ${event.detail}` : "";
    const line = `[${time}]${placa} ${event.source} ${ICONS[event.level]} ${event.step}${detail}`;
    if (event.level === "error") console.error(line);
    else console.log(line);
  }

  if (onProgress) {
    void Promise.resolve(onProgress(event)).catch(() => {});
  }
}
