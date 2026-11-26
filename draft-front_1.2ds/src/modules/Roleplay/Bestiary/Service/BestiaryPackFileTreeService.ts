import type { BestiaryPackContentFilter } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackContentFilter';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import type { BestiarySectionTreeService } from '@/modules/Roleplay/Bestiary/Service/BestiarySectionTreeService';

/**
 * Навигация по «папкам» (разделам) и «файлам» (вхождениям существ).
 *
 * Раздел — общий для пака, вхождение привязано к вариации. Сервис строит
 * содержимое одной папки и путь к ней, не меняя данные.
 */
export class BestiaryPackFileTreeService {
  constructor(private readonly sectionTree: BestiarySectionTreeService) {}

  /** Дочерние разделы одной папки (null — корень). */
  childSections(sections: BestiarySection[], parentCode: string | null): BestiarySection[] {
    return sections
      .filter((section) => section.parentCode === parentCode)
      .sort((left, right) => left.sortOrder - right.sortOrder || left.name.localeCompare(right.name));
  }

  /** Существа, лежащие прямо в папке выбранной вариации. */
  entriesInSection(
    entries: BestiaryPackCreature[],
    variationId: number | null,
    sectionCode: string | null,
  ): BestiaryPackCreature[] {
    if (variationId === null) return [];

    return entries
      .filter((entry) => entry.variationId === variationId && entry.sectionCode === sectionCode)
      .sort((left, right) => left.sortOrder - right.sortOrder || left.creatureName.localeCompare(right.creatureName));
  }

  /** Сколько существ в папке с учётом вложенных разделов. */
  totalCount(
    sections: BestiarySection[],
    entries: BestiaryPackCreature[],
    variationId: number | null,
    sectionCode: string,
  ): number {
    if (variationId === null) return 0;
    const codes = new Set(this.sectionTree.descendantCodes(sections, sectionCode));

    return entries.filter(
      (entry) => entry.variationId === variationId && entry.sectionCode !== null && codes.has(entry.sectionCode),
    ).length;
  }

  /** Содержимое папки текущего уровня с учётом фильтра. */
  filterContent(
    sections: BestiarySection[],
    entries: BestiaryPackCreature[],
    variationId: number | null,
    sectionCode: string | null,
    filter: BestiaryPackContentFilter,
  ): { sections: BestiarySection[]; entries: BestiaryPackCreature[] } {
    const childSections = this.childSections(sections, sectionCode);
    const childEntries = this.entriesInSection(entries, variationId, sectionCode);
    if (filter.name === '' && filter.description === null) {
      return { sections: childSections, entries: childEntries };
    }

    return {
      sections: childSections.filter(
        (section) =>
          this.sectionNameMatches(section, filter) ||
          this.sectionDescriptionMatches(section, filter) ||
          this.matchingCount(sections, entries, variationId, section.code, filter) > 0,
      ),
      entries: childEntries.filter((entry) => this.entryNameMatches(entry, filter)),
    };
  }

  /** Сколько подходящих существ лежит в папке и её подпапках. */
  matchingCount(
    sections: BestiarySection[],
    entries: BestiaryPackCreature[],
    variationId: number | null,
    sectionCode: string | null,
    filter: BestiaryPackContentFilter,
  ): number {
    if (variationId === null) return 0;
    const codes = sectionCode === null ? null : new Set(this.sectionTree.descendantCodes(sections, sectionCode));

    return entries.filter(
      (entry) =>
        entry.variationId === variationId &&
        (codes === null ? entry.sectionCode === null : entry.sectionCode !== null && codes.has(entry.sectionCode)) &&
        this.entryNameMatches(entry, filter),
    ).length;
  }

  /** Сколько подходящих существ лежит в вариации во всех разделах, включая корень. */
  variationCreatureCount(
    entries: BestiaryPackCreature[],
    variationId: number | null,
    filter: BestiaryPackContentFilter,
  ): number {
    if (variationId === null) return 0;

    return entries.filter((entry) => entry.variationId === variationId && this.entryNameMatches(entry, filter)).length;
  }

  /** Раздел совпал с поиском по названию. */
  sectionNameMatches(section: BestiarySection, filter: BestiaryPackContentFilter): boolean {
    return filter.name !== '' && section.name.toLowerCase().includes(filter.name);
  }

  /** Раздел совпал с поиском по описанию. */
  sectionDescriptionMatches(section: BestiarySection, filter: BestiaryPackContentFilter): boolean {
    if (filter.description === null) return false;
    const description = section.description.toLowerCase();

    return filter.description.exact
      ? description === filter.description.value
      : description.includes(filter.description.value);
  }

  /** Существо совпало с поиском по имени; без поиска по именам подходят все. */
  entryNameMatches(entry: BestiaryPackCreature, filter: BestiaryPackContentFilter): boolean {
    return filter.name === '' || entry.creatureName.toLowerCase().includes(filter.name);
  }

  /** Путь от корня до папки. */
  path(sections: BestiarySection[], code: string | null): BestiarySection[] {
    if (code === null) return [];
    const byCode = new Map(sections.map((section) => [section.code, section]));
    const parts: BestiarySection[] = [];
    const visited = new Set<string>();
    let current = byCode.get(code) ?? null;
    while (current && !visited.has(current.code)) {
      visited.add(current.code);
      parts.unshift(current);
      current = current.parentCode === null ? null : (byCode.get(current.parentCode) ?? null);
    }

    return parts;
  }

  /** Родительская папка или null для корня. */
  parentCode(sections: BestiarySection[], code: string | null): string | null {
    if (code === null) return null;

    return sections.find((section) => section.code === code)?.parentCode ?? null;
  }
}
