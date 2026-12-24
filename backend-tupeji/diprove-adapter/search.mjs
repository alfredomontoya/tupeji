import { chromium } from 'playwright';

const args = process.argv.slice(2);
const placaArg = args.find((arg) => arg.startsWith('--placa='));
const placa = (placaArg ? placaArg.replace('--placa=', '') : (args[0] ?? '')).trim().toUpperCase();

const URL = process.env.DIPROVE_URL || 'https://n442.fmphost.com/fmi/webd/#DENUNCIAS-GRAL%20bolivia';
const USER = process.env.DIPROVE_USER || '';
const PASS = process.env.DIPROVE_PASSWORD || '';
const TIMEOUT = Number(process.env.DIPROVE_TIMEOUT_MS || '45000');
const DEADLINE = Date.now() + Math.min(TIMEOUT * 4, 150000);

function out(payload) {
  process.stdout.write(JSON.stringify(payload));
}

if (!placa) {
  out({ ok: false, code: 'missing_placa', message: 'Falta la placa.', data: null });
  process.exit(0);
}

function clean(value) {
  return (value ?? '').replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim();
}

const PESTANA_LABELS = [
  'AUTENTICIDAD',
  'REVENIDO QUIMICO',
  'TRANSFERENCIA',
  'INSCRIPCION NUEVA',
  'CAMBIO DE COLOR',
  'CAMBIO DE MOTOR',
  'SIN VALORADOS',
];
const LABEL_ALTERNATIVES = PESTANA_LABELS.map((label) => label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|');
const TAB_STRIP_RE = new RegExp(`^(?:${LABEL_ALTERNATIVES})(?:\\s+(?:${LABEL_ALTERNATIVES}))+\\s*`);

function extractTabContent(value) {
  return clean(clean(value).replace(TAB_STRIP_RE, '')) || null;
}

async function nodeText(page, objectNumber) {
  const text = await page.evaluate((number) => {
    const el = document.querySelector(`[id^="b0p1o${number}i"]`);
    return el ? (el.querySelector('.text')?.textContent ?? el.textContent ?? '') : '';
  }, objectNumber).catch(() => '');
  return clean(text);
}

async function readTabContent(page) {
  return extractTabContent(await page.locator('#b0p1o164i0i0r1').innerText().catch(() => ''));
}

async function clickTab(page, label) {
  const tab = page.locator('[role=tab]').filter({ hasText: label }).first();
  if (await tab.count()) {
    await tab.click({ force: true }).catch(() => {});
    await page.waitForTimeout(1500);
  }
}

async function clickTabAndReadContent(page, label, previousContent = null) {
  const tab = page.locator('[role=tab]').filter({ hasText: label }).first();
  if (!(await tab.count())) {
    return null;
  }

  await tab.click({ force: true }).catch(() => {});
  const deadline = Date.now() + 4500;
  let reclicked = false;
  while (Date.now() < deadline) {
    await page.waitForTimeout(300);
    const content = await readTabContent(page);
    if (content !== previousContent) {
      return content;
    }
    if (!reclicked && Date.now() > deadline - 2000) {
      reclicked = true;
      await tab.click({ force: true }).catch(() => {});
    }
  }
  return null;
}

async function waitForReady(page) {
  await page.waitForFunction(() => {
    const indicators = Array.from(document.querySelectorAll('.v-loading-indicator'));
    return indicators.every((el) => {
      const style = window.getComputedStyle(el);
      const rect = el.getBoundingClientRect();
      return style.display === 'none' || style.visibility === 'hidden' || style.pointerEvents === 'none' || rect.width === 0 || rect.height === 0;
    });
  }, null, { timeout: Math.min(TIMEOUT, 20000) }).catch(() => {});
}

async function waitForLayout(page) {
  await page.waitForFunction(() => {
    const el = document.querySelector('[id^="b0p1o78i"] .text');
    return Boolean(el && (el.textContent || '').trim().length > 0);
  }, null, { timeout: Math.min(TIMEOUT, 20000) }).catch(() => {});
}

async function login(page) {
  await page.waitForTimeout(Math.min(TIMEOUT, 10000));
  await waitForReady(page);
  const userInput = page.locator('input[type=text]').first();
  const passInput = page.locator('input[type=password]').first();

  if ((await userInput.count()) && (await passInput.count())) {
    await userInput.fill(USER);
    await passInput.fill(PASS);
    await waitForReady(page);
    await page.locator('div[role=button]:has-text("OK")').first().click({ force: true }).catch(() => {});
    await page.waitForTimeout(Math.min(TIMEOUT, 10000));
    await waitForReady(page);
  }

  await waitForLayout(page);
}

async function ensureLayout(page) {
  for (let attempt = 0; attempt < 3; attempt++) {
    if (await page.locator('#b0p1o78i0i0r1').count()) {
      return true;
    }

    await page.reload({ waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
    await login(page);

    if (await page.locator('#b0p1o78i0i0r1').count()) {
      return true;
    }
  }

  return false;
}

async function recoverFromFindDialog(page) {
  for (const label of ['Cancelar', 'Cancel', 'Modificar búsqueda', 'Modify Find', 'Modificar Busqueda']) {
    const button = page.locator(`button:has-text("${label}"), div[role=button]:has-text("${label}")`).first();
    if (await button.count()) {
      await button.click().catch(() => {});
      await page.waitForTimeout(700);
      break;
    }
  }

  await page.keyboard.press('Escape').catch(() => {});
  await waitForReady(page);
}

async function attemptFind(page) {
  const placaField = page.locator('#b0p1o78i0i0r1');
  if (!(await placaField.count())) {
    return null;
  }

  await waitForReady(page);
  await placaField.dblclick({ force: true });
  await page.waitForTimeout(700);
  const editable = page.locator('#b0p1o78i0i0r1 .text[contenteditable=true]').first();
  if (await editable.count()) {
    await editable.fill(placa);
  } else {
    await page.keyboard.insertText(placa);
  }
  await page.keyboard.press('Tab');
  await page.waitForTimeout(1000);

  const typed = clean(await page.locator('#b0p1o78i0i0r1 .text').first().innerText().catch(() => ''));
  if (typed !== placa || Date.now() > DEADLINE) {
    return typed;
  }

  await waitForReady(page);
  await page.locator('button:has-text("BUSCAR")').first().click({ force: true }).catch(() => {});
  await page.waitForTimeout(3000);

  const perform = page.locator('#f0findperformer button, button:has-text("Ejecutar"), div[role=button]:has-text("Ejecutar")').first();
  if (await perform.isVisible().catch(() => false)) {
    await perform.click().catch(() => {});
  }
  await page.waitForTimeout(Math.min(TIMEOUT, 8000));
  await waitForReady(page);

  if (Date.now() > DEADLINE) {
    return placa;
  }

  return clean(await page.locator('#b0p1o78i0i0r1 .text').first().innerText().catch(() => ''));
}

async function findAndCollect(page) {
  for (let attempt = 0; attempt < 3; attempt++) {
    if (Date.now() > DEADLINE) {
      return null;
    }

    const placaEncontrada = await attemptFind(page);
    let loaded = false;
    for (let wait = 0; wait < 10; wait++) {
      if (Date.now() > DEADLINE) {
        return null;
      }
      const technicalRaw = await collectRawValues(page, 'DATOS TECNICOS');
      if (technicalRaw['78'] === placa && (technicalRaw['89'] || technicalRaw['93'])) {
        return technicalRaw;
      }
      if (technicalRaw['89'] || technicalRaw['93']) {
        loaded = true;
      }
      await page.waitForTimeout(500);
    }
    if (process.env.DIPROVE_DEBUG === '1') {
      const body = clean(await page.locator('body').innerText().catch(() => ''));
      console.error(`find attempt ${attempt + 1}: placa=${placaEncontrada} loaded=${loaded} body=${body.slice(0, 200)}`);
    }

    await recoverFromFindDialog(page);
  }

  return null;
}

async function collectRawValues(page, tabLabel) {
  await clickTab(page, tabLabel);
  return page.evaluate(() => {
    const clean = (value) => (value ?? '').replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim();
    const values = {};
    for (const el of Array.from(document.querySelectorAll('[id^="b0p1o"]'))) {
      if (!el.classList.contains('fm-textarea')) {
        continue;
      }
      const match = el.id.match(/^b0p1o(\d+)i/);
      if (!match) {
        continue;
      }
      const text = clean(el.querySelector('.text')?.textContent ?? el.textContent ?? '');
      if (text) {
        values[match[1]] = text;
      }
    }
    return values;
  }).catch(() => ({}));
}

let browser;
try {
  try {
    browser = await chromium.launch({ channel: 'chromium', headless: true });
  } catch {
    browser = await chromium.launch({ headless: true });
  }
  const page = await browser.newPage({ viewport: { width: 1366, height: 900 }, locale: 'es-BO' });

  await page.goto(URL, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await login(page);

  if (!(await ensureLayout(page))) {
    const body = clean(await page.locator('body').innerText().catch(() => ''));
    const loginFormVisible = (await page.locator('input[type=password]').count()) > 0;
    const authError = /usuario\s+(?:o|y)\s+contrase[ñn]a\s+incorrect|contrase[ñn]a\s+incorrect|credenciales?\s+(?:inv[áa]lidas?|incorrectas?)|acceso\s+denegado|login\s+failed|invalid\s+(?:user|password|credentials)/i.test(body);
    const loginFailed = loginFormVisible && authError;
    out({
      ok: false,
      code: loginFailed ? 'diprove_login_failed' : 'diprove_unavailable',
      message: loginFailed
        ? 'No se pudo ingresar a DIPROVE WebDirect con las credenciales configuradas.'
        : 'DIPROVE WebDirect no está disponible en este momento.',
      data: process.env.DIPROVE_DEBUG === '1'
        ? { page_url: page.url(), page_title: await page.title().catch(() => ''), body_excerpt: body.slice(0, 2000) }
        : null,
    });
    process.exit(0);
  }

  const technicalRaw = await findAndCollect(page);
  if (technicalRaw === null) {
    out({ ok: false, code: 'diprove_no_results', message: `No se encontraron registros DIPROVE para ${placa}.`, data: null });
    process.exit(0);
  }

  const peritajeRaw = await collectRawValues(page, 'RESULTADO DEL PERITAJE');
  const placaEncontrada = technicalRaw['78'] ?? null;

  await clickTab(page, 'FOTO DEL VEHICULO');
  const images = await page.locator('img').evaluateAll((els) => els
    .map((el) => ({ src: el.getAttribute('src') ?? '', alt: el.getAttribute('alt') ?? '', width: el.naturalWidth, height: el.naturalHeight }))
    .filter((el) => el.src && !el.src.startsWith('data:'))
    .slice(0, 20)).catch(() => []);

  const tabToKey = {
    AUTENTICIDAD: 'autenticidad',
    'REVENIDO QUIMICO': 'revendido_quimico',
    TRANSFERENCIA: 'transferencia',
    'INSCRIPCION NUEVA': 'inscripcion',
    'CAMBIO DE COLOR': 'cambio_color',
    'CAMBIO DE MOTOR': 'cambio_motor',
    'SIN VALORADOS': 'sin_valorados',
  };
  const pestanas = {};
  let previousContent = null;
  for (const [label, key] of Object.entries(tabToKey)) {
    const content = await clickTabAndReadContent(page, label, previousContent);
    pestanas[key] = content;
    if (content !== null) {
      previousContent = content;
    }
  }
  if (Object.values(pestanas).every((content) => content === null)) {
    const detailFallback = clean(technicalRaw['168'] || peritajeRaw['168'] || '');
    if (detailFallback) {
      pestanas.revendido_quimico = detailFallback;
    }
  }

  const bodyFinal = clean(await page.locator('body').innerText().catch(() => ''));

  out({
    ok: true,
    code: null,
    message: 'Consulta DIPROVE obtenida desde WebDirect.',
    data: {
      placa,
      placa_encontrada: placaEncontrada,
      clase: technicalRaw['89'] || null,
      anio: technicalRaw['92'] || null,
      marca: technicalRaw['93'] || null,
      chasis_vin: technicalRaw['94'] || null,
      motor: technicalRaw['95'] || null,
      tipo: technicalRaw['97'] || null,
      color: technicalRaw['99'] || null,
      industria: technicalRaw['98'] || null,
      datos_tecnicos: {
        chasis_vin: technicalRaw['94'] || null,
        marca: technicalRaw['93'] || null,
        anio: technicalRaw['92'] || null,
        motor: technicalRaw['95'] || null,
        tipo: technicalRaw['97'] || null,
        color: technicalRaw['99'] || null,
        industria: technicalRaw['98'] || null,
        clase: technicalRaw['89'] || null,
      },
      resultado_peritaje: {
        regional: peritajeRaw['103'] || null,
        tipo_documento: peritajeRaw['102'] || null,
        lugar_trabajo: peritajeRaw['104'] || null,
        nombre_tecnico: peritajeRaw['126'] || null,
        dia: peritajeRaw['106'] || null,
        fecha: peritajeRaw['105'] || null,
        mes: peritajeRaw['107'] || null,
        anio: peritajeRaw['108'] || null,
        solicitante: peritajeRaw['113'] || null,
        tipo_observacion: peritajeRaw['128'] || null,
      },
      foto: images[0] ?? null,
      pestanas_inferiores: pestanas,
      raw_payload: {
        page_title: await page.title().catch(() => ''),
        page_url: page.url(),
        body_excerpt: bodyFinal.slice(0, 5000),
        technical_values: technicalRaw,
        peritaje_values: peritajeRaw,
        images,
      },
    },
  });
} catch (error) {
  out({
    ok: false,
    code: 'diprove_adapter_error',
    message: error instanceof Error ? error.message : String(error),
    data: null,
  });
} finally {
  if (browser) {
    await browser.close().catch(() => {});
  }
}
