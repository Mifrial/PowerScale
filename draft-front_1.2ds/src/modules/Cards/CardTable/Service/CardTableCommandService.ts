import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { CardTableMoveCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableMoveCardRequest';
import type { CardTableDrawTopRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableDrawTopRequest';
import type { CardTableRotateCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableRotateCardRequest';
import type { CardTableFlipCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableFlipCardRequest';
import type { CardTableTransferCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTransferCardRequest';
import type { CardTableShuffleDeckRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableShuffleDeckRequest';
import type { CardTableDealSharedRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableDealSharedRequest';
import type { CardTableSetTurnRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetTurnRequest';
import type { CounterTargetType } from '@/modules/Cards/CardTable/Enum/CounterTargetType';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';
import type { OverrideValue } from '@/modules/Cards/CardSet/Dto/OverrideValue';
import type { CardTableOverrideInput } from '@/modules/Cards/CardTable/Dto/Request/CardTableOverrideInput';
import type { TableSetupZoneChoice } from '@/modules/Cards/CardTable/Dto/TableSetupZoneChoice';
import type { CardTableUpdateRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableUpdateRequest';
import type { CardTableAddSeatRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableAddSeatRequest';
import type { CardTableRemoveSeatRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableRemoveSeatRequest';
import type { CardTableSetTableSetupRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetTableSetupRequest';
import type { CardTableStartRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStartRequest';
import type { CardTableFinishRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableFinishRequest';
import type { CardTableSetSeatDeckRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetSeatDeckRequest';
import type { CardTableSetSeatSetupRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetSeatSetupRequest';
import type { CardTableCounterSetRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCounterSetRequest';
import type { CardTableCounterAdjustRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCounterAdjustRequest';
import type { CardTableCounterRemoveRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCounterRemoveRequest';
import type { CardTableOverrideSetRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableOverrideSetRequest';
import type { CardTableOverrideRemoveRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableOverrideRemoveRequest';
import type { CardTableLinkRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableLinkRequest';
import type { CardTableUnlinkRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableUnlinkRequest';
import type { CardTableTokenCreateRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTokenCreateRequest';
import type { CardTableTokenDeleteRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTokenDeleteRequest';
import type { CardTableTokenConvertRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTokenConvertRequest';
import type { CardTableStackPushRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStackPushRequest';
import type { CardTableStackPopRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStackPopRequest';
import type { CardTableStackToGraveyardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStackToGraveyardRequest';
import type { CardTableUntapMineRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableUntapMineRequest';
import type { CardTableResetHandRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableResetHandRequest';
import type { CardTableSetRoundRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetRoundRequest';
import type { CardTableSetPhaseRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetPhaseRequest';
import type { CardTableShowHandRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableShowHandRequest';
import type { CardTableClaimOfferRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableClaimOfferRequest';
import type { CardTableResolveOfferClaimRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableResolveOfferClaimRequest';
import type { CardTableCancelOfferRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCancelOfferRequest';
import type { CardTableCancelOffersRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCancelOffersRequest';
import type { CardTableOfferClaimKind } from '@/modules/Cards/CardTable/Dto/CardTableOffer';

interface CommandFailureDescription {
  message: string;
  field: string | null;
  conflictActualVersion: number | null;
  shouldReload: boolean;
}

/** Сборка запросов команд, drag-and-drop и разбор ошибок ActionFailure. */
export class CardTableCommandService {
  computeMovePosition(targetZone: CardTableZone, movingCardId: number, dropIndex: number, sameZone: boolean): number {
    const max = sameZone ? Math.max(0, targetZone.cards.length - 1) : targetZone.cards.length;
    let adjustedIndex = dropIndex;
    if (sameZone) {
      const sourceIndex = targetZone.cards.findIndex((card) => card.id === movingCardId);
      if (sourceIndex >= 0 && adjustedIndex > sourceIndex) adjustedIndex -= 1;
    }

    return Math.max(0, Math.min(adjustedIndex, max));
  }

  buildMoveRequest(
    detail: CardTableDetail,
    card: CardInstanceView,
    targetZone: CardTableZone,
    dropIndex: number,
  ): CardTableMoveCardRequest {
    const sourceZone = detail.zones.find((zone) => zone.id === card.zoneId);
    const sameZone = sourceZone?.id === targetZone.id;
    const targetPosition = this.computeMovePosition(targetZone, card.id, dropIndex, sameZone);

    return this.buildMoveRequestAt(detail, card, targetZone, targetPosition);
  }

  /**
   * Запрос перемещения с уже рассчитанной позицией.
   *
   * @param detail Стол.
   * @param card Карта.
   * @param targetZone Целевая зона.
   * @param targetPosition Готовая позиция вставки.
   */
  buildMoveRequestAt(
    detail: CardTableDetail,
    card: CardInstanceView,
    targetZone: CardTableZone,
    targetPosition: number,
    faceUp?: boolean,
  ): CardTableMoveCardRequest {
    return {
      id: detail.table.id,
      cardId: card.id,
      targetZoneId: targetZone.id,
      targetPosition: Math.max(
        0,
        Math.min(Math.trunc(targetPosition), Math.max(targetZone.cards.length, targetZone.count)),
      ),
      expectedVersion: detail.table.version,
      ...(faceUp === undefined ? {} : { faceUp }),
      ...this.seatScope(detail),
    };
  }

  buildShuffleRequest(detail: CardTableDetail, zoneId: number): CardTableShuffleDeckRequest {
    return { id: detail.table.id, zoneId, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildDrawRequest(detail: CardTableDetail, deckZoneId: number, handZoneId: number): CardTableDrawTopRequest {
    return {
      id: detail.table.id,
      deckZoneId,
      handZoneId,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildRotateRequest(detail: CardTableDetail, cardId: number, rotated: boolean): CardTableRotateCardRequest {
    return { id: detail.table.id, cardId, rotated, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildFlipRequest(detail: CardTableDetail, cardId: number, faceUp: boolean): CardTableFlipCardRequest {
    return { id: detail.table.id, cardId, faceUp, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildTransferRequest(detail: CardTableDetail, cardId: number, targetZoneId: number): CardTableTransferCardRequest {
    return {
      id: detail.table.id,
      cardId,
      targetZoneId,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildDealRequest(detail: CardTableDetail, deckZoneId: number, targetZoneId: number): CardTableDealSharedRequest {
    return {
      id: detail.table.id,
      deckZoneId,
      targetZoneId,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildTurnRequest(detail: CardTableDetail, targetSeatId: number): CardTableSetTurnRequest {
    return { id: detail.table.id, targetSeatId, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  /**
   * Передача хода следующему стулу по порядку.
   *
   * @param detail Стол.
   */
  buildPassTurnRequest(detail: CardTableDetail): CardTableSetTurnRequest {
    return { id: detail.table.id, advance: true, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildCounterSetRequest(
    detail: CardTableDetail,
    targetType: CounterTargetType,
    targetId: number | null,
    type: string,
    count: number,
  ): CardTableCounterSetRequest {
    return {
      id: detail.table.id,
      targetType,
      ...(targetId !== null ? { targetId } : {}),
      type,
      count,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildCounterAdjustRequest(
    detail: CardTableDetail,
    targetType: CounterTargetType,
    targetId: number | null,
    type: string,
    delta: number,
  ): CardTableCounterAdjustRequest {
    return {
      id: detail.table.id,
      targetType,
      ...(targetId !== null ? { targetId } : {}),
      type,
      delta,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildCounterRemoveRequest(
    detail: CardTableDetail,
    targetType: CounterTargetType,
    targetId: number | null,
    type: string,
  ): CardTableCounterRemoveRequest {
    return {
      id: detail.table.id,
      targetType,
      ...(targetId !== null ? { targetId } : {}),
      type,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildOverrideSetRequest(
    detail: CardTableDetail,
    cardId: number,
    field: string,
    value: OverrideValue,
    until: string,
  ): CardTableOverrideSetRequest {
    return {
      id: detail.table.id,
      cardId,
      field,
      value,
      until,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildOverrideRemoveRequest(detail: CardTableDetail, cardId: number, field: string): CardTableOverrideRemoveRequest {
    return { id: detail.table.id, cardId, field, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildLinkRequest(
    detail: CardTableDetail,
    parentInstanceId: number,
    childInstanceId: number,
    kind: CardLinkKind,
    position: number | null = null,
  ): CardTableLinkRequest {
    return {
      id: detail.table.id,
      parentInstanceId,
      childInstanceId,
      kind,
      ...(position !== null ? { position } : {}),
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildUnlinkRequest(detail: CardTableDetail, linkId: number): CardTableUnlinkRequest {
    return { id: detail.table.id, linkId, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildCreateTokenRequest(
    detail: CardTableDetail,
    definitionId: number | null,
    sourceInstanceId: number | null,
    targetZoneId: number,
    overrides: CardTableOverrideInput[] = [],
  ): CardTableTokenCreateRequest {
    return {
      id: detail.table.id,
      ...(definitionId !== null ? { definitionId } : {}),
      ...(sourceInstanceId !== null ? { sourceInstanceId } : {}),
      targetZoneId,
      ...(overrides.length > 0 ? { overrides } : {}),
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildDeleteTokenRequest(detail: CardTableDetail, cardId: number): CardTableTokenDeleteRequest {
    return { id: detail.table.id, cardId, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildConvertTokenRequest(detail: CardTableDetail, cardId: number): CardTableTokenConvertRequest {
    return { id: detail.table.id, cardId, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildPushToStackRequest(detail: CardTableDetail, cardId: number, stackZoneId: number): CardTableStackPushRequest {
    return {
      id: detail.table.id,
      cardId,
      stackZoneId,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildPopFromStackRequest(
    detail: CardTableDetail,
    stackZoneId: number,
    targetZoneId: number,
  ): CardTableStackPopRequest {
    return {
      id: detail.table.id,
      stackZoneId,
      targetZoneId,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildStackToGraveyardRequest(
    detail: CardTableDetail,
    stackZoneId: number,
    graveyardZoneId: number,
  ): CardTableStackToGraveyardRequest {
    return {
      id: detail.table.id,
      stackZoneId,
      graveyardZoneId,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildUntapMineRequest(detail: CardTableDetail): CardTableUntapMineRequest {
    return { id: detail.table.id, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildResetHandRequest(
    detail: CardTableDetail,
    handZoneId: number,
    graveyardZoneId: number,
  ): CardTableResetHandRequest {
    return {
      id: detail.table.id,
      handZoneId,
      graveyardZoneId,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildSetRoundRequest(detail: CardTableDetail, round: number): CardTableSetRoundRequest {
    return { id: detail.table.id, round, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildSetPhaseRequest(detail: CardTableDetail, phase: string): CardTableSetPhaseRequest {
    return { id: detail.table.id, phase, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildUpdateRequest(detail: CardTableDetail, name: string): CardTableUpdateRequest {
    return { id: detail.table.id, name, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildAddSeatRequest(
    detail: CardTableDetail,
    position: number,
    reservedUserId: number | null,
  ): CardTableAddSeatRequest {
    return {
      id: detail.table.id,
      position,
      reservedUserId,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildRemoveSeatRequest(detail: CardTableDetail, seatId: number): CardTableRemoveSeatRequest {
    return {
      id: detail.table.id,
      seatId,
      expectedVersion: detail.table.version,
      ...(detail.table.hotSeat && detail.mySeatId !== null ? { activeSeatId: detail.mySeatId } : {}),
    };
  }

  buildSetTableSetupRequest(detail: CardTableDetail, zones: TableSetupZoneChoice[]): CardTableSetTableSetupRequest {
    return {
      id: detail.table.id,
      zones,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildSetSeatDeckRequest(detail: CardTableDetail, seatId: number, deckId: number | null): CardTableSetSeatDeckRequest {
    return { id: detail.table.id, seatId, deckId, expectedVersion: detail.table.version };
  }

  buildSetSeatSetupRequest(
    detail: CardTableDetail,
    seatId: number,
    zones: TableSetupZoneChoice[],
  ): CardTableSetSeatSetupRequest {
    return { id: detail.table.id, seatId, zones, expectedVersion: detail.table.version };
  }

  buildStartRequest(detail: CardTableDetail): CardTableStartRequest {
    return {
      id: detail.table.id,
      expectedVersion: detail.table.version,
      randomTurnOrder: true,
      ...this.seatScope(detail),
    };
  }

  buildFinishRequest(detail: CardTableDetail): CardTableFinishRequest {
    return { id: detail.table.id, expectedVersion: detail.table.version, ...this.seatScope(detail) };
  }

  buildShowHandRequest(
    detail: CardTableDetail,
    cardIds: number[],
    targetSeatId: number | null,
    faceUp: boolean,
  ): CardTableShowHandRequest {
    return {
      id: detail.table.id,
      cardIds,
      targetSeatId,
      faceUp,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildClaimOfferRequest(
    detail: CardTableDetail,
    offerId: number,
    kind: CardTableOfferClaimKind,
  ): CardTableClaimOfferRequest {
    return {
      id: detail.table.id,
      offerId,
      kind,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildResolveOfferClaimRequest(
    detail: CardTableDetail,
    offerId: number,
    accept: boolean,
  ): CardTableResolveOfferClaimRequest {
    return {
      id: detail.table.id,
      offerId,
      accept,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildCancelOfferRequest(detail: CardTableDetail, offerId: number): CardTableCancelOfferRequest {
    return {
      id: detail.table.id,
      offerId,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  buildCancelOffersRequest(detail: CardTableDetail): CardTableCancelOffersRequest {
    return {
      id: detail.table.id,
      expectedVersion: detail.table.version,
      ...this.seatScope(detail),
    };
  }

  private seatScope(detail: CardTableDetail): { seatId?: number } {
    if (detail.table.hotSeat && detail.mySeatId !== null) return { seatId: detail.mySeatId };

    return {};
  }

  getTransferTargets(detail: CardTableDetail, mySeatId: number | null): CardTableZone[] {
    return detail.zones.filter((zone) => zone.seatId !== null && zone.seatId !== mySeatId && zone.kind === 'hand');
  }

  getSharedDeckZones(detail: CardTableDetail): CardTableZone[] {
    return detail.zones.filter((zone) => zone.seatId === null && zone.kind === 'deck');
  }

  getOwnHandZone(detail: CardTableDetail, mySeatId: number | null): CardTableZone | null {
    return detail.zones.find((zone) => zone.seatId === mySeatId && zone.kind === 'hand') ?? null;
  }

  getOwnDeckZone(detail: CardTableDetail, mySeatId: number | null): CardTableZone | null {
    return detail.zones.find((zone) => zone.seatId === mySeatId && zone.kind === 'deck') ?? null;
  }

  getTargetHands(detail: CardTableDetail, mySeatId: number | null): { seat: CardTableSeat; zone: CardTableZone }[] {
    const targets: { seat: CardTableSeat; zone: CardTableZone }[] = [];
    detail.seats.forEach((seat) => {
      if (seat.userId === null || seat.id === mySeatId) return;
      const zone = detail.zones.find((entry) => entry.seatId === seat.id && entry.kind === 'hand');
      if (zone) targets.push({ seat, zone });
    });

    return targets;
  }

  describeFailure(caught: unknown): CommandFailureDescription {
    if (!(caught instanceof ActionFailure)) {
      return {
        message: 'Не удалось выполнить команду',
        field: null,
        conflictActualVersion: null,
        shouldReload: false,
      };
    }

    const details = (caught.details ?? {}) as { field?: unknown; actualVersion?: unknown };
    const field = typeof details.field === 'string' ? details.field : null;
    const conflictActualVersion =
      caught.code === 'CARD_CONFLICT' && typeof details.actualVersion === 'number' ? details.actualVersion : null;

    return {
      message: caught.message,
      field,
      conflictActualVersion,
      shouldReload: conflictActualVersion !== null,
    };
  }

  async runWithRefresh<T>(action: () => Promise<T>, refresh: () => Promise<void>): Promise<T | null> {
    try {
      return await action();
    } catch (caught) {
      const failure = this.describeFailure(caught);
      if (failure.shouldReload) await refresh();

      throw caught;
    }
  }
}
