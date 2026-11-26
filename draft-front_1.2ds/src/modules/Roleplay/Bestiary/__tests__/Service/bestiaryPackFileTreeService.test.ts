import { describe, expect, it } from 'vitest';
import { BestiaryPackFileTreeService } from '@/modules/Roleplay/Bestiary/Service/BestiaryPackFileTreeService';
import { BestiarySectionTreeService } from '@/modules/Roleplay/Bestiary/Service/BestiarySectionTreeService';
import type { BestiaryPackContentFilter } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackContentFilter';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';

const service = new BestiaryPackFileTreeService(new BestiarySectionTreeService());

function section(code: string, parentCode: string | null, sortOrder: number): BestiarySection {
  return { id: sortOrder + 1, code, name: code, description: '', parentCode, sortOrder, icon: '' };
}

function entry(variationId: number, creatureId: number, sectionCode: string | null, sortOrder: number) {
  return {
    id: creatureId,
    variationId,
    creatureId,
    sectionCode,
    sortOrder,
    creatureName: `Существо ${creatureId}`,
  } satisfies BestiaryPackCreature;
}

const sections: BestiarySection[] = [
  section('b', null, 1),
  section('a', null, 0),
  section('a1', 'a', 0),
  section('a1x', 'a1', 0),
];

const entries: BestiaryPackCreature[] = [
  entry(10, 1, 'a', 1),
  entry(10, 2, 'a1', 0),
  entry(10, 3, 'a1x', 0),
  entry(10, 4, 'b', 0),
  entry(10, 5, null, 0),
  entry(11, 6, 'a', 0),
];

describe('bestiaryPackFileTreeService', () => {
  it('показывает дочерние разделы только текущей папки', () => {
    expect(service.childSections(sections, null).map((item) => item.code)).toEqual(['a', 'b']);
    expect(service.childSections(sections, 'a').map((item) => item.code)).toEqual(['a1']);
    expect(service.childSections(sections, 'a1').map((item) => item.code)).toEqual(['a1x']);
  });

  it('отдаёт существа только выбранной вариации и папки', () => {
    expect(service.entriesInSection(entries, 10, 'a').map((item) => item.creatureId)).toEqual([1]);
    expect(service.entriesInSection(entries, 10, null).map((item) => item.creatureId)).toEqual([5]);
    expect(service.entriesInSection(entries, 11, 'a').map((item) => item.creatureId)).toEqual([6]);
  });

  it('считает существ папки с вложенными разделами', () => {
    expect(service.totalCount(sections, entries, 10, 'a')).toBe(3);
    expect(service.totalCount(sections, entries, 10, 'a1')).toBe(2);
    expect(service.totalCount(sections, entries, 11, 'a')).toBe(1);
  });

  it('строит путь и родителя папки', () => {
    expect(service.path(sections, 'a1x').map((item) => item.code)).toEqual(['a', 'a1', 'a1x']);
    expect(service.path(sections, null)).toEqual([]);
    expect(service.parentCode(sections, 'a1')).toBe('a');
    expect(service.parentCode(sections, 'a')).toBeNull();
  });
});

describe('bestiaryPackFileTreeService — фильтр содержимого', () => {
  function namedSection(code: string, name: string, description: string, parentCode: string | null): BestiarySection {
    return { id: code.length, code, name, description, parentCode, sortOrder: 0, icon: '' };
  }

  function namedEntry(creatureId: number, sectionCode: string | null, name: string): BestiaryPackCreature {
    return { id: creatureId, variationId: 10, creatureId, sectionCode, sortOrder: 0, creatureName: name };
  }

  function filter(name = '', description: BestiaryPackContentFilter['description'] = null): BestiaryPackContentFilter {
    return { name, description };
  }

  const tree = [namedSection('forest', 'Лес', '', null), namedSection('deep', 'Чаща', '', 'forest')];
  const members = [namedEntry(1, 'deep', 'Медведь'), namedEntry(2, null, 'Волк')];

  it('показывает папку-предка вместо существа из подпапки', () => {
    const query = filter('медведь');
    expect(service.filterContent(tree, members, 10, null, query)).toEqual({ sections: [tree[0]], entries: [] });
    expect(service.filterContent(tree, members, 10, 'forest', query)).toEqual({ sections: [tree[1]], entries: [] });
    expect(service.filterContent(tree, members, 10, 'deep', query).entries.map((item) => item.creatureId)).toEqual([1]);
  });

  it('считает найденных существ по всему поддереву папки', () => {
    const query = filter('медведь');
    expect(service.matchingCount(tree, members, 10, 'forest', query)).toBe(1);
    expect(service.matchingCount(tree, members, 10, 'deep', query)).toBe(1);
    expect(service.matchingCount(tree, members, 10, null, query)).toBe(0);
  });

  it('считает существ вариации во всех разделах, а не только в корне', () => {
    expect(service.variationCreatureCount(members, 10, filter())).toBe(2);
    expect(service.variationCreatureCount(members, 10, filter('медведь'))).toBe(1);
    expect(service.variationCreatureCount(members, 11, filter())).toBe(0);
  });

  it('оставляет папку, совпавшую по названию без найденных существ', () => {
    const mountain = namedSection('mountain', 'Гора', '', null);
    const query = filter('гора');
    expect(service.filterContent([mountain], members, 10, null, query).sections).toEqual([mountain]);
    expect(service.sectionNameMatches(mountain, query)).toBe(true);
    expect(service.matchingCount([mountain], members, 10, 'mountain', query)).toBe(0);
  });

  it('ищет по описанию раздела в режиме «содержит» и «равно»', () => {
    const forest = namedSection('forest', 'Лес', 'Тёмный лес', null);
    const field = namedSection('field', 'Поле', 'Луг', null);
    expect(
      service.filterContent([forest, field], members, 10, null, filter('', { value: 'лес', exact: false })).sections,
    ).toEqual([forest]);
    expect(
      service.filterContent([forest, field], members, 10, null, filter('', { value: 'тёмный лес', exact: true }))
        .sections,
    ).toEqual([forest]);
    expect(
      service.filterContent([forest, field], members, 10, null, filter('', { value: 'лес', exact: true })).sections,
    ).toEqual([]);
  });

  it('показывает совпавших существ в текущей папке', () => {
    expect(
      service.filterContent(tree, members, 10, null, filter('волк')).entries.map((item) => item.creatureId),
    ).toEqual([2]);
    expect(service.filterContent(tree, members, 10, null, filter('медведь')).entries).toEqual([]);
  });

  it('без фильтра сохраняет все папки, включая пустые', () => {
    const empty = namedSection('empty', 'Пусто', '', null);
    expect(service.filterContent(tree, members, 10, null, filter()).sections).toEqual([tree[0]]);
    expect(service.filterContent([empty], members, 10, null, filter()).sections).toEqual([empty]);
    expect(service.filterContent(tree, members, 10, null, filter()).entries).toHaveLength(1);
  });
});
