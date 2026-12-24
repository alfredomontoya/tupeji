import type { DeudaCriterio } from "../search/deudaOptions.js";

export type DeudaFila = {
  gestion: string;
  detalle: string;
  importe_determinado: string;
  descuento: string;
  importe_a_pagar: string;
  condonaciones_otros: string;
  importe_final: string;
};

export type DeudaResult = {
  criterio: DeudaCriterio;
  identificador: string;
  identificacion: Record<string, string>;
  tecnica: Record<string, string>;
  filas: DeudaFila[];
  total: string;
  notas: string[];
  placa_duplicada: boolean;
};

const ACCENTS: Record<string, string> = { "\u00C1":"A","\u00C9":"E","\u00CD":"I","\u00D3":"O","\u00DA":"U","\u00D1":"N","\u00DC":"U","\u00C7":"C" };
const HTML_ENTITIES: Record<string, string> = {
  amp: "&", lt: "<", gt: ">", quot: '"', apos: "'", nbsp: " ",
  aacute: "\u00e1", eacute: "\u00e9", iacute: "\u00ed", oacute: "\u00f3", uacute: "\u00fa",
  ntilde: "\u00f1", uuml: "\u00fc", ccedil: "\u00e7",
  Aacute: "\u00C1", Eacute: "\u00C9", Iacute: "\u00CD", Oacute: "\u00D3", Uacute: "\u00DA",
  Ntilde: "\u00D1", Uuml: "\u00DC", Ccedil: "\u00C7",
};

function decodeHtmlEntities(value: string): string {
  return value
    .replace(/&#x([0-9a-f]+);/gi, (_, hex: string) => String.fromCodePoint(parseInt(hex, 16)))
    .replace(/&#([0-9]+);/g, (_, dec: string) => String.fromCodePoint(Number(dec)))
    .replace(/&([a-z]+);?/gi, (match, name: string) => HTML_ENTITIES[name] ?? HTML_ENTITIES[name.toLowerCase()] ?? match);
}

function normText(raw: string): string {
  const text = decodeHtmlEntities(raw.replace(/<[^>]+>/g, " ")).replace(/\u00A0/g, " ").replace(/\s+/g, " ").trim();
  return text === "--" ? "" : text;
}

function normKey(raw: string): string {
  return normText(raw).toUpperCase().split("").map((c) => ACCENTS[c] ?? c).join("").replace(/[^A-Z0-9]+/g, " ").trim();
}

const COLUMNS: Record<string, keyof DeudaFila> = {
  "GESTION": "gestion",
  "DETALLE": "detalle",
  "IMPORTE DETERMINADO BS": "importe_determinado",
  "DESCUENTO BS": "descuento",
  "IMPORTE A PAGAR BS": "importe_a_pagar",
  "CONDONACIONES OTROS BS": "condonaciones_otros",
  "IMPORTE FINAL A PAGAR BS": "importe_final",
};

/** Extrae pares etiqueta/valor de los paneles "Datos Identificación Vehículo" y "Datos Técnicos". */
function extractPanelPairs(html: string, heading: string): Record<string, string> {
  const start = html.search(new RegExp(`<h3[^>]*>\\s*${heading.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")}`, "i"));
  if (start < 0) return {};
  const nextPanel = html.indexOf('class="panel panel-primary"', start + heading.length);
  const chunk = html.slice(start, nextPanel > 0 ? nextPanel : start + 20000);
  const pairs: Record<string, string> = {};
  const pairRe = /<div class="[^"]*control-label"[^>]*>\s*<label[^>]*>([\s\S]*?)<\/label>[\s\S]*?<\/div>\s*<div class="[^"]*form-control-static"[^>]*>([\s\S]*?)<\/div>/gi;
  let match: RegExpExecArray | null;
  while ((match = pairRe.exec(chunk))) {
    const label = normText(match[1]);
    if (!label) continue;
    const values = [...match[2].matchAll(/<label([^>]*)>([\s\S]*?)<\/label>/gi)]
      .filter((labelMatch) => !/display\s*:\s*none/i.test(labelMatch[1] ?? ""))
      .map((labelMatch) => normText(labelMatch[2]))
      .filter(Boolean);
    if (values.length > 0) pairs[label] = values[0];
  }
  return pairs;
}

/** Parsea el HTML completo de ConsultaDeuda.jsf (Detalle Deuda) de RUAT. */
export function parseDeudaHtml(html: string, criterio: DeudaCriterio, identificador: string): DeudaResult {
  const identificacion = extractPanelPairs(html, "Datos Identificación Vehículo");
  const tecnica = extractPanelPairs(html, "Datos Técnicos");

  const tableMatch = html.match(/<table[^>]*role=["']grid["'][^>]*>([\s\S]*?)<\/table>/i);
  const filas: DeudaFila[] = [];
  if (tableMatch) {
    const table = tableMatch[1];
    const thead = table.match(/<thead[^>]*>([\s\S]*?)<\/thead>/i)?.[1] ?? "";
    const headers = [...thead.matchAll(/<th[^>]*>([\s\S]*?)<\/th>/gi)].map((m) => COLUMNS[normKey(m[1])]);
    const tbody = table.match(/<tbody[^>]*>([\s\S]*?)<\/tbody>/i)?.[1] ?? "";
    for (const rowMatch of tbody.matchAll(/<tr[^>]*>([\s\S]*?)<\/tr>/gi)) {
      const cells = [...rowMatch[1].matchAll(/<td[^>]*>([\s\S]*?)<\/td>/gi)];
      const fila: Record<string, string> = {
        gestion: "", detalle: "", importe_determinado: "", descuento: "",
        importe_a_pagar: "", condonaciones_otros: "", importe_final: "",
      };
      cells.forEach((cell, idx) => {
        const key = headers[idx];
        if (!key) return;
        const label = cell[1].match(/<label[^>]*>([\s\S]*?)<\/label>/i)?.[1];
        const value = label !== undefined
          ? normText(label)
          : normText(cell[1].replace(/<span class="ui-column-title"[\s\S]*?<\/span>/gi, " "));
        fila[key] = value;
      });
      if (fila.gestion || fila.detalle) filas.push(fila as unknown as DeudaFila);
    }
  }

  const total = html.match(/Total a Pagar\s*\(Bs\.?\)\s*([0-9.,]+)/i)?.[1]?.trim() ?? "";
  const deudaStart = html.search(/<h3[^>]*>\s*Datos Deuda/i);
  const deudaEnd = html.indexOf("<form", deudaStart > 0 ? deudaStart : 0);
  const deudaChunk = deudaStart >= 0 ? html.slice(deudaStart, deudaEnd > deudaStart ? deudaEnd : undefined) : "";
  const notas = [...deudaChunk.matchAll(/<p[^>]*>([\s\S]*?)<\/p>/gi)]
    .map((m) => normText(m[1]))
    .filter(Boolean);

  const placaDuplicada = /var\s+nroPlaca\s*=\s*([1-9]\d*)/i.test(html);

  return { criterio, identificador, identificacion, tecnica, filas, total, notas, placa_duplicada: placaDuplicada };
}
