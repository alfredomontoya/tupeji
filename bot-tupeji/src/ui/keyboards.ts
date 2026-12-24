import { InlineKeyboard } from "grammy";

export function deudaCriterionKeyboard(sessionId: string, identificador?: string): InlineKeyboard {
  const kb = new InlineKeyboard();
  if (identificador) {
    kb.text("📄 PÓLIZA", `dcr:${sessionId}:${identificador}:POL`)
      .text("🔢 COPO", `dcr:${sessionId}:${identificador}:COPO`)
      .row()
      .text("🚗 PLACA PTA", `dcr:${sessionId}:${identificador}:PTA`)
      .text("↩️ PLACA ANTERIOR", `dcr:${sessionId}:${identificador}:PANT`)
      .row()
      .text("Cancelar", `hcancel:${sessionId}`);
    return kb;
  }
  kb.text("🚗 PLACA PTA", `dcs:${sessionId}:PTA`)
    .text("📄 PÓLIZA", `dcs:${sessionId}:POL`)
    .row()
    .text("↩️ PLACA ANTERIOR", `dcs:${sessionId}:PANT`)
    .text("🔢 COPO", `dcs:${sessionId}:COPO`)
    .row()
    .text("Cancelar", `hcancel:${sessionId}`);
  return kb;
}
