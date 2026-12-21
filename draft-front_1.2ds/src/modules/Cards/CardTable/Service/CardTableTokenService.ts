import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardTableOverrideInput } from '@/modules/Cards/CardTable/Dto/Request/CardTableOverrideInput';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';

/**
 * Форма создания фишки/копии и маркер уничтожения в конце хода.
 */
export class CardTableTokenService {
  /**
   * Ошибка выбора источника или null.
   *
   * @param definitionId Определение.
   * @param sourceInstanceId Исходный экземпляр.
   */
  validateSourceChoice(
    definitionId: number | null | undefined,
    sourceInstanceId: number | null | undefined,
  ): string | null {
    const hasDefinition = definitionId !== null && definitionId !== undefined;
    const hasSource = sourceInstanceId !== null && sourceInstanceId !== undefined;
    if (hasDefinition === hasSource) {
      return hasDefinition
        ? 'Выберите что-то одно: определение или исходную карту'
        : 'Укажите определение или исходную карту';
    }

    return null;
  }

  /**
   * Доступные зоны-цели, кроме колоды.
   *
   * @param detail Стол.
   * @param userId Актор.
   */
  getTargetZones(detail: CardTableDetail, userId: number | null | undefined): CardTableZone[] {
    if (detail.table.status !== 'running') return [];

    return detail.zones.filter(
      (zone) => !zone.hidden && zone.kind !== 'deck' && cardTableViewService.canUseZone(detail, zone, userId),
    );
  }

  /**
   * Видимые карты-исходники для копии.
   *
   * @param detail Стол.
   * @param userId Актор.
   */
  getCopySources(
    detail: CardTableDetail,
    userId: number | null | undefined,
  ): { card: CardInstanceView; zone: CardTableZone }[] {
    if (detail.table.status !== 'running') return [];
    const sources: { card: CardInstanceView; zone: CardTableZone }[] = [];
    detail.zones.forEach((zone) => {
      if (zone.hidden) return;
      zone.cards.forEach((card) => {
        if (card.hidden || card.definitionId === null) return;
        if (!cardTableViewService.canActOnCard(detail, card, zone, userId)) return;
        sources.push({ card, zone });
      });
    });

    return sources;
  }

  /**
   * Фишка не переживает выход с поля боя: такой перенос выполняется удалением.
   *
   * @param card Экземпляр.
   * @param target Целевая зона.
   */
  shouldDestroyOnMove(card: Pick<CardInstanceView, 'isToken'>, target: Pick<CardTableZone, 'kind'>): boolean {
    return card.isToken && target.kind !== 'battlefield';
  }

  /**
   * Установлен ли маркер уничтожения в конце хода.
   *
   * @param card Экземпляр.
   */
  isDestroyMarked(card: Pick<CardInstanceView, 'overrides'>): boolean {
    return card.overrides.some(
      (override) => override.field === CARD_TABLE_LIMITS.destroyMarkerField && override.value === true,
    );
  }

  /**
   * Вход оверрайда маркера уничтожения.
   *
   * @param until Подпись срока.
   */
  buildDestroyOverride(until = 'end_of_turn'): CardTableOverrideInput {
    return { field: CARD_TABLE_LIMITS.destroyMarkerField, value: true, until };
  }
}
