import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';

/**
 * Подписи типа колоды, владельца и предупреждения о выключенной системе/режиме.
 */
export class CardDeckViewService {
  /**
   * Подпись типа колоды.
   *
   * @param record Запись системы правил или null.
   * @param deck Колода.
   */
  getTypeLabel(record: RuleSetRecord | null, deck: CardDeck): string {
    const rulesetTitle = record?.manifest.title ?? deck.ruleset;
    const mode = record?.manifest.modes.find((entry) => entry.code === deck.mode);

    return `${rulesetTitle} · ${mode?.title ?? deck.mode}`;
  }

  /**
   * Признак выключенной системы правил.
   *
   * @param record Запись системы правил или null.
   */
  isRulesetDisabled(record: RuleSetRecord | null): boolean {
    return record === null || !record.active;
  }

  /**
   * Признак выключенного режима.
   *
   * @param record Запись системы правил или null.
   * @param mode Код режима.
   */
  isModeDisabled(record: RuleSetRecord | null, mode: string): boolean {
    const found = record?.manifest.modes.find((entry) => entry.code === mode);

    return !found || found.active === false;
  }

  /**
   * Признак выключенного типа колоды.
   *
   * @param record Запись системы правил или null.
   * @param deck Колода.
   */
  isTypeDisabled(record: RuleSetRecord | null, deck: CardDeck): boolean {
    return this.isRulesetDisabled(record) || this.isModeDisabled(record, deck.mode);
  }

  /**
   * Подпись владельца.
   *
   * @param deck Колода.
   * @param currentUserId Id текущего пользователя.
   */
  getOwnerLabel(deck: CardDeck, currentUserId: number | null | undefined): string {
    return deck.ownerId === currentUserId ? 'Моя колода' : `Владелец #${deck.ownerId}`;
  }
}
