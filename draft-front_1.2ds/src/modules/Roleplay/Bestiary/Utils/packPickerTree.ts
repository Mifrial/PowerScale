import type { BestiaryPackContentFilter } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackContentFilter';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import { bestiaryPackFileTreeService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiaryPackFileTreeService';
import { creatureCountLabel } from '@/modules/Roleplay/Bestiary/Utils/creatureCountLabel';

/** Папка раздела в пикере: название, иконка и число подходящих существ. */
export interface PackPickerFolder {
  code: string;
  name: string;
  icon: string;
  countLabel: string;
}

/** Лист дерева — существо подключённой вариации. */
export interface PackPickerCreature {
  creatureId: number;
  variationId: number;
  name: string;
}

/** Фильтр слайдера выбора: свободный поиск, набор и описание раздела. */
export interface PackPickerTreeFilter {
  q: string;
  variationId: number | null;
  description: { value: string; exact: boolean } | null;
}

/** Содержимое одной папки и путь к ней. */
export interface PackPickerContent {
  folders: PackPickerFolder[];
  creatures: PackPickerCreature[];
  path: BestiarySection[];
  parentCode: string | null;
  emptyText: string;
}

function folderCountLabel(
  view: BestiaryPackView,
  variationId: number,
  section: BestiarySection,
  filter: BestiaryPackContentFilter,
): string {
  const count = bestiaryPackFileTreeService.matchingCount(
    view.sections,
    view.creatures,
    variationId,
    section.code,
    filter,
  );
  if (filter.name === '') return creatureCountLabel(count);
  if (count > 0) return `Найдено: ${creatureCountLabel(count)}`;

  return bestiaryPackFileTreeService.sectionNameMatches(section, filter)
    ? 'Совпадение по названию'
    : 'Совпадение по описанию';
}

/** Строит содержимое папки пикера из уже загруженного набора. */
export function packPickerContent(
  view: BestiaryPackView,
  variationId: number,
  sectionCode: string | null,
  filter: BestiaryPackContentFilter,
): PackPickerContent {
  const content = bestiaryPackFileTreeService.filterContent(
    view.sections,
    view.creatures,
    variationId,
    sectionCode,
    filter,
  );
  const folders = content.sections.map((section) => ({
    code: section.code,
    name: section.name,
    icon: section.icon,
    countLabel: folderCountLabel(view, variationId, section, filter),
  }));
  const creatures = content.entries.map((entry) => ({
    creatureId: entry.creatureId,
    variationId: entry.variationId,
    name: entry.creatureName || `Существо #${entry.creatureId}`,
  }));
  let emptyText = '';
  if (folders.length === 0 && creatures.length === 0) {
    emptyText =
      filter.name !== ''
        ? 'Ничего не найдено'
        : sectionCode === null
          ? 'В наборе пока нет папок и существ'
          : 'Папка пуста';
  }

  return {
    folders,
    creatures,
    path: bestiaryPackFileTreeService.path(view.sections, sectionCode),
    parentCode: bestiaryPackFileTreeService.parentCode(view.sections, sectionCode),
    emptyText,
  };
}
