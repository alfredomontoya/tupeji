import { appendFileSync, existsSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { chromium, type Browser, type BrowserContext, type CDPSession, type Locator, type Page } from "playwright";
import type { DeudaCriterio } from "../search/deudaOptions.js";
import { parseDeudaHtml, type DeudaResult } from "../integrations/ruatDeudaDirect.js";
import { emitTrace } from "../search/trace.js";

const PORTAL_URL = "https://ruat.gob.bo/vehiculos/consultageneral/InicioBusquedaVehiculo.jsf";
const CAPTCHA_MAX_ATTEMPTS = 3;
const CAPTCHA_TIMEOUT_MS = 5 * 60 * 1000;
const GUARD_WAIT_MS = 12_000;
const WARM_BROWSER_IDLE_MS = 10 * 60 * 1000;
const MAX_GUARD_BODIES = 40;
const MAX_GUARD_BYTES = 2 * 1024 * 1024;
const FALLBACK_IP = process.env.RUAT_DEUDA_FALLBACK_IP || "38.75.210.24";
const DEBUG_LOG = join(tmpdir(), "opencode", "tupeji-deuda-debug.log");
const DEBUG_UNKNOWN_BODY = join(tmpdir(), "opencode", "tupeji-deuda-unknown-body.html");
const CHROME_CANDIDATES = [
  process.env.BOT_CHROME_PATH,
  "C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe",
  "C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe",
  "C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe",
  "C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe",
].filter((path): path is string => Boolean(path));

export type DeudaCaptchaChallenge = {
  telegramUserId: number;
  criterio: DeudaCriterio;
  identificador: string;
  image: Buffer;
  attempt: number;
  maxAttempts: number;
};
export type DeudaCaptchaListener = (challenge: DeudaCaptchaChallenge, retry: boolean) => void | Promise<void>;
export type DeudaBeginResult = { kind: "captcha_sent"; challenge: DeudaCaptchaChallenge } | { kind: "pending" };
export type DeudaSubmitResult =
  | { kind: "success"; result: DeudaResult }
  | { kind: "empty"; message: string }
  | { kind: "challenge"; challenge: DeudaCaptchaChallenge; retry: boolean }
  | { kind: "expired" | "failed" | "invalid" | "none"; message?: string };

type CapturedBody = { url: string; status: number; text: string; kind: "post" | "deuda" };

/** Guarda de sesión CDP: reescribe el redirect de PrimeFaces conservando JSESSIONID. */
type FetchGuard = {
  cdp: CDPSession;
  jsessionid: string;
  bodies: CapturedBody[];
};

type FetchPausedEvent = {
  requestId: string;
  request: { url: string; method: string; headers: Record<string, string> };
  responseStatusCode?: number;
  responseHeaders?: Array<{ name: string; value: string }>;
};

type PendingDeuda = {
  telegramUserId: number;
  criterio: DeudaCriterio;
  identificador: string;
  browser: Browser;
  context: BrowserContext;
  page: Page;
  launchArgs: string[];
  guard: FetchGuard;
  attempt: number;
  expiresAt: number;
};

type WarmBrowser = {
  browser: Browser;
  argsKey: string;
  lastUsedAt: number;
};

function safeError(err: unknown): string {
  return (err instanceof Error ? err.message : "error desconocido").slice(0, 240);
}

/** Extrae avisos de RUAT que no vienen en ui-message-*-detail (p. ej. COPO inexistente). */
function extractRuatNotice(html: string): string {
  const alertas = [...html.matchAll(/(?:alert|mensaje)\s*\(\s*['"]([^'"]{4,180})['"]/gi)]
    .map((m) => m[1].trim());
  if (alertas.length) return alertas.slice(0, 2).join(" | ").slice(0, 220);
  const texto = html
    .replace(/<!\[CDATA\[|\]\]>/g, " ")
    .replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, " ")
    .replace(/<[^>]+>/g, " ")
    .replace(/\s+/g, " ")
    .trim();
  const coincidencia = texto.match(/.{0,60}(?:no se encon|no existe|sin registro|sin deuda|no v[aá]lid|ingrese un|verifique).{0,80}/i);
  return coincidencia ? coincidencia[0].trim().slice(0, 180) : "";
}

/** Trazas locales de diagnóstico (nunca incluye el código CAPTCHA ni credenciales). */
function debug(event: string, detail?: string): void {
  try {
    appendFileSync(DEBUG_LOG, `${new Date().toISOString()} ${event}${detail ? ` | ${detail}` : ""}\n`);
  } catch {}
}

class RuatDeudaSessionManager {
  private pending: PendingDeuda | null = null;
  private queue: Promise<void> = Promise.resolve();
  private listener: DeudaCaptchaListener | null = null;
  private warmBrowsers = new Map<string, WarmBrowser>();
  private resolvedExecutable: string | null | undefined;

  constructor() {
    setInterval(() => this.pruneWarmBrowsers(), 60_000).unref();
  }

  setCaptchaListener(listener: DeudaCaptchaListener): void {
    this.listener = listener;
  }

  hasPendingCaptcha(telegramUserId: number): boolean {
    return this.pending?.telegramUserId === telegramUserId && Date.now() < this.pending.expiresAt;
  }

  /** Abre el portal público, carga criterio + dato y envía el CAPTCHA al usuario autorizado. */
  async beginQuery(telegramUserId: number, criterio: DeudaCriterio, identificador: string): Promise<DeudaBeginResult> {
    const run = this.queue.then(async (): Promise<DeudaBeginResult> => {
      if (this.pending) return { kind: "pending" };
      let browser: Browser | null = null;
      try {
        const launched = await this.openPortal();
        browser = launched.browser;
        const { context, page, launchArgs } = launched;
        const guard = await this.attachFetchGuard(page);
        const form = page.locator('form[id*="frmBusquedaVehiculo"]').first();
        await form.waitFor({ state: "visible", timeout: 20_000 });

        const select = form.locator('select[id*="criterio:ruatComboBox_input"]');
        if (await select.count()) {
          await select.selectOption(criterio, { timeout: 10_000 });
          await this.settleAjax(page);
        }
        const identifier = form.locator('input[id*=":ruatInputText"]:visible').first();
        await identifier.fill(identificador, { timeout: 10_000 });
        // El campo dispara verificarCambio() -> AJAX que regenera el CAPTCHA.
        await this.settleAjax(page);

        const image = await this.captureFreshCaptcha(page);
        if (!image) throw new Error("No se pudo capturar el CAPTCHA de RUAT");
        const captchaSrc = await page.locator('img[src*="Captcha.png"]').first().getAttribute("src");

        this.pending = {
          telegramUserId, criterio, identificador, browser, context, page, launchArgs, guard,
          attempt: 1, expiresAt: Date.now() + CAPTCHA_TIMEOUT_MS,
        };
        const challenge: DeudaCaptchaChallenge = {
          telegramUserId, criterio, identificador, image, attempt: 1, maxAttempts: CAPTCHA_MAX_ATTEMPTS,
        };
        debug("captcha_enviado", `${criterio} ${identificador} intento=1 img=${image.length}b src=${captchaSrc}`);
        emitTrace({ level: "info", step: "CAPTCHA de consulta de deuda enviado para resolución manual", source: "ruat", placa: identificador, ok: false });
        await this.deliverCaptcha(challenge, false);
        return { kind: "captcha_sent", challenge };
      } catch (err) {
        debug("begin_error", safeError(err));
        await this.discardBrowser(browser);
        this.pending = null;
        emitTrace({ level: "error", step: "No se pudo abrir el portal de deuda RUAT", source: "ruat", placa: identificador, detail: safeError(err) });
        throw err;
      }
    });
    this.queue = run.then(() => {}, () => {});
    return run;
  }

  /** Valida el código escrito por el usuario y devuelve el detalle de deuda en vivo. */
  async submitCaptcha(telegramUserId: number, answer: string): Promise<DeudaSubmitResult> {
    const current = this.pending;
    if (!current || current.telegramUserId !== telegramUserId) return { kind: "none" };
    if (Date.now() > current.expiresAt) {
      debug("expirado", `${current.criterio} ${current.identificador}`);
      await this.closePending();
      return { kind: "expired", message: "El tiempo para resolver el CAPTCHA expiró. Enviá /deuda <dato> para intentar nuevamente." };
    }
    const code = answer.trim().slice(0, 8);
    if (!code || !/^[A-Z0-9]+$/i.test(code)) {
      return { kind: "invalid", message: "Respondé solo el código alfanumérico del CAPTCHA." };
    }

    const run = this.queue.then(async (): Promise<DeudaSubmitResult> => {
      const pending = this.pending;
      if (!pending || pending !== current) return { kind: "none" };
      try {
        const form = pending.page.locator('form[id*="frmBusquedaVehiculo"]').first();
        await this.restoreFormState(form, pending);
        await form.locator('input[id*="ruatCaptcha"]').fill(code, { timeout: 10_000 });
        const previousSrc = await pending.page.locator('img[src*="Captcha.png"]').first().getAttribute("src");
        debug("submit", `${pending.criterio} ${pending.identificador} intento=${pending.attempt} src=${previousSrc}`);

        pending.guard.bodies.length = 0;
        await form.locator('button:has-text("Buscar")').first().click({ timeout: 10_000 });
        const outcome = await this.waitForGuardOutcome(pending);
        debug("submit_resultado", `${pending.criterio} ${pending.identificador} outcome=${outcome.kind}`);

        if (outcome.kind === "success" && outcome.html) {
          return await this.finishSuccess(pending, outcome.html);
        }
        if (outcome.kind === "empty") {
          await this.closePending();
          return { kind: "empty", message: outcome.message };
        }
        if (outcome.kind === "captcha_error") {
          await this.settleAjax(pending.page);
          await pending.page.waitForTimeout(400);
          return await this.retryCaptcha(pending);
        }
        return await this.retryCaptcha(pending);
      } catch (err) {
        debug("submit_error", safeError(err));
        emitTrace({ level: "error", step: "Error al validar el CAPTCHA de deuda RUAT", source: "ruat", placa: pending.identificador, detail: safeError(err) });
        await this.closePending();
        return { kind: "failed", message: "No fue posible completar la consulta de deuda en RUAT. Intentá nuevamente." };
      }
    });
    this.queue = run.then(() => {}, () => {});
    return run;
  }

  async cancelPending(telegramUserId?: number): Promise<boolean> {
    if (this.pending && (telegramUserId === undefined || this.pending.telegramUserId === telegramUserId)) {
      debug("cancelado", telegramUserId ? String(telegramUserId) : "global");
      await this.closePending();
      return true;
    }
    return false;
  }

  async shutdown(): Promise<void> {
    await this.queue;
    await this.closePending();
    for (const warm of this.warmBrowsers.values()) {
      await warm.browser.close().catch(() => {});
    }
    this.warmBrowsers.clear();
  }

  private async deliverCaptcha(challenge: DeudaCaptchaChallenge, retry: boolean): Promise<void> {
    try {
      await this.listener?.(challenge, retry);
    } catch (err) {
      debug("listener_error", safeError(err));
      console.error("ruat deuda captcha listener error", err);
    }
  }

  /** Espera a que terminen los AJAX de PrimeFaces (cambio de criterio/dato). */
  private async settleAjax(page: Page): Promise<void> {
    await page.waitForLoadState("networkidle", { timeout: 6_000 }).catch(() => {});
    await page.waitForTimeout(150);
  }

  private async finishSuccess(pending: PendingDeuda, html: string): Promise<DeudaSubmitResult> {
    const result = parseDeudaHtml(html, pending.criterio, pending.identificador);
    await this.closePending();
    if (!result.filas.length && !result.total) {
      return { kind: "empty", message: "No se encontraron registros de deuda para el dato consultado en RUAT." };
    }
    return { kind: "success", result };
  }

  /**
   * RUAT limpia el campo del dato (y a veces el criterio) al re-renderizar el
   * formulario tras un CAPTCHA incorrecto, especialmente para COPO. Restorecer
   * ambos antes de enviar evita que los reintentos fallen por "dato obligatorio".
   */
  private async restoreFormState(form: Locator, pending: PendingDeuda): Promise<void> {
    const select = form.locator('select[id*="criterio:ruatComboBox_input"]');
    if (await select.count()) {
      const current = await select.inputValue().catch(() => "");
      if (current !== pending.criterio) {
        await select.selectOption(pending.criterio, { timeout: 10_000 });
        await this.settleAjax(pending.page);
      }
    }
    const identifier = form.locator('input[id*=":ruatInputText"]:visible').first();
    if (await identifier.count()) {
      const current = await identifier.inputValue().catch(() => "");
      if (current !== pending.identificador) {
        await identifier.fill(pending.identificador, { timeout: 10_000 });
        await this.settleAjax(pending.page);
      }
    }
  }

  private async retryCaptcha(pending: PendingDeuda): Promise<DeudaSubmitResult> {
    pending.attempt++;
    if (pending.attempt > CAPTCHA_MAX_ATTEMPTS) {
      debug("agotado", `${pending.criterio} ${pending.identificador}`);
      await this.closePending();
      return { kind: "failed", message: "No se pudo validar el código CAPTCHA tras 3 intentos. Enviá /deuda <dato> para intentar nuevamente." };
    }
    await this.settleAjax(pending.page);
    await this.restoreFormState(pending.page.locator('form[id*="frmBusquedaVehiculo"]').first(), pending);
    const image = await this.captureFreshCaptcha(pending.page);
    if (!image) {
      await this.closePending();
      return { kind: "failed", message: "No se pudo obtener un nuevo CAPTCHA de RUAT. Intentá nuevamente." };
    }
    const captchaSrc = await pending.page.locator('img[src*="Captcha.png"]').first().getAttribute("src");
    const challenge: DeudaCaptchaChallenge = {
      telegramUserId: pending.telegramUserId,
      criterio: pending.criterio,
      identificador: pending.identificador,
      image,
      attempt: pending.attempt,
      maxAttempts: CAPTCHA_MAX_ATTEMPTS,
    };
    debug("captcha_reintento", `${pending.criterio} ${pending.identificador} intento=${pending.attempt} img=${image.length}b src=${captchaSrc}`);
    await this.deliverCaptcha(challenge, true);
    return { kind: "challenge", challenge, retry: true };
  }

  /**
   * El <redirect> de PrimeFaces hacia ConsultaDeuda.jsf?cid=1 omite ;jsessionid,
   * por lo que JSF pierde la conversación con el resultado y vuelve al formulario.
   * Este guard reinyecta ;jsessionid y captura el HTML de deuda antes de la navegación.
   */
  private async attachFetchGuard(page: Page): Promise<FetchGuard> {
    const cdp = await page.context().newCDPSession(page);
    const guard: FetchGuard = { cdp, jsessionid: "", bodies: [] };
    await cdp.send("Network.enable").catch(() => {});
    await cdp.send("Fetch.enable", {
      patterns: [
        { urlPattern: "*ConsultaDeuda.jsf*", requestStage: "Request" },
        { urlPattern: "*ruat.gob.bo/vehiculos/consultageneral/*", requestStage: "Response" },
      ],
    });
    cdp.on("Network.requestWillBeSent", ({ request }) => {
      const match = request.url.match(/jsessionid=([^;?&]+)/i);
      if (match) guard.jsessionid = match[1];
    });
    cdp.on("Fetch.requestPaused", (evt: unknown) => {
      void this.handleFetchPaused(guard, evt as FetchPausedEvent).catch((err) => {
        debug("guard_error", safeError(err));
        const { requestId, responseStatusCode } = evt as FetchPausedEvent;
        const method = responseStatusCode === undefined ? "Fetch.continueRequest" : "Fetch.continueResponse";
        void guard.cdp.send(method, { requestId }).catch(() => {});
      });
    });
    return guard;
  }

  private async handleFetchPaused(guard: FetchGuard, evt: FetchPausedEvent): Promise<void> {
    const { requestId, request, responseStatusCode, responseHeaders } = evt;
    if (responseStatusCode === undefined) {
      let url = request.url;
      if (/ConsultaDeuda\.jsf/i.test(url) && guard.jsessionid && !/jsessionid=/i.test(url)) {
        url = url.replace(/\.jsf(\?|$)/i, `.jsf;jsessionid=${guard.jsessionid}$1`);
        debug("guard_rewrite", url.slice(0, 150));
      }
      await guard.cdp.send("Fetch.continueRequest", { requestId, url });
      return;
    }

    const location = responseHeaders?.find((h) => h.name.toLowerCase() === "location")?.value ?? "";
    if (responseStatusCode >= 300 && responseStatusCode < 400 && /^http:\/\//i.test(location)) {
      const headers = (responseHeaders ?? [])
        .filter((h) => h.name.toLowerCase() !== "location")
        .concat({ name: "Location", value: location.replace(/^http:\/\//i, "https://") });
      debug("guard_upgrade", location.slice(0, 130));
      await guard.cdp.send("Fetch.fulfillRequest", {
        requestId, responseCode: responseStatusCode, responseHeaders: headers, body: "",
      });
      return;
    }

    if (request.method === "POST" || /ConsultaDeuda\.jsf/i.test(request.url)) {
      try {
        const { body, base64Encoded } = await guard.cdp.send("Fetch.getResponseBody", { requestId });
        const text = base64Encoded ? Buffer.from(body, "base64").toString("utf8") : body;
        const totalBytes = guard.bodies.reduce((sum, body) => sum + body.text.length, 0);
        if (guard.bodies.length < MAX_GUARD_BODIES && totalBytes + text.length <= MAX_GUARD_BYTES) {
          guard.bodies.push({
            url: request.url,
            status: responseStatusCode,
            text,
            kind: /ConsultaDeuda\.jsf/i.test(request.url) ? "deuda" : "post",
          });
        }
        const mensajesError = [...text.matchAll(/ui-message-(?:error|info|warn|success)-detail[^>]*>([^<]*)</g)]
          .map((m) => m[1].trim())
          .filter(Boolean)
          .slice(0, 3);
        const aviso = mensajesError.length ? "" : extractRuatNotice(text);
        debug("guard_body", `${request.method} ${responseStatusCode} ${text.length}b deuda=${/Datos Deuda|Total a Pagar|Datos Identificación/i.test(text)} error=${/Captcha es incorrecto|ui-message-error-detail/i.test(text)} msgs=${JSON.stringify(mensajesError)} aviso=${JSON.stringify(aviso)} redirect=${(text.match(/<redirect[^>]*>/i) || [""])[0].slice(0, 120)}`);
        if (request.method === "POST" && !mensajesError.length && !/<redirect/i.test(text) && /<partial-response>/i.test(text)) {
          try { writeFileSync(DEBUG_UNKNOWN_BODY, text); } catch {}
        }
      } catch (err) {
        debug("guard_body_error", safeError(err));
      }
    }
    await guard.cdp.send("Fetch.continueResponse", { requestId });
  }

  private async waitForGuardOutcome(
    pending: PendingDeuda,
  ): Promise<{ kind: "success"; html: string } | { kind: "empty"; message: string } | { kind: "captcha_error" }> {
    const deadline = Date.now() + GUARD_WAIT_MS;
    while (Date.now() < deadline) {
      const bodies = pending.guard.bodies;
      const deuda = bodies.find((b) => b.kind === "deuda" && /Datos Deuda|Total a Pagar/i.test(b.text));
      if (deuda) return { kind: "success", html: deuda.text };
      const error = bodies.find((b) => /Captcha es incorrecto|ui-message-error-detail|ui-messages-error-detail/i.test(b.text));
      if (error) return { kind: "captcha_error" };
      const empty = bodies.find((b) => /no se encontr|no existe|sin registros|sin deudas|sin deuda|no registra deuda/i.test(b.text));
      if (empty) return { kind: "empty", message: "No se encontraron registros de deuda para el dato consultado en RUAT." };
      const avisoVacio = bodies.find((b) => /no se encon|no existe|sin registro|sin deuda|no registra/i.test(extractRuatNotice(b.text)));
      if (avisoVacio) return { kind: "empty", message: "No se encontraron registros de deuda para el dato consultado en RUAT." };
      if (bodies.some((b) => b.kind === "post" && /<partial-response>/i.test(b.text) && !/ui-message-error-detail/i.test(b.text))) {
        const textoPagina = await pending.page.locator("body").innerText().catch(() => "");
        if (/no se encon|no existe|sin registros|sin deuda/i.test(textoPagina)) {
          return { kind: "empty", message: "No se encontraron registros de deuda para el dato consultado en RUAT." };
        }
      }
      if (bodies.some((b) => /<redirect[^>]*ConsultaDeuda\.jsf/i.test(b.text))
        && (await pending.page.locator('h3:has-text("Datos Deuda")').first().isVisible().catch(() => false))) {
        return { kind: "success", html: await pending.page.content() };
      }
      await pending.page.waitForTimeout(200);
    }
    return { kind: "captcha_error" };
  }

  /**
   * Captura el <img> de CAPTCHA generado por el propio servidor (carga inicial o
   * re-render AJAX), sin pulsar "Actualizar": ese enlace cambia el src por fuera
   * de JSF y puede mostrar un código distinto al que el bean espera validar.
   */
  private async captureFreshCaptcha(page: Page): Promise<Buffer | null> {
    await this.settleAjax(page);
    const img = page.locator('img[src*="Captcha.png"]:visible').first();
    if (await img.count() === 0) return null;
    await img.waitFor({ state: "visible", timeout: 8_000 });
    await page.waitForFunction(() => {
      const element = document.querySelector<HTMLImageElement>('img[src*="Captcha.png"]');
      return Boolean(element && element.complete && element.naturalWidth > 0);
    }, undefined, { timeout: 8_000 }).catch(() => {});
    await page.waitForTimeout(100);
    const src = await img.getAttribute("src");
    debug("captcha_capturado", `src=${src}`);
    return await img.screenshot({ timeout: 10_000 });
  }

  /** Resuelve una sola vez el ejecutable disponible (Playwright Chromium o Chrome/Edge local). */
  private async resolveExecutable(): Promise<string | undefined> {
    if (this.resolvedExecutable !== undefined) return this.resolvedExecutable ?? undefined;

    try {
      const playwrightPath = chromium.executablePath();
      if (existsSync(playwrightPath)) {
        this.resolvedExecutable = playwrightPath;
        return playwrightPath;
      }
    } catch {}

    for (const executablePath of CHROME_CANDIDATES) {
      if (existsSync(executablePath)) {
        debug("chrome_local", executablePath);
        this.resolvedExecutable = executablePath;
        return executablePath;
      }
    }

    this.resolvedExecutable = null;
    return undefined;
  }

  /** Prefiere Chromium de Playwright; si no está instalado, usa Chrome/Edge local. */
  private async launchChromium(args: string[] = []): Promise<Browser> {
    const preferred = await this.resolveExecutable();
    if (preferred) {
      try {
        return await chromium.launch({ headless: true, executablePath: preferred, args });
      } catch (err) {
        debug("launch_preferred_error", `${preferred} | ${safeError(err)}`);
      }
    }

    let lastError: unknown = null;
    const candidates = [...CHROME_CANDIDATES];
    try {
      candidates.unshift(chromium.executablePath());
    } catch {}

    for (const executablePath of candidates) {
      if (!existsSync(executablePath)) continue;
      try {
        debug("chrome_local", executablePath);
        const browser = await chromium.launch({ headless: true, executablePath, args });
        this.resolvedExecutable = executablePath;
        return browser;
      } catch (err) {
        lastError = err;
        debug("chrome_local_error", `${executablePath} | ${safeError(err)}`);
      }
    }
    throw lastError ?? new Error("No se encontró Chromium de Playwright ni Chrome/Edge instalado");
  }

  /** Reutiliza un browser caliente cuando está disponible para evitar el arranque por consulta. */
  private async acquireBrowser(args: string[]): Promise<Browser> {
    const argsKey = args.join("|");
    const warm = this.warmBrowsers.get(argsKey);
    if (warm && warm.browser.isConnected()) {
      warm.lastUsedAt = Date.now();
      this.warmBrowsers.delete(argsKey);
      return warm.browser;
    }
    if (warm) this.warmBrowsers.delete(argsKey);
    return this.launchChromium(args);
  }

  private releaseBrowser(browser: Browser, argsKey: string): void {
    this.pruneWarmBrowsers();
    if (!browser.isConnected()) return;
    const previous = this.warmBrowsers.get(argsKey);
    if (previous && previous.browser !== browser) {
      void previous.browser.close().catch(() => {});
    }
    this.warmBrowsers.set(argsKey, { browser, argsKey, lastUsedAt: Date.now() });
  }

  private async discardBrowser(browser: Browser | null): Promise<void> {
    if (!browser) return;
    for (const [key, warm] of this.warmBrowsers) {
      if (warm.browser === browser) this.warmBrowsers.delete(key);
    }
    await browser.close().catch(() => {});
  }

  private pruneWarmBrowsers(): void {
    const cutoff = Date.now() - WARM_BROWSER_IDLE_MS;
    for (const [key, warm] of this.warmBrowsers) {
      if (warm.lastUsedAt < cutoff || !warm.browser.isConnected()) {
        this.warmBrowsers.delete(key);
        void warm.browser.close().catch(() => {});
      }
    }
  }

  /** Abre el portal; si el DNS local falla, reintenta con resolución fija del host RUAT. */
  private async openPortal(): Promise<{
    browser: Browser;
    context: BrowserContext;
    page: Page;
    launchArgs: string[];
  }> {
    const makeContext = async (browser: Browser): Promise<{ browser: Browser; context: BrowserContext; page: Page }> => {
      const context = await browser.newContext({
        locale: "es-BO",
        viewport: { width: 1366, height: 900 },
        userAgent: "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36",
      });
      const page = await context.newPage();
      return { browser, context, page };
    };

    const defaultArgs: string[] = [];
    const browser = await this.acquireBrowser(defaultArgs);
    try {
      const session = await makeContext(browser);
      await session.page.goto(PORTAL_URL, { waitUntil: "domcontentloaded", timeout: 30_000 });
      return { ...session, launchArgs: defaultArgs };
    } catch (err) {
      await this.discardBrowser(browser);
      if (!/ERR_NAME_NOT_RESOLVED|ENOTFOUND/i.test(safeError(err))) throw err;
      const fallbackArgs = [`--host-resolver-rules=MAP ruat.gob.bo ${FALLBACK_IP}`];
      const fallback = await this.acquireBrowser(fallbackArgs);
      try {
        const session = await makeContext(fallback);
        await session.page.goto(PORTAL_URL, { waitUntil: "domcontentloaded", timeout: 30_000 });
        return { ...session, launchArgs: fallbackArgs };
      } catch (retryErr) {
        await this.discardBrowser(fallback);
        throw retryErr;
      }
    }
  }

  private async closePending(): Promise<void> {
    const current = this.pending;
    this.pending = null;
    if (!current) return;
    await current.guard.cdp.detach().catch(() => {});
    await current.context.close().catch(() => {});
    this.releaseBrowser(current.browser, current.launchArgs.join("|"));
  }
}

export const ruatDeudaSessionManager = new RuatDeudaSessionManager();
