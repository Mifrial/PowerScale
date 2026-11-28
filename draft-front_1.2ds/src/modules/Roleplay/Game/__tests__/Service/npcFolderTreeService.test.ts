import { describe, expect, it } from 'vitest';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';
import { NpcFolderTreeService } from '@/modules/Roleplay/Game/Service/NpcFolderTreeService';

const service = new NpcFolderTreeService();
const folders: GameNpcFolder[] = [
  { code: 'town', name: 'Город', description: '', parentCode: '', sortOrder: 0, icon: '' },
  { code: 'tavern', name: 'Трактир', description: '', parentCode: 'town', sortOrder: 0, icon: '' },
  { code: 'cellar', name: 'Подвал', description: '', parentCode: 'tavern', sortOrder: 0, icon: '' },
  { code: 'ruins', name: 'Руины', description: '', parentCode: '', sortOrder: 1, icon: '' },
];

describe('NpcFolderTreeService', () => {
  it('строит путь, потомков и прямых детей', () => {
    expect(service.path(folders, 'cellar')).toBe('Город → Трактир → Подвал');
    expect(service.path(folders, '')).toBe('Без папки');
    expect(service.childCodes(folders, 'town')).toEqual(['tavern']);
    expect(new Set(service.descendantCodes(folders, 'town'))).toEqual(new Set(['town', 'tavern', 'cellar']));
  });

  it('считает прямой и рекурсивный счёт', () => {
    const counts = { town: 1, tavern: 2, cellar: 3, ruins: 4 };
    expect(service.countLabel(folders, counts, 'tavern')).toBe('Город → Трактир (5)');
    expect(service.countLabel(folders, counts, 'ruins')).toBe('Руины (4)');
  });

  it('передаёт conduct-у корневые папки с parentCode пустой строкой', () => {
    const items = service.toExplorerFolders(folders, { cellar: 3, ruins: 1 });
    expect(items.map((item) => item.code)).toEqual(['cellar', 'tavern', 'town', 'ruins']);
    expect(items.find((item) => item.code === 'town')?.parentCode).toBe('');
    expect(items.find((item) => item.code === 'tavern')?.parentCode).toBe('town');
    expect(items.find((item) => item.code === 'tavern')?.countLabel).toBe('Город → Трактир (3)');
  });

  it('прячет папки без совпадений, сохраняя их предков', () => {
    const counts = { cellar: 1 };
    expect(service.withMatches(folders, counts).map((item) => item.code)).toEqual(['cellar', 'tavern', 'town']);
    expect(service.withMatches(folders, {})).toEqual([]);
  });

  it('строит опции селекта с путями', () => {
    expect(service.selectOptions(folders)).toEqual([
      { label: 'Без папки', value: '' },
      { label: 'Город → Трактир → Подвал', value: 'cellar' },
      { label: 'Город → Трактир', value: 'tavern' },
      { label: 'Город', value: 'town' },
      { label: 'Руины', value: 'ruins' },
    ]);
  });

  it('мапит корень в null для TreeEditor', () => {
    const nodes = service.toNodes(folders);
    expect(nodes.find((node) => node.id === 'town')?.parentId).toBeNull();
    expect(nodes.find((node) => node.id === 'tavern')?.parentId).toBe('town');
    expect(service.fromNodes(nodes, folders).find((folder) => folder.code === 'town')?.parentCode).toBe('');
  });

  it('проверяет предел глубины и циклы', () => {
    expect(service.validate(folders)).toEqual([]);
    expect(
      service.validate([
        { code: 'a', name: 'A', description: '', parentCode: 'b', sortOrder: 0, icon: '' },
        { code: 'b', name: 'B', description: '', parentCode: 'a', sortOrder: 0, icon: '' },
      ]),
    ).toContain('Цикл в дереве папок: a');
  });

  it('не даёт папке стать потомком самой себя', () => {
    const updated = service.update(folders, 'town', { parentCode: 'cellar' });
    expect(updated.find((folder) => folder.code === 'town')?.parentCode).toBe('');
  });
});
