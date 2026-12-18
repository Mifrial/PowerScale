import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableInfo } from '@/modules/Cards/CardTable/Dto/CardTableInfo';
import type { CardInstance } from '@/modules/Cards/CardTable/Dto/CardInstance';
import type { ManifestZone } from '@/modules/Cards/Card/Dto/ManifestZone';
import type { CardTableZoneRecord } from '@/modules/Cards/CardTable/Dto/CardTableZoneRecord';
import type { CardTableStackPopRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStackPopRequest';
import type { CardTableStackPushRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStackPushRequest';
import type { CardTableStackToGraveyardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStackToGraveyardRequest';
import type { CardTableUntapMineRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableUntapMineRequest';
import type { CardTableResetHandRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableResetHandRequest';
import type { CardTableSetRoundRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetRoundRequest';
import type { CardTableSetPhaseRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetPhaseRequest';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import { mockCardTableBase } from '@/modules/Cards/CardTable/Mock/mockCardTableBase';
import { mockCardTableValidation } from '@/modules/Cards/CardTable/Mock/mockCardTableValidation';

const {
  MOCK_USER_ID,
  invalid,
  denied,
  requireCommandContext,
  instanceOfId,
  zoneOfId,
  zonesOf,
  requireCardZoneContext,
  canUseZone,
  canActOnCard,
  bump,
  buildDetail,
  instancesOfZone,
  sortedInstances,
  applyPositions,
  applyCardStateToZone,
} = mockCardTableBase;

function stackTop(cards: CardInstance[]): CardInstance | null {
  let top: CardInstance | null = null;
  cards.forEach((card) => {
    if (top === null || card.position > top.position || (card.position === top.position && card.id > top.id)) {
      top = card;
    }
  });

  return top;
}

function requireStackZone(
  table: CardTableInfo,
  zoneId: number,
): { zone: CardTableZoneRecord; manifestZone: ManifestZone } {
  const context = requireCardZoneContext(table, zoneId);
  if (context.manifestZone.kind !== 'stack') throw invalid('stackZoneId', 'Зона не является стеком');

  return context;
}

function maxPosition(cards: CardInstance[]): number {
  return cards.reduce((max, card) => Math.max(max, card.position), -1);
}

export const mockCardTableFlow = {
  async pushToStack(request: CardTableStackPushRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const stack = requireStackZone(context.table, request.stackZoneId);
    if (!canUseZone(stack.manifestZone, stack.zone, context.seat)) throw denied('stackZoneId');
    const card = instanceOfId(context.table.id, request.cardId);
    const source = zoneOfId(context.table.id, card.zoneId);
    const sourceContext = requireCardZoneContext(context.table, card.zoneId);
    if (!canActOnCard(card, sourceContext.manifestZone, source, context.seat)) throw denied('cardId');
    if (source.id === stack.zone.id) throw invalid('stackZoneId', 'Карта уже в этом стеке');
    const sourceCards = sortedInstances(instancesOfZone(source.id));
    if (sourceContext.manifestZone.kind === 'stack') {
      const top = stackTop(sourceCards);
      if (!top || top.id !== card.id) throw invalid('cardId', 'Можно перенести только верхнюю карту стека');
    }

    const stackCards = sortedInstances(instancesOfZone(stack.zone.id));
    const position = maxPosition(stackCards) + 1;
    if (position > CARD_TABLE_LIMITS.maxCounterCount) throw invalid('stackZoneId', 'Переполнение позиции стека');
    const remaining = sourceCards.filter((entry) => entry.id !== card.id);
    applyPositions(remaining);
    applyPositions(stackCards);
    card.zoneId = stack.zone.id;
    card.position = stackCards.length;
    applyCardStateToZone(card, stack.zone, stack.manifestZone);
    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },

  async popFromStack(request: CardTableStackPopRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const stack = requireStackZone(context.table, request.stackZoneId);
    if (!canUseZone(stack.manifestZone, stack.zone, context.seat)) throw denied('stackZoneId');
    const target = requireCardZoneContext(context.table, request.targetZoneId);
    if (target.zone.id === stack.zone.id) throw invalid('targetZoneId', 'Целевая зона совпадает со стеком');
    if (target.zone.seatId !== null && target.zone.seatId !== context.seat.id) throw denied('targetZoneId');
    if (!canUseZone(target.manifestZone, target.zone, context.seat)) throw denied('targetZoneId');
    const stackCards = sortedInstances(instancesOfZone(stack.zone.id));
    const top = stackTop(stackCards);
    if (!top) throw invalid('stackZoneId', 'Стек пуст');
    if (!canActOnCard(top, stack.manifestZone, stack.zone, context.seat)) throw denied('stackZoneId');
    const targetCards = sortedInstances(instancesOfZone(target.zone.id));
    const position = maxPosition(targetCards) + 1;
    if (position > CARD_TABLE_LIMITS.maxCounterCount) throw invalid('targetZoneId', 'Переполнение позиции зоны');
    const remaining = stackCards.filter((entry) => entry.id !== top.id);
    applyPositions(remaining);
    applyPositions(targetCards);
    top.zoneId = target.zone.id;
    top.position = targetCards.length;
    applyCardStateToZone(top, target.zone, target.manifestZone);
    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },

  async stackToGraveyard(request: CardTableStackToGraveyardRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    if (context.table.hostId !== MOCK_USER_ID && context.table.turnSeatId !== context.seat.id) {
      throw denied();
    }

    const stack = requireStackZone(context.table, request.stackZoneId);
    if (!canUseZone(stack.manifestZone, stack.zone, context.seat)) throw denied('stackZoneId');
    const graveyard = requireCardZoneContext(context.table, request.graveyardZoneId);
    if (graveyard.manifestZone.kind !== 'graveyard') throw invalid('graveyardZoneId', 'Зона не является кладбищем');
    if (!canUseZone(graveyard.manifestZone, graveyard.zone, context.seat)) throw denied('graveyardZoneId');
    const stackCards = sortedInstances(instancesOfZone(stack.zone.id));
    if (stackCards.some((card) => !canActOnCard(card, stack.manifestZone, stack.zone, context.seat))) {
      throw denied('stackZoneId');
    }

    if (stackCards.length > 0) {
      const graveyardCards = sortedInstances(instancesOfZone(graveyard.zone.id));
      const last = maxPosition(graveyardCards) + stackCards.length;
      if (last > CARD_TABLE_LIMITS.maxCounterCount) throw invalid('graveyardZoneId', 'Переполнение позиции кладбища');
      const base = graveyardCards.length;
      applyPositions(graveyardCards);
      stackCards.forEach((card, index) => {
        card.zoneId = graveyard.zone.id;
        card.position = base + index;
        if (graveyard.zone.seatId !== null) card.controllerSeatId = graveyard.zone.seatId;
      });
    }

    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },

  async untapMine(request: CardTableUntapMineRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const zoneIds = new Set(
      zonesOf(context.table.id)
        .filter((zone) => zone.seatId === context.seat.id)
        .map((zone) => zone.id),
    );
    cardTableStore.getInstances().forEach((card) => {
      if (zoneIds.has(card.zoneId) && card.rotated) card.rotated = false;
    });
    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },

  async resetHand(request: CardTableResetHandRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const handContext = requireCardZoneContext(context.table, request.handZoneId);
    if (handContext.zone.seatId !== context.seat.id || handContext.manifestZone.scope !== 'seat') {
      throw denied('handZoneId');
    }

    if (handContext.manifestZone.kind !== 'hand') throw invalid('handZoneId', 'Зона не является рукой');
    const graveyardContext = requireCardZoneContext(context.table, request.graveyardZoneId);
    if (graveyardContext.zone.seatId !== context.seat.id || graveyardContext.manifestZone.scope !== 'seat') {
      throw denied('graveyardZoneId');
    }

    if (graveyardContext.manifestZone.kind !== 'graveyard') {
      throw invalid('graveyardZoneId', 'Зона не является кладбищем');
    }

    const handCards = sortedInstances(instancesOfZone(handContext.zone.id));
    if (handCards.length > 0) {
      const graveyardCards = sortedInstances(instancesOfZone(graveyardContext.zone.id));
      const last = maxPosition(graveyardCards) + handCards.length;
      if (last > CARD_TABLE_LIMITS.maxCounterCount) {
        throw invalid('graveyardZoneId', 'Переполнение позиции кладбища');
      }

      const base = graveyardCards.length;
      applyPositions(graveyardCards);
      handCards.forEach((card, index) => {
        card.zoneId = graveyardContext.zone.id;
        card.controllerSeatId = context.seat.id;
        card.position = base + index;
      });
    }

    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },

  async setRound(request: CardTableSetRoundRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    if (context.table.hostId !== MOCK_USER_ID && context.table.turnSeatId !== context.seat.id) {
      throw denied();
    }

    context.table.round = mockCardTableValidation.normalizeRound(request.round);
    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },

  async setPhase(request: CardTableSetPhaseRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    if (context.table.hostId !== MOCK_USER_ID && context.table.turnSeatId !== context.seat.id) {
      throw denied();
    }

    context.table.phase = mockCardTableValidation.normalizePhase(request.phase);
    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },
};
