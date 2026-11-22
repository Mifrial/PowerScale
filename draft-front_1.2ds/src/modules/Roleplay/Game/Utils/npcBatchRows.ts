import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';

/** Обычная строка списка NPC. */
export interface NpcPlainRow {
  kind: 'npc';
  npc: GameNpcListItem;
}

/** Свёрнутая пачка экземпляров существа. */
export interface NpcBatchRow {
  kind: 'batch';
  batchId: number;
  name: string;
  count: number;
  items: GameNpcListItem[];
}

/** Элемент списка NPC: строка или свёрнутая пачка. */
export type NpcListRow = NpcPlainRow | NpcBatchRow;

function batchName(items: GameNpcListItem[]): string {
  const first = items[0]?.name ?? 'Существо';

  return first.replace(/\s+#\d+$/u, '');
}

/**
 * Сворачивает NPC с одним batchId в одну строку; раскрытие задаётся набором id.
 * Порядок строк сохраняется по первому вхождению пачки.
 */
export function buildNpcRows(npcs: readonly GameNpcListItem[], expandedBatches: ReadonlySet<number>): NpcListRow[] {
  const batches = new Map<number, GameNpcListItem[]>();
  for (const npc of npcs) {
    if (npc.batchId == null) continue;
    const items = batches.get(npc.batchId) ?? [];
    items.push(npc);
    batches.set(npc.batchId, items);
  }

  const rows: NpcListRow[] = [];
  const emitted = new Set<number>();
  for (const npc of npcs) {
    if (npc.batchId == null) {
      rows.push({ kind: 'npc', npc });
      continue;
    }
    if (emitted.has(npc.batchId)) continue;
    emitted.add(npc.batchId);
    const items = batches.get(npc.batchId) ?? [];
    rows.push({
      kind: 'batch',
      batchId: npc.batchId,
      name: batchName(items),
      count: items.length,
      items: expandedBatches.has(npc.batchId) ? items : [],
    });
  }

  return rows;
}
