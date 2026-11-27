import { describe, expect, it } from 'vitest';
import { buildNpcRows } from '@/modules/Roleplay/Game/Utils/npcBatchRows';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';

function npc(id: number, batchId: number | null, name = `Волк #${id}`): GameNpcListItem {
  return { id, name, actualVersion: 1, tags: [], batchId, folderCode: '' };
}

describe('buildNpcRows', () => {
  it('сворачивает пачку в одну строку и не дублирует элементы', () => {
    const rows = buildNpcRows([npc(1, 7, 'Волк #1'), npc(2, 7, 'Волк #2'), npc(3, null, 'Вожак')], new Set());

    expect(rows).toHaveLength(2);
    expect(rows[0]).toMatchObject({ kind: 'batch', batchId: 7, name: 'Волк', count: 2 });
    expect(rows[1]).toMatchObject({ kind: 'npc', npc: { id: 3 } });
  });

  it('раскрывает пачку по набору id', () => {
    const rows = buildNpcRows([npc(1, 7, 'Волк #1'), npc(2, 7, 'Волк #2')], new Set([7]));

    expect(rows).toHaveLength(1);
    expect(rows[0]?.kind).toBe('batch');
    if (rows[0]?.kind === 'batch') expect(rows[0].items.map((item) => item.id)).toEqual([1, 2]);
  });

  it('сохраняет порядок первой пачки и обычных строк', () => {
    const rows = buildNpcRows(
      [npc(1, null, 'Вожак'), npc(2, 9, 'Гоблин #1'), npc(3, null, 'Страж'), npc(4, 9, 'Гоблин #2')],
      new Set(),
    );

    expect(rows.map((row) => (row.kind === 'batch' ? `batch:${row.batchId}` : `npc:${row.npc.id}`))).toEqual([
      'npc:1',
      'batch:9',
      'npc:3',
    ]);
  });
});
