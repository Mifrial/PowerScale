import type { BestiaryPack } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPack';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';
import type { BestiaryPackAttachment } from '@/modules/Roleplay/Game/Dto/BestiaryPackAttachment';

/** Строка диалога подключения: набор и доступные вариации. */
export interface PackAttachRow {
  pack: BestiaryPack;
  variations: BestiaryPackVariation[];
  defaultVariationId: number | null;
}

/** Сводка последовательного подключения. */
export interface PackAttachSummary {
  attached: number;
  failures: string[];
}

/**
 * Наборы, к которым ещё не подключена ни одна вариация.
 * Один набор = одна вариация на игру; инвариант держится здесь, в UI.
 */
export function attachRows(
  packs: BestiaryPack[],
  views: BestiaryPackView[],
  attached: BestiaryPackAttachment[],
): PackAttachRow[] {
  const attachedPackIds = new Set(attached.map((item) => item.packId));
  const rows: PackAttachRow[] = [];
  for (const pack of packs) {
    if (!pack.active || attachedPackIds.has(pack.id)) continue;
    const view = views.find((item) => item.pack.id === pack.id);
    if (!view) continue;
    const variations = view.variations.filter((item) => item.active && item.packActive);
    if (variations.length === 0) continue;
    rows.push({ pack, variations, defaultVariationId: variations[0]?.id ?? null });
  }

  return rows;
}

/** Текст результата подключения нескольких наборов. */
export function attachSummary(attached: number, failures: string[]): string {
  const parts = [`Подключено наборов: ${attached}`];
  if (failures.length > 0) parts.push(`Не удалось: ${failures.join('; ')}`);

  return parts.join('. ');
}
