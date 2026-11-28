import { describe, expect, it } from 'vitest';
import { GameNpcTagFilterService } from '@/modules/Roleplay/Game/Service/GameNpcTagFilterService';
import { ALL_NPC_FOLDERS } from '@/modules/Roleplay/Game/Constant/NpcFolder/ALL_NPC_FOLDERS';

const service = new GameNpcTagFilterService();

describe('GameNpcTagFilterService', () => {
  it('переключает код и проверяет выбор', () => {
    expect(service.toggle([], 'торговец')).toEqual(['торговец']);
    expect(service.toggle(['торговец'], 'торговец')).toEqual([]);
    expect(service.isSelected(['торговец'], 'торговец')).toBe(true);
    expect(service.isSelected([], 'торговец')).toBe(false);
  });

  it('возвращает подсказки тегов из facets', () => {
    const tags = [{ code: 'торговец', label: 'Торговец', color: '#42B883' }];
    expect(service.facetLabels({ tags })).toEqual(tags);
    expect(service.facetLabels(undefined)).toEqual([]);
  });

  it('мапит модель FilterBar в запрос списка НПС', () => {
    expect(service.toListQuery(7, { q: '  ирвинг  ', tags: ['торговец', 'наёмник'] }, '12')).toEqual({
      gameId: 7,
      query: 'ирвинг',
      tags: ['торговец', 'наёмник'],
      cursor: '12',
      limit: 50,
      withFacets: true,
    });
  });

  it('пустые значения модели не превращаются в условие', () => {
    const query = service.toListQuery(7, { q: '', tags: [] });
    expect(query.query).toBeUndefined();
    expect(query.tags).toEqual([]);
    expect(query.cursor).toBeUndefined();
    expect(query.folderCodes).toBeUndefined();
  });

  it('мапит «Без папки» в корневой код', () => {
    expect(service.toListQuery(7, { folder: '' }).folderCodes).toEqual(['']);
  });

  it('раскрывает выбранную папку до потомков', () => {
    const folders = [
      { code: 'town', name: 'Город', description: '', parentCode: '', sortOrder: 0, icon: '' },
      { code: 'tavern', name: 'Трактир', description: '', parentCode: 'town', sortOrder: 0, icon: '' },
    ];
    expect(service.toListQuery(7, { folder: 'town' }, undefined, folders).folderCodes).toEqual(['town', 'tavern']);
  });

  it('опция «Все папки» снимает фильтр', () => {
    expect(service.folderCodesOf(ALL_NPC_FOLDERS, [])).toBeUndefined();
  });

  it('определяет активный текстовый фильтр или теги', () => {
    expect(service.hasTextOrTags({})).toBe(false);
    expect(service.hasTextOrTags({ q: '   ' })).toBe(false);
    expect(service.hasTextOrTags({ tags: [] })).toBe(false);
    expect(service.hasTextOrTags({ q: 'Шаша' })).toBe(true);
    expect(service.hasTextOrTags({ tags: ['вор'] })).toBe(true);
  });
});
