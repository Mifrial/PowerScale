import { describe, expect, it } from 'vitest';
import type { BestiaryPackContentFilter } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackContentFilter';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import { packPickerContent } from '@/modules/Roleplay/Bestiary/Utils/packPickerTree';

function section(code: string, name: string, parentCode: string | null, sortOrder = 0): BestiarySection {
  return { id: 1, code, name, description: '', parentCode, sortOrder, icon: '' };
}

function entry(
  variationId: number,
  creatureId: number,
  creatureName: string,
  sectionCode: string | null,
): BestiaryPackCreature {
  return { id: creatureId, variationId, creatureId, sectionCode, sortOrder: 0, creatureName };
}

function view(sections: BestiarySection[], creatures: BestiaryPackCreature[]): BestiaryPackView {
  return { sections, creatures } as unknown as BestiaryPackView;
}

const noFilter: BestiaryPackContentFilter = { name: '', description: null };

describe('packPickerTree', () => {
  it('показывает папки и существ только выбранной вариации', () => {
    const sections = [section('rank', 'Рядовые', null), section('boss', 'Боссы', 'rank')];
    const content = packPickerContent(
      view(sections, [entry(10, 2, 'Волк', 'boss'), entry(11, 3, 'Медведь', 'rank'), entry(10, 4, 'Разбойник', null)]),
      10,
      null,
      noFilter,
    );

    expect(content.folders.map((folder) => folder.code)).toEqual(['rank']);
    expect(content.folders[0]?.countLabel).toBe('1 существо');
    expect(content.creatures.map((creature) => creature.name)).toEqual(['Разбойник']);
    expect(content.emptyText).toBe('');
  });

  it('поиск сохраняет папку с совпадением во вложенном разделе', () => {
    const sections = [section('rank', 'Рядовые', null), section('boss', 'Боссы', 'rank')];
    const content = packPickerContent(
      view(sections, [entry(10, 2, 'Волк', 'boss'), entry(10, 3, 'Медведь', 'rank')]),
      10,
      null,
      { name: 'волк', description: null },
    );

    expect(content.folders).toEqual([{ code: 'rank', name: 'Рядовые', icon: '', countLabel: 'Найдено: 1 существо' }]);
    expect(content.creatures).toEqual([]);
  });

  it('возвращает путь, родителя и пустую подсказку', () => {
    const sections = [section('rank', 'Рядовые', null), section('boss', 'Боссы', 'rank')];
    const content = packPickerContent(view(sections, []), 10, 'boss', noFilter);

    expect(content.path.map((item) => item.name)).toEqual(['Рядовые', 'Боссы']);
    expect(content.parentCode).toBe('rank');
    expect(content.emptyText).toBe('Папка пуста');
  });

  it('пустой набор без поиска объясняет, где взять существа', () => {
    const content = packPickerContent(view([], []), 10, null, noFilter);

    expect(content.emptyText).toBe('В наборе пока нет папок и существ');
  });
});
