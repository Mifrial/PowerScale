import { describe, expect, it } from 'vitest';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import { BestiarySectionTreeService } from '@/modules/Roleplay/Bestiary/Service/BestiarySectionTreeService';

function section(code: string, parentCode: string | null = null, sortOrder = 0): BestiarySection {
  return { id: 1, code, name: code, description: '', parentCode, sortOrder, icon: '' };
}

const service = new BestiarySectionTreeService();

describe('BestiarySectionTreeService', () => {
  it('нормализует порядок соседей с нуля', () => {
    const result = service.normalize([section('b', null, 7), section('a', null, 3)]);

    expect(result.map((item) => [item.code, item.sortOrder])).toEqual([
      ['a', 3],
      ['b', 7],
    ]);
  });

  it('добавляет раздел и нумерует соседей', () => {
    const result = service.add([section('history', null, 10)], section('people'));

    expect(result.map((item) => [item.code, item.sortOrder])).toEqual([
      ['history', 0],
      ['people', 1],
    ]);
  });

  it('не добавляет дубль кода', () => {
    const result = service.add([section('history')], section('history'));

    expect(result.map((item) => item.code)).toEqual(['history']);
  });

  it('переносит раздел к другому родителю через update', () => {
    const sections = [section('history', null, 0), section('people', null, 1), section('wars', 'history', 0)];
    const result = service.update(sections, 'people', { parentCode: 'history' });

    expect(result.find((item) => item.code === 'people')?.parentCode).toBe('history');
    expect(result.find((item) => item.code === 'people')?.sortOrder).toBe(1);
    expect(result.find((item) => item.code === 'wars')?.sortOrder).toBe(0);
  });

  it('не даёт сменить родителя на собственного потомка', () => {
    const sections = [section('history', null, 0), section('wars', 'history', 0)];
    const result = service.update(sections, 'history', { parentCode: 'wars' });

    expect(result.find((item) => item.code === 'history')?.parentCode).toBeNull();
  });

  it('не удаляет раздел с дочерними', () => {
    const sections = [section('history', null, 0), section('wars', 'history', 0)];
    const result = service.remove(sections, 'history');

    expect(result.map((item) => item.code)).toEqual(['history', 'wars']);
  });

  it('удаляет лист и перенумеровывает соседей', () => {
    const sections = [section('history', null, 0), section('people', null, 1), section('places', null, 2)];
    const result = service.remove(sections, 'people');

    expect(result.map((item) => [item.code, item.sortOrder])).toEqual([
      ['history', 0],
      ['places', 1],
    ]);
  });

  it('вкладывает раздел внутрь целевого при placement child', () => {
    const result = service.drop(
      [section('history', null, 0), section('people', null, 1)],
      'people',
      'history',
      'child',
    );

    expect(result.find((item) => item.code === 'people')?.parentCode).toBe('history');
  });

  it('переносит раздел после целевого', () => {
    const result = service.drop(
      [section('history', null, 0), section('people', null, 1), section('places', null, 2)],
      'places',
      'history',
      'after',
    );

    expect(result.map((item) => item.code)).toEqual(['history', 'places', 'people']);
    expect(result.find((item) => item.code === 'places')?.parentCode).toBeNull();
  });

  it('не даёт вложить раздел в собственного потомка', () => {
    const sections = [section('history', null, 0), section('wars', 'history', 0)];
    const result = service.drop(sections, 'history', 'wars', 'child');

    expect(result.find((item) => item.code === 'history')?.parentCode).toBeNull();
  });

  it('поиск потомков возвращает сам узел и вложенные', () => {
    const sections = [
      section('history', null, 0),
      section('wars', 'history', 0),
      section('battles', 'wars', 0),
      section('people', null, 1),
    ];

    expect(service.descendantCodes(sections, 'history').sort()).toEqual(['battles', 'history', 'wars']);
  });

  it('строит путь из названий разделов', () => {
    const sections = [
      { ...section('history', null, 0), name: 'История' },
      { ...section('wars', 'history', 0), name: 'Войны' },
    ];

    expect(service.path(sections, 'wars')).toBe('История → Войны');
  });

  it('валидирует дубли, неизвестных родителей, циклы и глубину', () => {
    expect(service.validate([section('a'), section('a')])).toContain('Код раздела дублируется: a');
    expect(service.validate([section('a', 'ghost')])).toContain('Родительский раздел не найден: ghost');
    expect(service.validate([section('a', 'b'), section('b', 'a')]).join(' ')).toContain('Цикл в дереве разделов');

    let nested = section('s0');
    const deep = [nested];
    for (let index = 1; index <= 5; index++) {
      nested = section(`s${index}`, nested.code, 0);
      deep.push(nested);
    }
    expect(service.validate(deep).join(' ')).toContain('Дерево разделов глубже 5 уровней');
    expect(service.validate([section('a'), section('b', 'a')])).toEqual([]);
  });
});
