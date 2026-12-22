import type { CardTableSummary } from '@/modules/Cards/CardTable/Dto/CardTableSummary';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import { isSpecTokenActionId, isUnlinkActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import type { CardTableZoneActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneActionId';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';

/** Человекочитаемые подписи стола, стула, деки и статуса. */
export class CardTablePresentationService {
  getTitle(summary: Pick<CardTableSummary, 'name' | 'ruleset' | 'mode'>, records: RuleSetRecord[]): string {
    const record = records.find((entry) => entry.code === summary.ruleset) ?? null;

    return `${summary.name} · ${cardTableViewService.getTypeLabel(record, summary)}`;
  }

  getTypeLabel(record: RuleSetRecord | null, table: { ruleset: string; mode: string }): string {
    return cardTableViewService.getTypeLabel(record, table);
  }

  getTypeLabelFromManifest(manifest: RuleSetManifest, table: { mode: string }): string {
    const mode = manifest.modes.find((entry) => entry.code === table.mode);

    return `${manifest.title} · ${mode?.title ?? table.mode}`;
  }

  getStatusLabel(status: CardTableSummary['status']): string {
    return CARD_TABLE_LIMITS.statusLabels[status];
  }

  getRelationLabel(relation: CardTableSummary['relation']): string {
    return CARD_TABLE_LIMITS.relationLabels[relation];
  }

  getSeatUserLabel(seat: CardTableSeat, hotSeat = false): string {
    if (hotSeat) return `Стул ${seat.position}`;
    if (seat.isHost) return 'Хост';
    if (seat.userId !== null) return `Игрок #${seat.userId}`;
    if (seat.reservedUserId !== null) return `Резерв #${seat.reservedUserId}`;

    return 'Свободный стул';
  }

  getHotSeatLabel(): string {
    return 'Хот-сит';
  }

  getDeckLabel(
    deck: Pick<CardDeck, 'name' | 'ownerId'> | null | undefined,
    deckId: number | null,
    currentUserId: number | null | undefined,
  ): string {
    if (deckId === null) return 'Дека не выбрана';
    if (!deck) return `Дека #${deckId}`;
    const owner = deck.ownerId === currentUserId ? 'моя' : 'чужая';

    return `${deck.name} (${owner})`;
  }

  getCounterTypeLabel(manifest: RuleSetManifest, type: string): string {
    const found = manifest.tokenTypes.find((tokenType) => tokenType.code === type);

    return found?.title ?? type;
  }

  getLinkKindLabel(kind: CardLinkKind): string {
    return CARD_TABLE_LIMITS.linkKindLabels[kind];
  }

  getRoundLabel(round: number): string {
    return `Раунд ${round}`;
  }

  getTurnSeatLabel(detail: CardTableDetail): string {
    if (detail.table.turnSeatId === null) return 'Ход не назначен';
    const seat = detail.seats.find((entry) => entry.id === detail.table.turnSeatId);

    return seat ? `Ходит: стул ${seat.position}` : 'Ход не назначен';
  }

  getTokenLabel(): string {
    return 'Фишка';
  }

  getDestroyMarkerLabel(): string {
    return 'Уничтожить в конце хода';
  }

  getZoneTitle(zone: CardTableZone): string {
    return zone.title || zone.code;
  }

  getHandCountLabel(seat: CardTableSeat): string {
    return `Карт в руке: ${seat.handCount}`;
  }

  getHandCountByNumberLabel(count: number): string {
    return `Карт в руке: ${count}`;
  }

  getActiveSeatLabel(seat: CardTableSeat | null, hotSeat: boolean): string {
    if (seat === null) return 'Наблюдатель';
    if (hotSeat) return `Вы: Стул ${seat.position}`;

    return `Ваш стул: ${seat.position}`;
  }

  getTurnBoardLabel(detail: CardTableDetail, getUserName?: (seat: CardTableSeat) => string | null): string {
    if (detail.table.turnSeatId === null) return 'Ход не назначен';
    const seat = detail.seats.find((entry) => entry.id === detail.table.turnSeatId);
    if (!seat) return 'Ход не назначен';
    const name = getUserName?.(seat) ?? null;

    return name ? `Ход: ${name} (Стул ${seat.position})` : `Ход: Стул ${seat.position}`;
  }

  getCardActionLabel(id: CardTableCardActionId, card?: Pick<CardInstanceView, 'rotated' | 'faceUp'>): string {
    if (isSpecTokenActionId(id)) return 'Создать фишку';
    if (isUnlinkActionId(id)) return 'Разорвать связь';
    switch (id) {
      case 'preview':
        return 'Просмотреть карту';
      case 'move':
        return 'Переместить…';
      case 'rotate':
        return card?.rotated ? 'Развернуть' : 'Повернуть';
      case 'flip':
        return card?.faceUp ? 'Лицом вниз' : 'Лицом вверх';
      case 'playFaceDown':
        return 'Разыграть лицом вниз…';
      case 'transfer':
        return 'Передать…';
      case 'pushToStack':
        return 'На верх стека…';
      case 'popFromStack':
        return 'Снять верх в…';
      case 'stackToGraveyard':
        return 'В кладбище';
      case 'toGraveyard':
        return 'В кладбище';
      case 'toExile':
        return 'В изгнание';
      case 'toHand':
        return 'В руку';
      case 'counters':
        return 'Счётчики…';
      case 'overrides':
        return 'Оверрайды…';
      case 'links':
        return 'Связи…';
      case 'copyToken':
        return 'Создать копию (фишку)';
      case 'convertToken':
        return 'Превратить в карту';
      case 'deleteToken':
        return 'Удалить фишку';
      case 'arrow':
        return 'Стрелка';
      case 'other':
        return 'Другое';
    }
  }

  getZoneActionLabel(id: CardTableZoneActionId): string {
    switch (id) {
      case 'view':
        return 'Просмотреть зону';
      case 'draw':
        return 'Взять карту';
      case 'drawMany':
        return 'Взять несколько…';
      case 'shuffle':
        return 'Перемешать';
      case 'deal':
        return 'Раздать…';
      case 'counters':
        return 'Счётчики зоны…';
    }
  }

  getHandEmptyLabel(): string {
    return 'В руке нет карт — возьмите карту из колоды';
  }

  getStackEmptyLabel(): string {
    return 'Стек пуст';
  }

  getZoneEmptyLabel(zone: CardTableZone): string {
    return `${this.getZoneTitle(zone)}: пусто`;
  }

  getBattlefieldEmptyLabel(zone: CardTableZone): string {
    return `${this.getZoneTitle(zone)} пуста — перетащите сюда карту из руки или выберите «Переместить…»`;
  }

  getMoveDialogTitle(): string {
    return 'Переместить карту';
  }

  getStackPushDialogTitle(): string {
    return 'На верх стека';
  }

  getCardCountersTitle(): string {
    return 'Счётчики карты';
  }

  getZoneCountersTitle(): string {
    return 'Счётчики зоны';
  }

  getHelpTitle(): string {
    return 'Как играть за столом';
  }

  getDeckViewerNote(): string {
    return 'Порядок колоды не раскрывается: показаны рубашки и количество.';
  }

  getHelpNotes(): string[] {
    return [
      'Клик по видимой карте открывает просмотр. «⋯» — действия карты, перетаскивание или «Переместить…».',
      'Колода: основная кнопка берёт карту, меню — перемешать и раздать. Остальные стопки открывают просмотр зоны.',
      'Стек: верхняя карта крупнее, снятие верха и сброс в кладбище — в меню стека.',
      'Скрытые зоны и рубашки показывают только количество карт.',
      'Раунд, фаза, счётчики и инструменты — в поповерах панели действий над доской.',
    ];
  }

  getRulesHref(ruleset: string): string {
    return `/cards/rules?ruleset=${encodeURIComponent(ruleset)}`;
  }
}
