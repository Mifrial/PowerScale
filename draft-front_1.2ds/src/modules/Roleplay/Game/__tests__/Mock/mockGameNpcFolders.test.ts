import { describe, expect, it } from 'vitest';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';
import {
  createNpc,
  fetchNpcFolders,
  fetchNpcList,
  moveNpcToFolder,
  reorderNpc,
  saveNpcFolders,
} from '@/modules/Roleplay/Game/Mock/mockGameNpcs';

const gameId = 987;
const folders: GameNpcFolder[] = [
  { code: 'town', name: 'Город', description: '', parentCode: '', sortOrder: 0, icon: '' },
  { code: 'tavern', name: 'Трактир', description: '', parentCode: 'town', sortOrder: 0, icon: '' },
];

function visibility() {
  return [{ audience: 'all' as const, sections: ['shortDescription' as const] }];
}

describe('mockGameNpcs: папки', () => {
  it('сохраняет дерево и считает только прямое содержимое', async () => {
    await saveNpcFolders(gameId, folders);
    const npc = await createNpc(gameId, {
      name: 'Трактирщик',
      shortDescription: null,
      fullDescription: null,
      tags: [],
      visibility: visibility(),
      folderCode: 'tavern',
    });
    expect(npc.folderCode).toBe('tavern');

    const withCounts = await fetchNpcFolders(gameId, true);
    expect(withCounts.folders.map((folder) => [folder.code, folder.count])).toEqual([
      ['town', 0],
      ['tavern', 1],
    ]);
  });

  it('фильтрует список по набору кодов папок', async () => {
    const onlyTavern = await fetchNpcList({ gameId, folderCodes: ['tavern'] });
    const none = await fetchNpcList({ gameId, folderCodes: ['нет'] });

    expect(onlyTavern.items.length).toBeGreaterThan(0);
    expect(none.items).toEqual([]);
  });

  it('перенос меняет CAS, no-op не меняет и conflict отвергается', async () => {
    const npc = (await fetchNpcList({ gameId, folderCodes: ['tavern'] })).items[0];
    if (!npc) throw new Error('Нет НПС для переноса');

    const moved = await moveNpcToFolder(gameId, {
      npcId: npc.id,
      folderCode: 'town',
      expectedNpcActualVersion: npc.actualVersion,
    });
    expect(moved).toMatchObject({ folderCode: 'town', actualVersion: npc.actualVersion + 1 });

    const noop = await moveNpcToFolder(gameId, {
      npcId: npc.id,
      folderCode: 'town',
      expectedNpcActualVersion: moved.actualVersion,
    });
    expect(noop.actualVersion).toBe(moved.actualVersion);

    await expect(
      moveNpcToFolder(gameId, {
        npcId: npc.id,
        folderCode: 'tavern',
        expectedNpcActualVersion: moved.actualVersion - 1,
      }),
    ).rejects.toThrow('Конфликт версии НПС');
  });

  it('перетаскивание меняет порядок НПС внутри папки', async () => {
    await saveNpcFolders(gameId, folders);
    const data = {
      shortDescription: null,
      fullDescription: null,
      tags: [],
      visibility: visibility(),
      folderCode: 'town',
    };
    const first = await createNpc(gameId, { ...data, name: 'Первый' });
    const second = await createNpc(gameId, { ...data, name: 'Второй' });

    const result = await reorderNpc(gameId, {
      npcId: second.id,
      folderCode: 'town',
      targetNpcId: first.id,
      placement: 'before',
    });
    const orders = new Map(result.positions.map((position) => [position.npcId, position.sortOrder]));
    expect(orders.get(second.id)).toBeLessThan(orders.get(first.id) ?? Number.POSITIVE_INFINITY);

    const items = (await fetchNpcList({ gameId, folderCodes: ['town'] })).items;
    const inList = new Map(items.map((npc) => [npc.id, npc.sortOrder ?? 0]));
    expect(inList.get(second.id)).toBeLessThan(inList.get(first.id) ?? Number.POSITIVE_INFINITY);
  });

  it('удаление папки обнуляет folder_code её NPC', async () => {
    await saveNpcFolders(gameId, []);
    const rows = await fetchNpcList({ gameId });
    expect(rows.items.every((npc) => npc.folderCode === '')).toBe(true);
  });
});
