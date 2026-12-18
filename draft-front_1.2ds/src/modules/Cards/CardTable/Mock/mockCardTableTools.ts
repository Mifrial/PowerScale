import type { CardInstance } from '@/modules/Cards/CardTable/Dto/CardInstance';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableInfo } from '@/modules/Cards/CardTable/Dto/CardTableInfo';
import type { CardTableSeatRecord } from '@/modules/Cards/CardTable/Dto/CardTableSeatRecord';
import type { CardTableZoneRecord } from '@/modules/Cards/CardTable/Dto/CardTableZoneRecord';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';
import type { CounterTargetType } from '@/modules/Cards/CardTable/Enum/CounterTargetType';
import type { CardTableCounterAdjustRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCounterAdjustRequest';
import type { CardTableCounterRemoveRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCounterRemoveRequest';
import type { CardTableCounterSetRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCounterSetRequest';
import type { CardTableLinkRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableLinkRequest';
import type { CardTableOverrideRemoveRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableOverrideRemoveRequest';
import type { CardTableOverrideSetRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableOverrideSetRequest';
import type { CardTableUnlinkRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableUnlinkRequest';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import { mockCardTableBase } from '@/modules/Cards/CardTable/Mock/mockCardTableBase';
import { mockCardTableValidation } from '@/modules/Cards/CardTable/Mock/mockCardTableValidation';

const {
  invalid,
  denied,
  notFound,
  requireCommandContext,
  instanceOfId,
  zoneOfId,
  requireCardZoneContext,
  canUseZone,
  canActOnCard,
  requireManifest,
  bump,
  buildDetail,
} = mockCardTableBase;

interface ResolvedTarget {
  card: CardInstance | null;
  zone: CardTableZoneRecord | null;
  private: boolean;
}

function resolveCounterTarget(
  table: CardTableInfo,
  seat: CardTableSeatRecord,
  seats: CardTableSeatRecord[],
  targetType: CounterTargetType,
  targetId: number | null | undefined,
): ResolvedTarget {
  if (targetType === 'table') {
    if (targetId !== null && targetId !== undefined && targetId !== table.id) {
      throw invalid('targetId', 'Некорректная цель счётчика');
    }

    return { card: null, zone: null, private: false };
  }

  if (targetId === null || targetId === undefined) {
    throw invalid('targetId', 'Цель счётчика обязательна');
  }

  if (targetType === 'seat') {
    const targetSeat = seats.find((entry) => entry.id === targetId);
    if (!targetSeat) throw notFound('Стул не найден');
    if (targetSeat.id !== seat.id) throw denied('targetId');

    return { card: null, zone: null, private: false };
  }

  if (targetType === 'zone') {
    const zoneContext = requireCardZoneContext(table, targetId);
    if (!canUseZone(zoneContext.manifestZone, zoneContext.zone, seat)) throw denied('targetId');
    const isPrivate =
      zoneContext.zone.seatId !== null &&
      (zoneContext.manifestZone.kind === 'hand' || zoneContext.manifestZone.visibility === 'private');

    return { card: null, zone: zoneContext.zone, private: isPrivate };
  }

  const card = instanceOfId(table.id, targetId);
  const zone = zoneOfId(table.id, card.zoneId);
  const zoneContext = requireCardZoneContext(table, card.zoneId);
  if (!canActOnCard(card, zoneContext.manifestZone, zone, seat)) throw denied('targetId');
  const isPrivate =
    zone.seatId !== null &&
    (zoneContext.manifestZone.kind === 'hand' || zoneContext.manifestZone.visibility === 'private');

  return { card, zone, private: isPrivate };
}

function resolveCounterId(targetType: CounterTargetType, targetId: number | null | undefined, tableId: number): number {
  if (targetType === 'table') {
    if (targetId !== null && targetId !== undefined && targetId !== tableId) {
      throw invalid('targetId', 'Некорректная цель счётчика');
    }

    return tableId;
  }

  if (targetId === null || targetId === undefined) {
    throw invalid('targetId', 'Цель счётчика обязательна');
  }

  return targetId;
}

function parseTargetType(raw: string): CounterTargetType {
  if (raw === 'card' || raw === 'seat' || raw === 'zone' || raw === 'table') return raw;

  throw invalid('targetType', 'Некорректный тип цели счётчика');
}

function findCounter(tableId: number, targetType: CounterTargetType, targetId: number, type: string) {
  return cardTableStore
    .getCounterRows()
    .find(
      (row) =>
        row.tableId === tableId && row.targetType === targetType && row.targetId === targetId && row.type === type,
    );
}

function parseLinkKind(raw: string): CardLinkKind {
  if (raw === 'attach' || raw === 'embed') return raw;

  throw invalid('kind', 'Некорректный вид связи');
}

function wouldCreateCycle(tableId: number, parentId: number, childId: number): boolean {
  const links = cardTableStore.getLinks().filter((link) => link.tableId === tableId);
  const visited = new Set<number>();
  const stack = [childId];
  while (stack.length > 0) {
    const node = stack.pop();
    if (node === undefined || visited.has(node)) continue;
    if (node === parentId) return true;
    visited.add(node);
    links.forEach((link) => {
      if (link.parentInstanceId === node) stack.push(link.childInstanceId);
    });
  }

  return false;
}

function counterDetail(tableId: number, seatId: number): Promise<CardTableDetail> {
  return buildDetail(tableId, seatId);
}

export const mockCardTableTools = {
  async setCounter(request: CardTableCounterSetRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const targetType = parseTargetType(request.targetType);
    const targetId = resolveCounterId(targetType, request.targetId, context.table.id);
    const count = mockCardTableValidation.normalizeCount(request.count);
    const type = mockCardTableValidation.normalizeTokenType(context.table, request.type);
    resolveCounterTarget(context.table, context.seat, context.seats, targetType, targetId);
    const existing = findCounter(context.table.id, targetType, targetId, type);
    if (existing) {
      existing.count = count;
    } else {
      cardTableStore.replaceCounterRows([
        ...cardTableStore.getCounterRows(),
        { tableId: context.table.id, targetType, targetId, type, count },
      ]);
    }

    bump(context.table);

    return counterDetail(context.table.id, context.seat.id);
  },

  async adjustCounter(request: CardTableCounterAdjustRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const targetType = parseTargetType(request.targetType);
    const targetId = resolveCounterId(targetType, request.targetId, context.table.id);
    const delta = mockCardTableValidation.normalizeDelta(request.delta);
    const type = mockCardTableValidation.normalizeTokenType(context.table, request.type);
    resolveCounterTarget(context.table, context.seat, context.seats, targetType, targetId);
    const existing = findCounter(context.table.id, targetType, targetId, type);
    const current = existing?.count ?? 0;
    const next = current + delta;
    if (next < 0 || next > CARD_TABLE_LIMITS.maxCounterCount) {
      throw invalid('count', 'Некорректное число счётчика');
    }

    if (existing) {
      existing.count = next;
    } else if (delta !== 0) {
      cardTableStore.replaceCounterRows([
        ...cardTableStore.getCounterRows(),
        { tableId: context.table.id, targetType, targetId, type, count: next },
      ]);
    }

    bump(context.table);

    return counterDetail(context.table.id, context.seat.id);
  },

  async removeCounter(request: CardTableCounterRemoveRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const targetType = parseTargetType(request.targetType);
    const targetId = resolveCounterId(targetType, request.targetId, context.table.id);
    const type = mockCardTableValidation.normalizeCounterTypeCode(request.type);
    resolveCounterTarget(context.table, context.seat, context.seats, targetType, targetId);
    const existing = findCounter(context.table.id, targetType, targetId, type);
    if (existing) {
      cardTableStore.replaceCounterRows(cardTableStore.getCounterRows().filter((row) => row !== existing));
    }

    bump(context.table);

    return counterDetail(context.table.id, context.seat.id);
  },

  async setOverride(request: CardTableOverrideSetRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const card = instanceOfId(context.table.id, request.cardId);
    const zoneContext = requireCardZoneContext(context.table, card.zoneId);
    if (!canActOnCard(card, zoneContext.manifestZone, zoneContext.zone, context.seat)) throw denied('cardId');
    const { record } = requireManifest(context.table, false);
    const normalized = await mockCardTableValidation.validateOverride(
      context.table,
      record.manifest,
      card.definitionId,
      card.isToken,
      request.field,
      request.value,
      request.until,
    );
    const existing = cardTableStore
      .getOverrideRows()
      .find((row) => row.instanceId === card.id && row.field === normalized.field);
    if (existing) {
      existing.value = normalized.value;
      existing.until = normalized.until;
    } else {
      cardTableStore.replaceOverrideRows([
        ...cardTableStore.getOverrideRows(),
        {
          instanceId: card.id,
          field: normalized.field,
          value: normalized.value,
          until: normalized.until,
        },
      ]);
    }

    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },

  async removeOverride(request: CardTableOverrideRemoveRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const card = instanceOfId(context.table.id, request.cardId);
    const zoneContext = requireCardZoneContext(context.table, card.zoneId);
    if (!canActOnCard(card, zoneContext.manifestZone, zoneContext.zone, context.seat)) throw denied('cardId');
    const field = mockCardTableValidation.normalizeFieldCode(request.field, 'field');
    const existing = cardTableStore.getOverrideRows().find((row) => row.instanceId === card.id && row.field === field);
    if (existing) {
      cardTableStore.replaceOverrideRows(cardTableStore.getOverrideRows().filter((row) => row !== existing));
    }

    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },

  async linkCard(request: CardTableLinkRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const kind = parseLinkKind(request.kind);
    const parent = instanceOfId(context.table.id, request.parentInstanceId);
    const parentContext = requireCardZoneContext(context.table, parent.zoneId);
    const child = instanceOfId(context.table.id, request.childInstanceId);
    const childContext = requireCardZoneContext(context.table, child.zoneId);
    if (!canActOnCard(parent, parentContext.manifestZone, parentContext.zone, context.seat)) {
      throw denied('parentInstanceId');
    }

    if (!canActOnCard(child, childContext.manifestZone, childContext.zone, context.seat)) {
      throw denied('childInstanceId');
    }

    if (parent.id === child.id) throw invalid('childInstanceId', 'Карта не может ссылаться на себя');
    const links = cardTableStore.getLinks().filter((link) => link.tableId === context.table.id);
    const duplicate = links.find(
      (link) => link.parentInstanceId === parent.id && link.childInstanceId === child.id && link.kind === kind,
    );
    if (duplicate) throw invalid('childInstanceId', 'Такая связь уже есть');
    if (wouldCreateCycle(context.table.id, parent.id, child.id)) {
      throw invalid('childInstanceId', 'Связь создаёт цикл');
    }

    let position: number;
    if (request.position !== null && request.position !== undefined) {
      if (
        typeof request.position !== 'number' ||
        !Number.isInteger(request.position) ||
        request.position < 0 ||
        request.position > CARD_TABLE_LIMITS.maxCounterCount
      ) {
        throw invalid('position', 'Некорректная позиция связи');
      }

      position = request.position;
    } else {
      const max = links
        .filter((link) => link.parentInstanceId === parent.id && link.kind === kind)
        .reduce((current, link) => Math.max(current, link.position), -1);
      position = max + 1;
      if (position > CARD_TABLE_LIMITS.maxCounterCount) throw invalid('position', 'Переполнение позиции связи');
    }

    cardTableStore.replaceLinks([
      ...cardTableStore.getLinks(),
      {
        id: cardTableStore.nextLinkId(),
        tableId: context.table.id,
        parentInstanceId: parent.id,
        childInstanceId: child.id,
        kind,
        position,
      },
    ]);
    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },

  async unlinkCard(request: CardTableUnlinkRequest): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const link = cardTableStore
      .getLinks()
      .find((entry) => entry.tableId === context.table.id && entry.id === request.linkId);
    if (!link) throw notFound('Связь не найдена');
    const parent = instanceOfId(context.table.id, link.parentInstanceId);
    const parentContext = requireCardZoneContext(context.table, parent.zoneId);
    const child = instanceOfId(context.table.id, link.childInstanceId);
    const childContext = requireCardZoneContext(context.table, child.zoneId);
    if (
      !canActOnCard(parent, parentContext.manifestZone, parentContext.zone, context.seat) ||
      !canActOnCard(child, childContext.manifestZone, childContext.zone, context.seat)
    ) {
      throw denied('linkId');
    }

    cardTableStore.replaceLinks(cardTableStore.getLinks().filter((entry) => entry !== link));
    bump(context.table);

    return buildDetail(context.table.id, context.seat.id);
  },
};
