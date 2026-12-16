import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableChatAttachment } from '@/modules/Cards/CardTable/Dto/Chat/CardTableChatAttachment';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import { CARD_TABLE_CHAT_LABELS } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_LABELS';

/** Ссылки вложения журнала стола: формат openEntity и поиск только видимой карты. */
export class CardTableChatNavigationService {
  /**
   * Строит ключ openEntity по вложению.
   *
   * @param attachment Публичный payload.
   */
  buildEntityRef(attachment: CardTableChatAttachment): string {
    if (attachment.cardId === undefined) return `cardTable:${attachment.tableId}`;

    return `cardTable:${attachment.tableId}:${attachment.cardId}`;
  }

  /**
   * Разбирает ключ openEntity; чужой или битый ключ — null.
   *
   * @param ref Ключ сущности.
   */
  parseEntityRef(ref: string): CardTableChatAttachment | null {
    const parts = ref.split(':');
    if (parts.length < 2 || parts.length > 3 || parts[0] !== 'cardTable') return null;
    const tableId = this.parsePositiveInt(parts[1]);
    if (tableId === null) return null;
    if (parts.length === 2) return { tableId };
    const cardId = this.parsePositiveInt(parts[2]);
    if (cardId === null) return null;

    return { tableId, cardId };
  }

  /**
   * Ищет карту только среди видимых карт текущего detail.
   *
   * @param detail Снимок стола.
   * @param cardId Id карты.
   */
  findVisibleCard(detail: CardTableDetail, cardId: number): CardInstanceView | null {
    for (const zone of detail.zones) {
      if (zone.hidden) continue;
      const card = zone.cards.find((entry) => entry.id === cardId && !entry.hidden);
      if (card) return card;
    }

    return null;
  }

  /**
   * Подпись вложения без имён карт.
   *
   * @param attachment Публичный payload.
   */
  describe(attachment: CardTableChatAttachment): string {
    return attachment.cardId === undefined
      ? CARD_TABLE_CHAT_LABELS.attachmentTable
      : CARD_TABLE_CHAT_LABELS.attachmentCard;
  }

  /**
   * Разбирает положительный целый id.
   *
   * @param raw Строка id.
   */
  private parsePositiveInt(raw: string | undefined): number | null {
    if (raw === undefined || !/^\d+$/.test(raw)) return null;
    const value = Number(raw);

    return Number.isInteger(value) && value > 0 ? value : null;
  }
}
