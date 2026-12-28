import { env } from "../config/env.js";

export type BackendConnectionState = "unknown" | "online" | "offline";

const ONLINE_TTL_MS = 10_000;
const OFFLINE_PROBE_MS = 30_000;
const FIRST_FAILURE_PROBE_MS = 5_000;
const HEALTH_TIMEOUT_MS = 2_500;

export class BackendUnavailableError extends Error {
  constructor(message = "Backend no disponible") {
    super(message);
    this.name = "BackendUnavailableError";
  }
}

export type BackendStatusSnapshot = {
  state: BackendConnectionState;
  lastOkAt: number | null;
  lastErrorAt: number | null;
  failures: number;
};

type StatusListener = (online: boolean, previous: BackendConnectionState) => void;

class BackendStatusMonitor {
  private state: BackendConnectionState = "unknown";
  private lastCheckedAt = 0;
  private lastOkAt: number | null = null;
  private lastErrorAt: number | null = null;
  private failures = 0;
  private inFlight: Promise<boolean> | null = null;
  private listeners: StatusListener[] = [];

  snapshot(): BackendStatusSnapshot {
    return {
      state: this.state,
      lastOkAt: this.lastOkAt,
      lastErrorAt: this.lastErrorAt,
      failures: this.failures,
    };
  }

  isOnline(): boolean {
    return this.state === "online";
  }

  onchange(listener: StatusListener): void {
    this.listeners.push(listener);
  }

  /** Actualiza el estado a partir de cualquier respuesta del API del bot. */
  recordResponse(ok: boolean): void {
    const now = Date.now();
    this.lastCheckedAt = now;
    this.setState(ok);
  }

  /** Verifica /api/health con cache por TTL y circuit breaker. */
  async check(force = false): Promise<boolean> {
    const now = Date.now();
    const ttl = this.state === "offline"
      ? (this.failures >= 3 ? OFFLINE_PROBE_MS : FIRST_FAILURE_PROBE_MS)
      : ONLINE_TTL_MS;

    if (!force && this.state !== "unknown" && now - this.lastCheckedAt < ttl) {
      return this.state === "online";
    }

    if (this.inFlight) return this.inFlight;

    this.inFlight = (async (): Promise<boolean> => {
      let ok = false;
      try {
        const url = `${env.BACKEND_URL.replace(/\/$/, "")}/api/health`;
        const response = await fetch(url, {
          method: "GET",
          headers: { Accept: "application/json" },
          signal: AbortSignal.timeout(HEALTH_TIMEOUT_MS),
        });
        const body = response.ok ? await response.json().catch(() => null) : null;
        ok = response.ok && body?.status === "ok";
      } catch {
        ok = false;
      }
      this.recordResponse(ok);
      return ok;
    })().finally(() => {
      this.inFlight = null;
    });

    return this.inFlight;
  }

  /** Exige conexión activa; lanza BackendUnavailableError si el backend está caído. */
  async requireOnline(): Promise<void> {
    if (!(await this.check())) {
      throw new BackendUnavailableError();
    }
  }

  private setState(ok: boolean): void {
    const previous = this.state;
    const now = Date.now();
    if (ok) {
      this.state = "online";
      this.lastOkAt = now;
      this.failures = 0;
    } else {
      this.state = "offline";
      this.lastErrorAt = now;
      this.failures += 1;
    }
    if (previous !== this.state) {
      console.log(`[bot] backend ${this.state === "online" ? "conectado" : "desconectado"}`);
      for (const listener of this.listeners) {
        try {
          listener(this.state === "online", previous);
        } catch (err) {
          console.error("[bot] backend status listener error", err);
        }
      }
    }
  }
}

export const backendStatus = new BackendStatusMonitor();
