import { describe, expect, it } from 'vitest';
import { GameNpcTagFilterService } from '@/modules/Roleplay/Game/Service/GameNpcTagFilterService';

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
  });
});
