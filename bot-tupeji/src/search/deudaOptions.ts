export type DeudaCriterio = "PTA" | "POL" | "PANT" | "COPO";

export const DEUDA_CRITERIA: ReadonlyArray<{ key: DeudaCriterio; label: string; etiqueta: string; example: string }> = [
  { key: "PTA", label: "🚗 PLACA PTA", etiqueta: "PLACA PTA", example: "847EAY" },
  { key: "POL", label: "📄 PÓLIZA", etiqueta: "PÓLIZA", example: "18378095" },
  { key: "PANT", label: "↩️ PLACA ANTERIOR", etiqueta: "PLACA ANTERIOR", example: "ABC123" },
  { key: "COPO", label: "🔢 COPO", etiqueta: "COPO", example: "912345" },
];

export const DEUDA_CRITERIO_LABEL: Record<DeudaCriterio, string> = {
  PTA: "PLACA PTA",
  POL: "PÓLIZA",
  PANT: "PLACA ANTERIOR",
  COPO: "COPO",
};

const CRITERIO_ALIASES: Record<string, DeudaCriterio> = {
  PTA: "PTA",
  PLACA: "PTA",
  "PLACA PTA": "PTA",
  POL: "POL",
  POLIZA: "POL",
  "PÓLIZA": "POL",
  PANT: "PANT",
  "PLACA ANTERIOR": "PANT",
  ANTERIOR: "PANT",
  ANT: "PANT",
  COPO: "COPO",
  COP: "COPO",
};

export const DEUDA_CRITERIO_MAX_LEN: Record<DeudaCriterio, number> = {
  PTA: 8, POL: 15, PANT: 7, COPO: 12,
};

export function isDeudaCriterio(value: string): value is DeudaCriterio {
  return value === "PTA" || value === "POL" || value === "PANT" || value === "COPO";
}

export type DeudaSelection =
  | { kind: "resolved"; criterio: DeudaCriterio; identificador: string }
  | { kind: "ambiguous"; identificador: string }
  | { kind: "choose" }
  | { kind: "invalid"; message: string };

function cleanIdentifier(value: string): string {
  return value.trim().toUpperCase().replace(/[-\s]/g, "");
}

/** Detecta el criterio del portal RUAT a partir de los argumentos de /deuda. */
export function detectDeudaSelection(args: string[]): DeudaSelection {
  const parts = args.map((p) => p.trim()).filter(Boolean);
  if (parts.length === 0) return { kind: "choose" };

  // /deuda <criterio> <valor> o /deuda placa pta <valor>
  const joinedUpper = parts.join(" ").toUpperCase().replace(/[ÁÉÍÓÚÑ]/g, (c) => ({ Á: "A", É: "E", Í: "I", Ó: "O", Ú: "U", Ñ: "N" })[c] ?? c);
  for (const alias of Object.keys(CRITERIO_ALIASES).sort((a, b) => b.length - a.length)) {
    if (joinedUpper.startsWith(alias + " ")) {
      const criterio = CRITERIO_ALIASES[alias];
      const value = cleanIdentifier(joinedUpper.slice(alias.length));
      if (!/^[A-Z0-9]{3,15}$/.test(value) || value.length > DEUDA_CRITERIO_MAX_LEN[criterio]) {
        return { kind: "invalid", message: `El dato para ${DEUDA_CRITERIO_LABEL[criterio]} debe tener entre 3 y ${DEUDA_CRITERIO_MAX_LEN[criterio]} caracteres alfanuméricos, sin espacios ni guiones.` };
      }
      return { kind: "resolved", criterio, identificador: value };
    }
  }

  const raw = cleanIdentifier(parts[0]);
  // /deuda PTA847EAY, /deuda POL18378095, etc. (prefijo junto al dato)
  const prefixed = raw.match(/^(PTA|POL|PANT|COPO|COP|ANT)([A-Z0-9]{3,15})$/);
  if (prefixed) {
    const criterio = CRITERIO_ALIASES[prefixed[1]];
    if (criterio && prefixed[2].length <= DEUDA_CRITERIO_MAX_LEN[criterio]) {
      return { kind: "resolved", criterio, identificador: prefixed[2] };
    }
  }
  if (!/^[A-Z0-9]{3,15}$/.test(raw)) {
    return { kind: "invalid", message: "Formato no válido. Usá /deuda <placa | póliza | placa anterior | COPO> <dato>." };
  }

  // Placa PTA actual: 847EAY, 1234ABC, etc.
  const sinPrefijo = raw.replace(/^PTA(?=\d)/, "");
  if (/^\d{3,4}[A-Z]{2,3}$/.test(sinPrefijo)) {
    return { kind: "resolved", criterio: "PTA", identificador: sinPrefijo };
  }
  // Placa anterior al reemplaque: ABC123
  if (/^[A-Z]{3}\d{3}$/.test(raw)) {
    return { kind: "resolved", criterio: "PANT", identificador: raw };
  }
  // Número corto (3–4 cifras): COPO directo, sin doble búsqueda.
  if (/^\d{3,4}$/.test(raw)) {
    return { kind: "resolved", criterio: "COPO", identificador: raw };
  }
  // Número puro: puede ser póliza o COPO.
  if (/^\d{5,15}$/.test(raw)) {
    return { kind: "ambiguous", identificador: raw };
  }
  return { kind: "invalid", message: "No pude detectar el criterio. Elegilo con el teclado o usá /deuda <PTA|POL|PANT|COPO> <dato>." };
}
