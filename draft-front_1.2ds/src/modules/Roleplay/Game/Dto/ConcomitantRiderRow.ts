import type { ConcomitantRiderCodeLabel } from '@/modules/Roleplay/Game/Dto/ConcomitantRiderCodeLabel';

/** Строка секции «Сопутствующие действия» на боевой карточке. */
export interface ConcomitantRiderRow {
  actionCode: string;
  /** Имя карточки действия из правил ревизии; fallback — код. */
  actionName: string;
  /** Счётчик «набрано / требуется» либо «набрано X», если цель неизвестна. */
  progressLabel: string;
  codesLabel: string;
  codes: ConcomitantRiderCodeLabel[];
}
