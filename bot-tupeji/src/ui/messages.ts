import type { DeudaResult } from "../integrations/ruatDeudaDirect.js";

export function escapeHtml(value: string): string {
  return value
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;");
}

function shortDeudaDetalle(detalle: string): string {
  const d = detalle.toUpperCase();
  if (d.includes("IMPUESTO MUNICIPAL")) return "IMPUESTO MUNICIPAL";
  if (d.includes("MULTA")) return "MULTA";
  if (d.includes("FORMALIDAD")) return "MULTA FORMAL";
  return detalle.length > 20 ? detalle.slice(0, 19) + "…" : detalle;
}

function pad(value: string, width: number): string {
  return value.length >= width ? value.slice(0, width - 1) + "…" : value.padEnd(width, " ");
}

/** Resumen del detalle de deuda RUAT en vivo (datos técnicos por línea y TOTAL en la tabla). */
export function formatDeudaResult(result: DeudaResult): string {
  const { identificacion, tecnica, filas, total, notas, criterio, identificador } = result;
  const etiquetaCriterio = criterio === "PTA" ? "PLACA PTA" : criterio === "POL" ? "PÓLIZA" : criterio === "PANT" ? "PLACA ANTERIOR" : "COPO";
  const lines: string[] = [
    `💰 <b>CONSULTA DE DEUDA · RUAT</b>`,
    `<b>${escapeHtml(etiquetaCriterio)}:</b> <code>${escapeHtml(identificador)}</code>`,
    "",
    "🚗 <b>Identificación</b>",
  ];

  const idLinea = ["Placa PTA", "Póliza", "Nro. Copia Válida Placa PTA"]
    .map((key) => identificacion[key])
    .filter((value): value is string => Boolean(value));
  lines.push(idLinea.length > 0
    ? idLinea.map((value, idx) => `${idx === 0 ? "<b>Placa</b>" : idx === 1 ? "<b>Póliza</b>" : "<b>Copia</b>"}: <code>${escapeHtml(value)}</code>`).join(" · ")
    : "Sin datos de identificación.");

  const tec = (key: string): string => tecnica[key] ?? "";
  const techLines = [
    ["Clase", tec("Clase")], ["Tipo", tec("Tipo")], ["Marca", tec("Marca")], ["Modelo", tec("Modelo")],
    ["País", tec("País")], ["Servicio", tec("Servicio")], ["Color", tec("Color")],
    ["Cilindrada", tec("Cilindrada (Cc.)")], ["Nro. Puertas", tec("Nro. Puertas")], ["Tracción", tec("Tracción")],
    ["Radicatoria", tec("Radicatoria")], ["Tipo Vehículo", tec("Tipo Vehículo")],
  ]
    .filter(([, value]) => value)
    .map(([label, value]) => `<b>${escapeHtml(label)}:</b> ${escapeHtml(value.trim())}`);
  if (techLines.length > 0) {
    lines.push("", "🔧 <b>Datos técnicos</b>", ...techLines);
  }

  lines.push("", "📋 <b>Deuda por gestión (Bs.)</b>");
  if (filas.length > 0) {
    const table = [
      pad("Gestión", 8) + pad("Detalle", 20) + "Final",
      ...filas.slice(0, 25).map((f) => pad(f.gestion || "-", 8) + pad(shortDeudaDetalle(f.detalle || "-"), 20) + (f.importe_final || f.importe_a_pagar || "-")),
      ...(total ? ["-".repeat(36), pad("TOTAL", 8) + pad("", 20) + total] : []),
    ].join("\n");
    lines.push(`<pre>${escapeHtml(table)}</pre>`);
    if (filas.length > 25) lines.push(`<i>Mostrando las primeras 25 filas de ${filas.length}.</i>`);
  } else {
    lines.push("Sin filas de deuda registradas.");
  }

  lines.push("", total ? `💳 <b>TOTAL A PAGAR: Bs. ${escapeHtml(total)}</b>` : "💳 <b>Sin deuda pendiente registrada</b>");

  if (notas.length > 0) {
    const compactas: string[] = [];
    for (const nota of notas) {
      const n = nota.replace(/^\*\s*/, "").replace(/\s+/g, " ").trim();
      if (/LAM\s*1923/i.test(n) && /beneficio/i.test(n)) compactas.push("LAM 1923 (gestión 2024)");
      else if (/LAM\s*N[°º]?\s*1930/i.test(n)) compactas.push("0% descuento · LAM N° 1930");
      else if (/revisar los datos de la Proforma/i.test(n)) compactas.push("Verificar proforma antes de pagar");
      else if (/red bancaria autorizada/i.test(n)) compactas.push("Pago: red bancaria / www.ruat.gob.bo / app Tu Municipio 24/7");
    }
    const notasTexto = (compactas.length > 0 ? compactas : notas.map((n) => n.replace(/^\*\s*/, "").replace(/\s+/g, " ").trim()).filter(Boolean)).join(" • ");
    lines.push("", "📝 <b>Notas</b>", escapeHtml(notasTexto.length > 650 ? notasTexto.slice(0, 647) + "…" : notasTexto));
  }

  if (result.placa_duplicada) {
    lines.push("", "⚠️ <b>El vehículo tiene placa duplicada; verifique el número de copia.</b>");
  }
  return lines.join("\n");
}
