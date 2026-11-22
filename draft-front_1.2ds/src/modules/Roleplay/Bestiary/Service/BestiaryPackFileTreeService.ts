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
