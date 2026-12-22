import type { ZoneKind } from '@/modules/Cards/Card/Enum/ZoneKind';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { TokenSpec } from '@/modules/Cards/Card/Dto/TokenSpec';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableBoardLayout } from '@/modules/Cards/CardTable/Dto/Board/CardTableBoardLayout';
import type { CardTableSeatLayout } from '@/modules/Cards/CardTable/Dto/Board/CardTableSeatLayout';
import type { CardTableTableLayout } from '@/modules/Cards/CardTable/Dto/Board/CardTableTableLayout';
import type { CardTableZoneGroup } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneGroup';
import type { CardTableMoveTarget } from '@/modules/Cards/CardTable/Dto/Board/CardTableMoveTarget';
import type { CardTableCardAction } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardAction';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import { isSpecTokenActionId, isUnlinkActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import type { CardTableZoneAction } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneAction';
import type { CardTableZoneActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneActionId';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { cardTableLinkService } from '@/modules/Cards/CardTable/Service/Instance/cardTableLinkService';
import { getTypeSchemaService } from '@/modules/Cards/Card/init';

/**
 * Раскладка игровой доски по данным detail: активный стул, оппоненты, центр,
 * руки, стопки, стек, допустимые перемещения и действия. Без мутаций detail.
 */
export class CardTableBoardService {
  /**
   * Полная модель доски для текущего зрителя.
   *
   * @param detail Состояние стола.
   * @param userId Текущий пользователь.
   */
  getLayout(detail: CardTableDetail, userId: number | null | undefined): CardTableBoardLayout {
    const activeSeatId = cardTableViewService.getMySeatId(detail, userId);
    const activeSeatRecord =
      activeSeatId === null ? null : (detail.seats.find((seat) => seat.id === activeSeatId) ?? null);
    const activeSeat =
      activeSeatRecord === null ? null : this.getSeatLayout(detail, activeSeatRecord, userId, 'active');
    const opponents = [...detail.seats]
      .filter((seat) => seat.id !== activeSeatRecord?.id)
      .filter((seat) => detail.table.hotSeat || seat.userId !== null || this.getSeatZones(detail, seat.id).length > 0)
      .sort((left, right) => left.position - right.position)
      .map((seat) => this.getSeatLayout(detail, seat, userId, 'opponent'));

    return {
      activeSeat,
      opponents,
      table: this.getTableLayout(detail),
      hasActiveSeat: activeSeat !== null,
      isReadOnly: detail.table.status !== 'running',
      isHotSeat: detail.table.hotSeat,
      isCurrentTurn: cardTableViewService.isCurrentTurn(detail, userId),
      turnSeatId: detail.table.turnSeatId,
      turnLabel: cardTablePresentationService.getTurnBoardLabel(detail),
      activeSeatLabel: cardTablePresentationService.getActiveSeatLabel(activeSeatRecord, detail.table.hotSeat),
      canPassTurn:
        detail.table.status === 'running' &&
        cardTableViewService.canSetTurn(detail, userId) &&
        cardTableViewService.getTurnTargets(detail, userId).length > 0,
    };
  }

  /**
   * Раскладка одного стула.
   *
   * @param detail Состояние стола.
   * @param seat Стул.
   * @param userId Зритель.
   * @param variant Активный стул или компактная панель оппонента.
   */
  getSeatLayout(
    detail: CardTableDetail,
    seat: CardTableSeat,
    userId: number | null | undefined,
    variant: 'active' | 'opponent',
  ): CardTableSeatLayout {
    const zones = this.getSeatZones(detail, seat.id);
    const handZones = zones.filter((zone) => zone.kind === 'hand');
    const battlefieldZones = zones.filter((zone) => zone.kind === 'battlefield');
    const stackZones = zones.filter((zone) => zone.kind === 'stack');
    const pileZones = zones.filter(
      (zone) => zone.kind !== 'hand' && zone.kind !== 'battlefield' && zone.kind !== 'stack',
    );
    const handCount = this.getSeatHandCount(detail, seat);

    return {
      seat,
      label:
        variant === 'active'
          ? cardTablePresentationService.getActiveSeatLabel(seat, detail.table.hotSeat)
          : cardTablePresentationService.getSeatUserLabel(seat, detail.table.hotSeat),
      isActive: variant === 'active',
      isTurn: detail.table.turnSeatId === seat.id,
      isHotSeat: detail.table.hotSeat,
      handZones,
      handCount,
      battlefieldZones,
      pileZones,
      stackZones,
      groups: this.groupZones(zones),
    };
  }

  /**
   * Раскладка общих зон стола.
   *
   * @param detail Состояние стола.
   */
  getTableLayout(detail: CardTableDetail): CardTableTableLayout {
    const zones = this.sortZones(detail.zones.filter((zone) => zone.seatId === null));

    return {
      stackZones: zones.filter((zone) => zone.kind === 'stack'),
      battlefieldZones: zones.filter((zone) => zone.kind === 'battlefield'),
      pileZones: zones.filter(
        (zone) => zone.kind === 'deck' || zone.kind === 'graveyard' || zone.kind === 'exile' || zone.kind === 'storage',
      ),
      otherZones: zones.filter(
        (zone) =>
          zone.kind !== 'stack' &&
          zone.kind !== 'battlefield' &&
          zone.kind !== 'deck' &&
          zone.kind !== 'graveyard' &&
          zone.kind !== 'exile' &&
          zone.kind !== 'storage',
      ),
      groups: this.groupZones(zones),
    };
  }

  /**
   * Единое правило лица карты для всех поверхностей доски.
   *
   * Приватность закрытой руки уже выражена флагом зоны, поэтому карты своей руки
   * показываются владельцу и при `faceUp=false`. Зона с `publicFace` раскрывает
   * карты всем участникам стола.
   *
   * @param zone Зона карты.
   * @param card Экземпляр.
   */
  isCardFaceVisible(zone: CardTableZone, card: CardInstanceView): boolean {
    if (zone.hidden || card.hidden || card.definition === null) return false;

    return card.faceUp || zone.kind === 'hand' || zone.publicFace;
  }

  /**
   * Верхняя карта стопки без мутаций: колода — первая, стек и остальные — последняя.
   *
   * @param zone Зона.
   */
  getPileTopCard(zone: CardTableZone): CardInstanceView | null {
    const cards = this.getZoneCards(zone);
    if (cards.length === 0) return null;
    if (zone.kind === 'deck') return cards[0] ?? null;

    return cards[cards.length - 1] ?? null;
  }

  /**
   * Присланные карты зоны по позиции; недостающие не достраиваются.
   *
   * @param zone Зона.
   */
  getZoneCards(zone: CardTableZone): CardInstanceView[] {
    return [...zone.cards].sort((left, right) => left.position - right.position || left.id - right.id);
  }

  /**
   * Авторитетное количество карт в зоне.
   *
   * @param zone Зона.
   */
  getZoneDisplayCount(zone: CardTableZone): number {
    return Math.max(0, zone.count);
  }

  /**
   * Количество карт в руке стула: seat.handCount приоритетом, иначе сумма зон руки.
   *
   * @param detail Состояние стола.
   * @param seat Стул.
   */
  getSeatHandCount(detail: CardTableDetail, seat: CardTableSeat): number {
    if (typeof seat.handCount === 'number' && Number.isFinite(seat.handCount)) {
      return Math.max(0, seat.handCount);
    }

    return detail.zones
      .filter((zone) => zone.seatId === seat.id && zone.kind === 'hand')
      .reduce((sum, zone) => sum + zone.count, 0);
  }

  /**
   * Можно ли перетаскивать карту.
   *
   * @param detail Состояние стола.
   * @param card Карта.
   * @param zone Зона карты.
   * @param userId Актор.
   */
  canDragCard(
    detail: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): boolean {
    if (zone.kind === 'stack') return false;

    return detail.table.status === 'running' && cardTableViewService.canMove(detail, card, zone, userId);
  }

  /**
   * Принимает ли зона сброс карты по общим правам (без проверки конкретной карты).
   *
   * @param detail Состояние стола.
   * @param zone Целевая зона.
   * @param userId Актор.
   */
  canDropOnZone(detail: CardTableDetail, zone: CardTableZone, userId: number | null | undefined): boolean {
    if (detail.table.status !== 'running') return false;
    if (zone.hidden) return false;
    const mySeatId = cardTableViewService.getMySeatId(detail, userId);
    if (zone.kind === 'hand' && zone.seatId !== mySeatId) return false;

    return cardTableViewService.canUseZone(detail, zone, userId);
  }

  /**
   * Допустимые цели переноса карты по правам.
   *
   * @param detail Состояние стола.
   * @param card Карта.
   * @param sourceZone Исходная зона.
   * @param userId Актор.
   */
  getValidMoveTargets(
    detail: CardTableDetail,
    card: CardInstanceView,
    sourceZone: CardTableZone,
    userId: number | null | undefined,
  ): CardTableMoveTarget[] {
    if (detail.table.status !== 'running') return [];
    if (sourceZone.kind === 'stack') return [];
    if (!cardTableViewService.canActOnCard(detail, card, sourceZone, userId)) return [];
    const mySeatId = cardTableViewService.getMySeatId(detail, userId);
    const targets: CardTableMoveTarget[] = [];
    this.sortZones(detail.zones).forEach((zone) => {
      if (zone.id === sourceZone.id || zone.hidden) return;
      if (zone.kind === 'hand' && zone.seatId !== mySeatId) return;
      const seat = zone.seatId === null ? null : (detail.seats.find((entry) => entry.id === zone.seatId) ?? null);
      if (zone.kind === 'stack') {
        if (!cardTableViewService.canPushToStack(detail, card, sourceZone, zone, userId)) return;
        targets.push({
          zone,
          seat,
          label: this.getTargetLabel(detail, zone),
          position: 0,
          useStackPush: true,
        });

        return;
      }
      if (!cardTableViewService.canUseZone(detail, zone, userId)) return;
      targets.push({
        zone,
        seat,
        label: this.getTargetLabel(detail, zone),
        position: zone.kind === 'deck' ? 0 : Math.max(zone.cards.length, zone.count),
        useStackPush: false,
      });
    });

    return targets;
  }

  /**
   * Позиция вставки для drag-and-drop и диалога перемещения.
   *
   * @param zone Целевая зона.
   * @param orderedCardIds Текущий порядок карт зоны.
   * @param dropIndex Индекс из DOM или -1, если он не определён.
   * @param movingCardId Перемещаемая карта.
   * @param sameZone Перемещение внутри той же зоны.
   */
  resolveDropIndex(
    zone: CardTableZone,
    orderedCardIds: number[],
    dropIndex: number,
    movingCardId: number,
    sameZone: boolean,
  ): number {
    const length = Math.max(orderedCardIds.length, zone.count);
    const max = sameZone ? Math.max(0, length - 1) : length;
    const isReversed = zone.kind === 'deck' || zone.kind === 'stack';
    const hasIndex = Number.isFinite(dropIndex);
    let index = hasIndex ? Math.trunc(dropIndex) : isReversed ? 0 : length;
    if (!hasIndex || index < 0) index = isReversed ? 0 : length;
    if (sameZone) {
      const sourceIndex = orderedCardIds.indexOf(movingCardId);
      if (sourceIndex >= 0 && index > sourceIndex) index -= 1;
    }

    return Math.max(0, Math.min(index, max));
  }

  /**
   * Действия меню карты, построенные только на правах CardTableViewService.
   *
   * @param detail Состояние стола.
   * @param card Карта.
   * @param zone Зона карты.
   * @param userId Актор.
   */
  getCardActions(
    detail: CardTableDetail,
    card: CardInstanceView,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): CardTableCardAction[] {
    const available = new Map<CardTableCardActionId, CardTableCardAction>();
    const add = (id: CardTableCardActionId): void => {
      if (available.has(id)) return;
      available.set(id, { id, label: cardTablePresentationService.getCardActionLabel(id, card) });
    };
    if (this.isCardFaceVisible(zone, card)) add('preview');
    if (detail.table.status !== 'running') return this.orderCardActions(available);

    const canAct = cardTableViewService.canActOnCard(detail, card, zone, userId);
    let moveTargets: CardTableMoveTarget[] = [];
    if (canAct) {
      moveTargets = this.getValidMoveTargets(detail, card, zone, userId);
      if (moveTargets.some((target) => !target.useStackPush)) add('move');
      if (moveTargets.some((target) => target.useStackPush)) add('pushToStack');
      add('rotate');
    }
    if (this.getCardDestination(detail, card, zone, userId, 'graveyard') !== null) add('toGraveyard');
    if (this.getCardDestination(detail, card, zone, userId, 'exile') !== null) add('toExile');
    if (this.getCardDestination(detail, card, zone, userId, 'hand') !== null) add('toHand');
    if (cardTableViewService.canFlip(detail, card, zone, userId)) add('flip');
    if (
      zone.kind === 'hand' &&
      moveTargets.some((target) => !target.useStackPush && target.zone.kind === 'battlefield')
    ) {
      add('playFaceDown');
    }
    if (cardTableViewService.canTransfer(detail, card, zone, userId)) add('transfer');
    if (zone.kind === 'stack' && cardTableViewService.getStackTop(zone)?.id === card.id) {
      if (this.getValidPopTargets(detail, zone, userId).length > 0) add('popFromStack');
      if (this.getValidStackGraveyardTargets(detail, zone, userId).length > 0) add('stackToGraveyard');
    }
    if (card.counters.length > 0 || cardTableViewService.canEditCounter(detail, 'card', card.id, userId)) {
      add('counters');
    }
    if (card.overrides.length > 0 || cardTableViewService.canSetOverride(detail, card, zone, userId)) {
      add('overrides');
    }
    const links = cardTableViewService.getVisibleLinksForCard(detail, card.id);
    const canLink =
      canAct &&
      (cardTableViewService.getLinkTargets(detail, card.id, 'attach', userId).length > 0 ||
        cardTableViewService.getLinkTargets(detail, card.id, 'embed', userId).length > 0);
    if (links.length > 0 || canLink) add('links');
    for (const link of links) {
      if (!cardTableLinkService.canUnlink(detail, link, userId)) continue;
      const id: CardTableCardActionId = `unlink:${link.id}`;
      if (available.has(id)) continue;
      available.set(id, { id, label: cardTableLinkService.getUnlinkActionLabel(detail, link, card.id) });
    }
    if (canAct && card.definitionId !== null && this.getTokenTargetZones(detail, userId).length > 0) {
      add('copyToken');
      this.getSpecTokens(detail, card).forEach((token) => {
        const id: CardTableCardActionId = `token:${token.definitionId}`;
        if (available.has(id)) return;
        available.set(id, { id, label: `Создать фишку «${token.name}» ×${token.count}` });
      });
    }
    if (cardTableViewService.canConvertToken(detail, card, zone, userId)) add('convertToken');
    if (cardTableViewService.canDeleteToken(detail, card, zone, userId)) add('deleteToken');
    if (!card.hidden || zone.kind !== 'hand') add('arrow');

    return this.orderCardActions(available);
  }

  /**
   * Зона-цель прямого действия «В кладбище»/«В изгнание»/«В руку»: своя
   * доступная зона нужного вида, отличная от текущей.
   *
   * @param detail Состояние стола.
   * @param card Карта.
   * @param source Текущая зона карты.
   * @param userId Актор.
   * @param kind Вид целевой зоны.
   */
  getCardDestination(
    detail: CardTableDetail,
    card: CardInstanceView,
    source: CardTableZone,
    userId: number | null | undefined,
    kind: 'graveyard' | 'exile' | 'hand',
  ): CardTableZone | null {
    if (!cardTableViewService.canMove(detail, card, source, userId)) return null;

    return (
      this.sortZones(detail.zones).find(
        (zone) =>
          zone.id !== source.id &&
          zone.kind === kind &&
          !zone.hidden &&
          cardTableViewService.canUseZone(detail, zone, userId),
      ) ?? null
    );
  }

  /**
   * Группа связей карты развёрнута по умолчанию, если хотя бы один её тип
   * просит это в манифесте.
   *
   * @param detail Состояние стола.
   * @param card Карта-якорь группы.
   */
  isGroupExpandedByDefault(detail: CardTableDetail, card: CardInstanceView): boolean {
    const definition = card.definition;
    if (definition === null || definition.form !== 'typed') return false;

    return detail.manifest.types.some(
      (type) => type.active !== false && type.groupExpanded === true && definition.types.includes(type.code),
    );
  }

  /**
   * Порядок меню карты: частые действия сверху, остальное — в подменю «Другое».
   *
   * @param available Собранные действия по id.
   */
  private orderCardActions(available: Map<CardTableCardActionId, CardTableCardAction>): CardTableCardAction[] {
    const specTokenIds = [...available.keys()].filter(isSpecTokenActionId);
    const unlinkIds = [...available.keys()].filter(isUnlinkActionId);
    const primary: CardTableCardActionId[] = [
      'preview',
      'toGraveyard',
      'toExile',
      'toHand',
      ...unlinkIds,
      'pushToStack',
      'rotate',
      'flip',
      'playFaceDown',
      'counters',
      'copyToken',
      ...specTokenIds,
      'arrow',
      'deleteToken',
    ];
    const secondary: CardTableCardActionId[] = [
      'move',
      'transfer',
      'popFromStack',
      'stackToGraveyard',
      'overrides',
      'links',
      'convertToken',
    ];
    const actions = primary.filter((id) => available.has(id)).map((id) => available.get(id) as CardTableCardAction);
    const children = secondary.filter((id) => available.has(id)).map((id) => available.get(id) as CardTableCardAction);
    if (children.length > 0) {
      actions.push({
        id: 'other',
        label: cardTablePresentationService.getCardActionLabel('other'),
        children,
      });
    }

    return actions;
  }

  /**
   * Фишки из полей определения карты, объявленных в схеме типов как tokens.
   *
   * @param detail Состояние стола.
   * @param card Карта.
   */
  private getSpecTokens(detail: CardTableDetail, card: CardInstanceView): TokenSpec[] {
    const definition = card.definition;
    if (definition === null || definition.form !== 'typed') return [];

    let fields: ManifestField[];
    try {
      fields = getTypeSchemaService().resolve(detail.manifest, definition.types, definition.types).fields;
    } catch {
      return [];
    }

    const found = new Map<number, TokenSpec>();
    for (const field of fields) {
      if (field.type !== 'tokens') continue;
      const value = definition.fields[field.code];
      if (!Array.isArray(value)) continue;
      for (const item of value) {
        if (item === null || typeof item !== 'object' || Array.isArray(item)) continue;
        const definitionId = item.definitionId;
        const count = item.count;
        const name = item.name;
        if (
          typeof definitionId !== 'number' ||
          !Number.isInteger(definitionId) ||
          definitionId < 1 ||
          typeof count !== 'number' ||
          !Number.isInteger(count) ||
          count < 1 ||
          typeof name !== 'string' ||
          name.trim() === '' ||
          found.has(definitionId)
        ) {
          continue;
        }
        found.set(definitionId, { definitionId, count, name: name.trim() });
      }
    }

    return [...found.values()];
  }

  /**
   * Действия меню зоны.
   *
   * @param detail Состояние стола.
   * @param zone Зона.
   * @param userId Актор.
   */
  getZoneActions(
    detail: CardTableDetail,
    zone: CardTableZone,
    userId: number | null | undefined,
  ): CardTableZoneAction[] {
    const actions: CardTableZoneAction[] = [
      { id: 'view', label: cardTablePresentationService.getZoneActionLabel('view') },
    ];
    const add = (id: CardTableZoneActionId): void => {
      actions.push({ id, label: cardTablePresentationService.getZoneActionLabel(id) });
    };
    if (detail.table.status !== 'running') {
      if (zone.counters.length > 0) add('counters');

      return actions;
    }
    const hand = cardTableViewService.getOwnZonesByKind(detail, userId, 'hand')[0] ?? null;
    if (hand !== null && cardTableViewService.canDraw(detail, zone, hand, userId)) {
      add('draw');
      add('drawMany');
    }
    if (cardTableViewService.canShuffle(detail, zone, userId)) add('shuffle');
    if (this.canDealFromZone(detail, zone, userId)) add('deal');
    if (zone.counters.length > 0 || cardTableViewService.canEditCounter(detail, 'zone', zone.id, userId)) {
      add('counters');
    }

    return actions;
  }

  /**
   * Зоны-цели для создания фишки.
   *
   * @param detail Состояние стола.
   * @param userId Актор.
   */
  getTokenTargetZones(detail: CardTableDetail, userId: number | null | undefined): CardTableZone[] {
    if (detail.table.status !== 'running') return [];

    return this.sortZones(detail.zones).filter(
      (zone) => zone.kind === 'battlefield' && !zone.hidden && cardTableViewService.canUseZone(detail, zone, userId),
    );
  }

  /**
   * Куда можно снять верх стека.
   *
   * @param detail Состояние стола.
   * @param stackZone Стек.
   * @param userId Актор.
   */
  getValidPopTargets(
    detail: CardTableDetail,
    stackZone: CardTableZone,
    userId: number | null | undefined,
  ): CardTableZone[] {
    return this.sortZones(detail.zones).filter(
      (zone) => zone.id !== stackZone.id && cardTableViewService.canPopFromStack(detail, stackZone, zone, userId),
    );
  }

  /**
   * Куда из стека можно сбросить карты в кладбище.
   *
   * @param detail Состояние стола.
   * @param stackZone Стек.
   * @param userId Актор.
   */
  getValidStackGraveyardTargets(
    detail: CardTableDetail,
    stackZone: CardTableZone,
    userId: number | null | undefined,
  ): CardTableZone[] {
    return this.sortZones(detail.zones).filter((zone) =>
      cardTableViewService.canStackToGraveyard(detail, stackZone, zone, userId),
    );
  }

  /**
   * Подпись хода для шапки.
   *
   * @param detail Состояние стола.
   */
  getTurnLabel(detail: CardTableDetail): string {
    return cardTablePresentationService.getTurnBoardLabel(detail);
  }

  /**
   * Подпись стула для панели.
   *
   * @param seat Стул.
   * @param hotSeat Хот-сит.
   */
  getSeatBoardLabel(seat: CardTableSeat, hotSeat: boolean): string {
    return cardTablePresentationService.getSeatUserLabel(seat, hotSeat);
  }

  private canDealFromZone(detail: CardTableDetail, zone: CardTableZone, userId: number | null | undefined): boolean {
    if (zone.seatId !== null || zone.kind !== 'deck') return false;

    return detail.zones.some(
      (target) =>
        target.kind === 'hand' &&
        target.seatId !== null &&
        cardTableViewService.canDealShared(detail, zone, target, userId),
    );
  }

  private getTargetLabel(detail: CardTableDetail, zone: CardTableZone): string {
    const zoneTitle = cardTablePresentationService.getZoneTitle(zone);
    if (zone.seatId === null) return `${zoneTitle} · общая зона`;
    const seat = detail.seats.find((entry) => entry.id === zone.seatId);

    return seat ? `Стул ${seat.position}: ${zoneTitle}` : zoneTitle;
  }

  private getSeatZones(detail: CardTableDetail, seatId: number): CardTableZone[] {
    return this.sortZones(detail.zones.filter((zone) => zone.seatId === seatId));
  }

  private sortZones(zones: CardTableZone[]): CardTableZone[] {
    return [...zones].sort((left, right) => left.position - right.position || left.id - right.id);
  }

  private groupZones(zones: CardTableZone[]): CardTableZoneGroup[] {
    const groups: CardTableZoneGroup[] = [];
    const byKind = new Map<ZoneKind, CardTableZoneGroup>();
    zones.forEach((zone) => {
      let group = byKind.get(zone.kind);
      if (!group) {
        group = { kind: zone.kind, zones: [] };
        byKind.set(zone.kind, group);
        groups.push(group);
      }
      group.zones.push(zone);
    });

    return groups;
  }
}
