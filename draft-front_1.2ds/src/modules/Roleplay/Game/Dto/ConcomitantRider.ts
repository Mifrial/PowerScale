/** Живое сопутствующее действие участника боя. */
export interface ConcomitantRider {
  actionCode: string;
  /** Набрано ОД (или шагов хода). */
  progress: number;
  /** Требуется по живому лимиту; 0 — цель неизвестна. */
  required: number;
  /** Цель: `points` — сумма карточки, `turn` — ходы. */
  kind: 'points' | 'turn' | null;
  /** Выбранные коды каталога `effects_by_code`. */
  codes: string[];
}
