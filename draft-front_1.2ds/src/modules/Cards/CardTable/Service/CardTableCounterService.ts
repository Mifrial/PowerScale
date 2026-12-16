import type { ManifestTokenType } from '@/modules/Cards/Card/Dto/ManifestTokenType';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';
import type { CounterTargetType } from '@/modules/Cards/CardTable/Enum/CounterTargetType';

/**
 * Подписи и опции типов счётчиков из tokenTypes манифеста.
 */
export class CardTableCounterService {
  /**
   * Активные типы жетонов манифеста.
   *
   * @param manifest Манифест.
   */
  getActiveTokenTypes(manifest: RuleSetManifest): ManifestTokenType[] {
    return manifest.tokenTypes.filter((tokenType) => tokenType.active !== false);
  }

  /**
   * Подпись типа счётчика с фолбэком на код.
   *
   * @param manifest Манифест.
   * @param type Код типа.
   */
  getTypeLabel(manifest: RuleSetManifest, type: string): string {
    const found = manifest.tokenTypes.find((tokenType) => tokenType.code === type);

    return found?.title ?? type;
  }

  /**
   * Опции добавления типа для цели, кроме уже добавленных.
   *
   * @param manifest Манифест.
   * @param existingTypes Уже добавленные типы.
   */
  getAvailableTypes(manifest: RuleSetManifest, existingTypes: string[]): { code: string; title: string }[] {
    const used = new Set(existingTypes);

    return this.getActiveTokenTypes(manifest)
      .filter((tokenType) => !used.has(tokenType.code))
      .map((tokenType) => ({ code: tokenType.code, title: tokenType.title }));
  }

  /**
   * Сортирует счётчики по типу ASC.
   *
   * @param counters Счётчики.
   */
  sortCounters(counters: Counter[]): Counter[] {
    return [...counters].sort((left, right) => left.type.localeCompare(right.type));
  }

  /**
   * Группирует счётчики по типу.
   *
   * @param counters Счётчики.
   */
  groupByType(counters: Counter[]): Map<string, Counter[]> {
    const grouped = new Map<string, Counter[]>();
    counters.forEach((counter) => {
      const list = grouped.get(counter.type) ?? [];
      list.push(counter);
      grouped.set(counter.type, list);
    });

    return grouped;
  }

  /**
   * Ключ цели счётчика.
   *
   * @param targetType Вид цели.
   * @param targetId Id цели.
   */
  getTargetKey(targetType: CounterTargetType, targetId: number | null): string {
    return `${targetType}:${targetId ?? ''}`;
  }
}
