import { describe, expect, it } from 'vitest';
import { BestiaryPackFileTreeService } from '@/modules/Roleplay/Bestiary/Service/BestiaryPackFileTreeService';
import { BestiarySectionTreeService } from '@/modules/Roleplay/Bestiary/Service/BestiarySectionTreeService';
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
