import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { ManifestDeck } from '@/modules/Cards/Card/Dto/ManifestDeck';
import type { ManifestDeckSection } from '@/modules/Cards/Card/Dto/ManifestDeckSection';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardDeckEntryInput } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryInput';
import type { CardDeckEntryView } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryView';
import type { CardDeckEntriesUpdateRequest } from '@/modules/Cards/CardDeck/Dto/CardDeckEntriesUpdateRequest';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

const COUNT_MAX = 2147483647;

/**
 * Нормализация и проверка черновика состава колоды вне компонентов.
 */
export class CardDeckCompositionService {
  /**
   * Проверяет и нормализует количество копий.
   *
   * @param value Сырое значение.
   */
  normalizeCount(value: unknown): number | null {
    const parsed = typeof value === 'string' && value.trim() !== '' ? Number(value) : value;
    if (typeof parsed !== 'number' || !Number.isInteger(parsed) || parsed < 1 || parsed > COUNT_MAX) return null;

    return parsed;
  }

  /**
   * Проверяет, является ли запись stale.
   *
   * @param entry Запись состава.
   */
  isStale(entry: CardDeckEntryView): boolean {
    return !entry.definition.active || !entry.setActive;
  }

  /**
   * Можно ли менять количество записи.
   *
   * @param entry Запись состава.
   */
  canEditCount(entry: CardDeckEntryView): boolean {
    return !this.isStale(entry);
  }

  /**
   * Уже ли определение в черновике.
   *
   * @param entries Черновик.
   * @param definitionId Определение.
   */
  hasEntry(entries: CardDeckEntryInput[], definitionId: number): boolean {
    return entries.some((entry) => entry.definitionId === definitionId);
  }

  /**
   * Добавляет карту в черновик без дубля.
   *
   * @param entries Черновик.
   * @param definitionId Определение.
   * @param count Количество.
   */
  addEntry(
    entries: CardDeckEntryInput[],
    definitionId: number,
    count = 1,
    sectionCode: string | null = null,
  ): CardDeckEntryInput[] {
    const normalizedCount = this.normalizeCount(count);
    if (normalizedCount === null) return entries.map((entry) => ({ ...entry }));
    if (this.hasEntry(entries, definitionId)) return entries.map((entry) => ({ ...entry }));

    return [...entries.map((entry) => ({ ...entry })), { definitionId, count: normalizedCount, sectionCode }];
  }

  /**
   * Меняет количество записи черновика, запрещая правку stale-строки.
   *
   * @param entries Черновик.
   * @param definitionId Определение.
   * @param count Количество.
   * @param entryViews Записи detail для проверки stale.
   */
  updateCount(
    entries: CardDeckEntryInput[],
    definitionId: number,
    count: unknown,
    entryViews: CardDeckEntryView[],
  ): CardDeckEntryInput[] {
    const normalizedCount = this.normalizeCount(count);
    const view = entryViews.find((entry) => entry.definitionId === definitionId);
    if (normalizedCount === null || (view && this.isStale(view))) {
      return entries.map((entry) => ({ ...entry }));
    }

    return entries.map((entry) =>
      entry.definitionId === definitionId ? { ...entry, count: normalizedCount } : { ...entry },
    );
  }

  /**
   * Удаляет запись черновика.
   *
   * @param entries Черновик.
   * @param definitionId Определение.
   */
  removeEntry(entries: CardDeckEntryInput[], definitionId: number): CardDeckEntryInput[] {
    return entries.filter((entry) => entry.definitionId !== definitionId).map((entry) => ({ ...entry }));
  }

  /**
   * Преобразует detail в черновик.
   *
   * @param entries Записи detail.
   */
  toDraft(entries: CardDeckEntryView[]): CardDeckEntryInput[] {
    return entries.map((entry) => ({
      definitionId: entry.definitionId,
      count: entry.count,
      sectionCode: entry.sectionCode ?? null,
    }));
  }

  /**
   * Сравнивает черновик с сохранённым составом без учёта порядка.
   *
   * @param saved Сохранённый состав.
   * @param draft Черновик.
   */
  isUnchanged(saved: CardDeckEntryInput[], draft: CardDeckEntryInput[]): boolean {
    if (saved.length !== draft.length) return false;
    const savedMap = new Map(saved.map((entry) => [entry.definitionId, entry]));

    return draft.every((entry) => {
      const savedEntry = savedMap.get(entry.definitionId);

      return savedEntry?.count === entry.count && (savedEntry?.sectionCode ?? null) === (entry.sectionCode ?? null);
    });
  }

  /**
   * Собирает payload полной замены состава.
   *
   * @param deckId Колода.
   * @param entries Черновик.
   */
  buildUpdateRequest(deckId: number, entries: CardDeckEntryInput[]): CardDeckEntriesUpdateRequest {
    return {
      id: deckId,
      entries: entries.map((entry) => ({
        definitionId: entry.definitionId,
        count: entry.count,
        sectionCode: entry.sectionCode ?? null,
      })),
    };
  }

  /**
   * Возвращает описание состава колоды режима.
   *
   * @param manifest Манифест.
   * @param modeCode Режим.
   */
  getDeckConfig(manifest: RuleSetManifest, modeCode: string): ManifestDeck | null {
    return manifest.modes.find((mode) => mode.code === modeCode)?.deck ?? null;
  }

  /**
   * Проверяет соответствие карты секции.
   *
   * @param card Карта.
   * @param section Секция.
   */
  matchesSection(card: CardDefinition, section: ManifestDeckSection): boolean {
    if (section.cardTypes.length > 0 && !card.types.some((type) => section.cardTypes.includes(type))) return false;
    if (card.types.some((type) => section.excludeCardTypes.includes(type))) return false;
    for (const filter of section.fieldFilters) {
      const stored = card.fields[filter.field];
      const matches =
        typeof stored === 'number' && typeof filter.value === 'number'
          ? stored === filter.value
          : stored === filter.value;
      if (!matches) return false;
    }

    return true;
  }

  /**
   * Суммарное количество карт в секции.
   *
   * @param entries Записи.
   * @param sectionCode Секция.
   */
  sectionCount(entries: CardDeckEntryInput[], sectionCode: string): number {
    return entries
      .filter((entry) => (entry.sectionCode ?? null) === sectionCode)
      .reduce((sum, entry) => sum + entry.count, 0);
  }

  /**
   * Полнота колоды по секциям режима.
   *
   * @param manifest Манифест.
   * @param modeCode Режим.
   * @param entries Записи.
   */
  isComplete(manifest: RuleSetManifest, modeCode: string, entries: CardDeckEntryInput[]): boolean {
    const deck = this.getDeckConfig(manifest, modeCode);
    if (!deck) return true;

    return deck.sections.every((section) => {
      const count = this.sectionCount(entries, section.code);

      return count >= section.min && count <= section.max;
    });
  }

  /**
   * Возвращает безопасную view-копию определения для предпросмотра.
   *
   * @param entry Запись состава.
   */
  getPreviewDefinition(entry: CardDeckEntryView): CardDefinition {
    const view = cloneData(entry.definition);
    if (!this.isStale(entry)) return view;
    delete view.image;
    delete view.files;

    return view;
  }
}
