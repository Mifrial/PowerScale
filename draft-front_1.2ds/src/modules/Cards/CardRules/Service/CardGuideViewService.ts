import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { CardGuideLimits } from '@/modules/Cards/CardRules/Constant/CardGuideLimits';

/** Построение якорей, ссылок и сортировки разделов правил. */
export class CardGuideViewService {
  /**
   * Собирает опции селектора систем правил, добавляя выбранную выключенную систему.
   *
   * @param active Активные системы правил.
   * @param inactive Выбранная выключенная система или null.
   * @param selectedCode Код выбранной системы.
   */
  rulesetOptions(
    active: RuleSetRecord[],
    inactive: RuleSetRecord | null,
    selectedCode: string,
  ): { title: string; value: string }[] {
    const options = active.map((record) => ({ title: record.manifest.title, value: record.code }));
    if (inactive && selectedCode === inactive.code && !active.some((record) => record.code === inactive.code)) {
      options.push({ title: `${inactive.manifest.title} (выключена)`, value: inactive.code });
    }

    return options;
  }

  /**
   * Возвращает DOM-id/якорь раздела.
   *
   * @param id Идентификатор раздела.
   */
  anchor(id: number): string {
    return `${CardGuideLimits.anchorPrefix}${id}`;
  }

  /**
   * Возвращает публичную ссылку на раздел.
   *
   * @param ruleset Код системы правил.
   * @param id Идентификатор раздела.
   */
  anchorUrl(ruleset: string, id: number): string {
    return `${this.rulesetUrl(ruleset)}#${this.anchor(id)}`;
  }

  /**
   * Возвращает публичную ссылку на систему правил.
   *
   * @param ruleset Код системы правил.
   */
  rulesetUrl(ruleset: string): string {
    return `/cards/rules?ruleset=${encodeURIComponent(ruleset)}`;
  }

  /**
   * Проверяет, что раздел выключен.
   *
   * @param section Раздел.
   */
  isInactive(section: CardGuideSection): boolean {
    return !section.active;
  }

  /**
   * Сортирует разделы по position, id.
   *
   * @param sections Разделы.
   */
  sortSections(sections: CardGuideSection[]): CardGuideSection[] {
    return [...sections].sort((left, right) => left.position - right.position || left.id - right.id);
  }
}
