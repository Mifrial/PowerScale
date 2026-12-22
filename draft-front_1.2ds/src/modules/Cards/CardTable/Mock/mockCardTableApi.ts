import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import type { ManifestZone } from '@/modules/Cards/Card/Dto/ManifestZone';
import { cardSetStore } from '@/modules/Cards/CardSet/Mock/cardSetStore';
import type { CardInstance } from '@/modules/Cards/CardTable/Dto/CardInstance';
import type { CardTableZoneRecord } from '@/modules/Cards/CardTable/Dto/CardTableZoneRecord';
import type { CardTableCreateRequest } from '@/modules/Cards/CardTable/Dto/CardTableCreateRequest';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableInfo } from '@/modules/Cards/CardTable/Dto/CardTableInfo';
import type { CardTablePage } from '@/modules/Cards/CardTable/Dto/CardTablePage';
import type { CardTableQuery } from '@/modules/Cards/CardTable/Dto/CardTableQuery';
import type { CardTableSeatRecord } from '@/modules/Cards/CardTable/Dto/CardTableSeatRecord';
import type { CardTableSummary } from '@/modules/Cards/CardTable/Dto/CardTableSummary';
import type { CardTableAddSeatRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableAddSeatRequest';
import type { CardTableCancelOfferRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCancelOfferRequest';
import type { CardTableCancelOffersRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableCancelOffersRequest';
import type { CardTableClaimOfferRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableClaimOfferRequest';
import type { CardTableDealSharedRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableDealSharedRequest';
import type { CardTableDeleteRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableDeleteRequest';
import type { CardTableDrawTopRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableDrawTopRequest';
import type { CardTableFinishRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableFinishRequest';
import type { CardTableFlipCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableFlipCardRequest';
import type { CardTableJoinRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableJoinRequest';
import type { CardTableLeaveRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableLeaveRequest';
import type { CardTableMoveCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableMoveCardRequest';
import type { CardTableRemoveSeatRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableRemoveSeatRequest';
import type { CardTableResolveOfferClaimRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableResolveOfferClaimRequest';
import type { CardTableRotateCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableRotateCardRequest';
import type { CardTableSetReservationRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetReservationRequest';
import type { CardTableSetSeatDeckRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetSeatDeckRequest';
import type { CardTableSetSeatSetupRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetSeatSetupRequest';
import type { CardTableSetTableSetupRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetTableSetupRequest';
import type { CardTableSetTurnRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableSetTurnRequest';
import type { CardTableShuffleDeckRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableShuffleDeckRequest';
import type { CardTableShowHandRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableShowHandRequest';
import type { CardTableStartRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableStartRequest';
import type { CardTableTransferCardRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableTransferCardRequest';
import type { CardTableUpdateRequest } from '@/modules/Cards/CardTable/Dto/Request/CardTableUpdateRequest';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';

export { resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import type { ICardTableApi } from '@/modules/Cards/CardTable/Interface/ICardTableApi';
import { mockCardTableTools } from '@/modules/Cards/CardTable/Mock/mockCardTableTools';
import { mockCardTableTokens } from '@/modules/Cards/CardTable/Mock/mockCardTableTokens';
import { mockCardTableFlow } from '@/modules/Cards/CardTable/Mock/mockCardTableFlow';
import {
  appendMockTableLog,
  ensureMockTableChat,
  pruneMockTableChat,
} from '@/modules/Cards/CardTable/Mock/mockCardTableChat';

import { mockCardTableBase } from '@/modules/Cards/CardTable/Mock/mockCardTableBase';

const {
  MOCK_USER_ID,
  MIN_SEATS,
  MAX_SEATS,
  NAME_MAX,
  invalid,
  denied,
  notFound,
  nowUnix,
  requireTable,
  seatsOf,
  zonesOf,
  instancesOfZone,
  zoneOfId,
  instanceOfId,
  findMode,
  getRelation,
  resolveActiveSeat,
  assertControlledSeat,
  isSeatOccupied,
  seatOfUser,
  requireManifest,
  assertVersion,
  bump,
  assertMember,
  assertHost,
  sortedInstances,
  insertInstance,
  applyPositions,
  parseSeats,
  parseZonesRaw,
  validateManualChoices,
  validateDeck,
  shuffleList,
  buildDetail,
  summaryFor,
  requireCardZoneContext,
  canUseZone,
  canActOnCard,
  clearSetup,
  assertOccupiedCardsForDeal,
  assertTargetHand,
  assertOwnHand,
  moveToHand,
  applyCardStateToZone,
  validateStart,
  materializeStart,
  requireCommandContext,
  pushSetupRows,
} = mockCardTableBase;

function isPrivateMockZone(manifestZone: ManifestZone, zone: CardTableZoneRecord): boolean {
  if (zone.seatId === null) return manifestZone.visibility === 'private';

  return manifestZone.kind === 'hand' || manifestZone.visibility === 'private';
}

function isPublicMockCardFace(card: CardInstance, manifestZone: ManifestZone, zone: CardTableZoneRecord): boolean {
  if (!card.faceUp) return false;
  if (zone.seatId === null) return manifestZone.visibility === 'public';

  return manifestZone.kind !== 'hand' && manifestZone.visibility !== 'private';
}

function getMockCardName(card: CardInstance): string {
  if (card.definitionId === null) return '';

  return cardSetStore.getDefinitionById(card.definitionId)?.name ?? '';
}

export const mockCardTableApi: ICardTableApi = {
  ...mockCardTableTools,
  ...mockCardTableTokens,
  ...mockCardTableFlow,

  async findTables(query: CardTableQuery = {}, _signal?: AbortSignal): Promise<CardTablePage> {
    const limit = query.limit ?? 50;
    const offset = query.offset ?? 0;
    if (limit < 1 || limit > 100 || offset < 0) throw invalid('limit', 'Некорректные границы страницы');
    const summaries: CardTableSummary[] = [];
    cardTableStore.getTables().forEach((table) => {
      if (table.status === 'finished' && !query.includeFinished) return;
      const summary = summaryFor(table, seatsOf(table.id));
      if (summary) summaries.push(summary);
    });
    summaries.sort((left, right) => {
      const leftOpen = left.relation === 'open' ? 1 : 0;
      const rightOpen = right.relation === 'open' ? 1 : 0;

      return leftOpen - rightOpen || right.updatedAt - left.updatedAt || right.id - left.id;
    });

    return { items: structuredClone(summaries.slice(offset, offset + limit)), total: summaries.length };
  },

  async getTable(id: number, seatId?: number | null, _signal?: AbortSignal): Promise<CardTableDetail> {
    return buildDetail(id, seatId ?? null);
  },

  async createTable(request: CardTableCreateRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const record = rulesetStore.getByCode(request.ruleset.trim());
    if (!record) throw notFound('Система правил не найдена');
    if (!record.active) throw invalid('ruleset', 'Система правил выключена');
    const mode = findMode(record.manifest, request.mode);
    if (!mode || mode.active === false) throw invalid('mode', 'Режим выключен или отсутствует');
    const name = request.name.trim();
    if (name === '' || name.length > NAME_MAX) throw invalid('name', 'Некорректное название');
    const hotSeat = request.hotSeat === true;
    const seats = parseSeats(request.seats, MOCK_USER_ID, hotSeat);
    const stamp = nowUnix();
    const table: CardTableInfo = {
      id: cardTableStore.nextTableId(),
      hostId: MOCK_USER_ID,
      ruleset: request.ruleset.trim(),
      mode: request.mode,
      hotSeat,
      name,
      status: 'preparing',
      version: 1,
      chatId: null,
      turnSeatId: null,
      round: 0,
      phase: '',
      createdAt: stamp,
      updatedAt: stamp,
      counters: [],
    };
    cardTableStore.getTables().push(table);
    seats.forEach((seat, index) => {
      cardTableStore.getSeats().push({
        id: cardTableStore.nextSeatId(),
        tableId: table.id,
        position: index + 1,
        userId: index === 0 ? MOCK_USER_ID : null,
        reservedUserId: hotSeat ? null : index === 0 ? null : seat.reservedUserId,
        deckId: null,
      });
    });
    const chatId = ensureMockTableChat(table, seatsOf(table.id));
    appendMockTableLog(chatId, table.id, `Создаёт стол «${name}»`);

    return buildDetail(table.id);
  },

  async updateTable(request: CardTableUpdateRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    assertMember(table, seats);
    if (request.seatId != null) resolveActiveSeat(table, seats, request.seatId);
    if (table.status !== 'preparing') throw invalid('status', 'Статус не допускает действие');
    assertHost(table);
    const name = request.name.trim();
    if (name === '' || name.length > NAME_MAX) throw invalid('name', 'Некорректное название');
    assertVersion(table, request.expectedVersion);
    table.name = name;
    bump(table);
    const chatId = ensureMockTableChat(table, seats);
    appendMockTableLog(chatId, table.id, `Переименовывает стол в «${name}»`);

    return buildDetail(table.id, request.seatId ?? null);
  },

  async deleteTable(request: CardTableDeleteRequest, _signal?: AbortSignal): Promise<void> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    const relation = getRelation(table, seats, MOCK_USER_ID);
    if (relation === 'none') throw notFound();
    if (relation !== 'host') throw denied();
    if (table.status !== 'preparing') throw invalid('status', 'Удалить можно только в подготовке');
    assertVersion(table, request.expectedVersion);
    const chatId = table.chatId;
    const hostId = table.hostId;
    if (chatId !== null) {
      appendMockTableLog(chatId, table.id, `Отменяет стол «${table.name}»`);
      pruneMockTableChat(chatId, [hostId]);
    }
    const zoneIds = new Set(zonesOf(table.id).map((zone) => zone.id));
    cardTableStore.getTables().splice(cardTableStore.getTables().indexOf(table), 1);
    cardTableStore.replaceSeats(cardTableStore.getSeats().filter((seat) => seat.tableId !== table.id));
    cardTableStore.replaceZones(cardTableStore.getZones().filter((zone) => zone.tableId !== table.id));
    cardTableStore.replaceInstances(cardTableStore.getInstances().filter((instance) => !zoneIds.has(instance.zoneId)));
    clearSetup(table.id);
  },

  async joinTable(request: CardTableJoinRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    assertMember(table, seats);
    if (table.hotSeat) throw denied('seatId');
    if (table.status !== 'preparing') throw invalid('status', 'Статус не допускает действие');
    const target = seats.find((seat) => seat.id === request.seatId);
    if (!target) throw invalid('seatId', 'Стул не найден');
    if (seatOfUser(seats, MOCK_USER_ID)) throw denied('seatId');
    const reserved = seats.find((seat) => seat.reservedUserId === MOCK_USER_ID && seat.userId === null);
    if (reserved) {
      if (reserved.id !== target.id || target.userId !== null) throw denied('seatId');
    } else if (target.userId !== null || target.reservedUserId !== null) {
      throw denied('seatId');
    }

    assertVersion(table, request.expectedVersion);
    target.userId = MOCK_USER_ID;
    bump(table);
    const chatId = ensureMockTableChat(table, seatsOf(table.id));
    appendMockTableLog(chatId, table.id, `Занимает стул ${target.position}`);

    return buildDetail(table.id);
  },

  async leaveTable(request: CardTableLeaveRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    assertMember(table, seats);
    if (table.hostId === MOCK_USER_ID) throw denied();
    const seat = seatOfUser(seats, MOCK_USER_ID);
    if (!seat) throw denied();
    if (table.status !== 'preparing') throw invalid('status', 'Статус не допускает действие');
    assertVersion(table, request.expectedVersion);
    const chatId = ensureMockTableChat(table, seats);
    const position = seat.position;
    seat.userId = null;
    seat.deckId = null;
    cardTableStore.replaceSetupChoices(
      cardTableStore.getSetupChoices().filter((row) => row.tableId !== table.id || row.scopeKey !== `seat:${seat.id}`),
    );
    bump(table);
    appendMockTableLog(chatId, table.id, `Освобождает стул ${position}`);
    ensureMockTableChat(table, seatsOf(table.id));

    return buildDetail(table.id);
  },

  async addSeat(request: CardTableAddSeatRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    assertMember(table, seats);
    if (request.seatId != null) resolveActiveSeat(table, seats, request.seatId);
    if (table.status !== 'preparing') throw invalid('status', 'Статус не допускает действие');
    assertHost(table);
    if (seats.length >= MAX_SEATS) throw invalid('seats', 'Слишком много стульев');
    if (
      request.position < 1 ||
      request.position > MAX_SEATS ||
      seats.some((seat) => seat.position === request.position)
    ) {
      throw invalid('seats', 'Некорректная позиция стула');
    }

    const reserved = request.reservedUserId ?? null;
    if (table.hotSeat && reserved !== null) {
      throw invalid('reservedUserId', 'Хот-сит не поддерживает резервы');
    }
    if (reserved !== null) {
      if (
        reserved < 1 ||
        reserved === table.hostId ||
        seats.some((seat) => seat.userId === reserved || seat.reservedUserId === reserved)
      ) {
        throw invalid('seats', 'Резерв недопустим');
      }
    }

    assertVersion(table, request.expectedVersion);
    cardTableStore.getSeats().push({
      id: cardTableStore.nextSeatId(),
      tableId: table.id,
      position: request.position,
      userId: null,
      reservedUserId: table.hotSeat ? null : reserved,
      deckId: null,
    });
    bump(table);
    const chatId = ensureMockTableChat(table, seatsOf(table.id));
    appendMockTableLog(chatId, table.id, `Добавляет стул ${request.position}`);

    return buildDetail(table.id, request.seatId ?? null);
  },

  async removeSeat(request: CardTableRemoveSeatRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    const activeSeatId =
      request.activeSeatId != null && request.activeSeatId !== request.seatId ? request.activeSeatId : null;
    assertMember(table, seats);
    if (activeSeatId !== null) resolveActiveSeat(table, seats, activeSeatId);
    if (table.status !== 'preparing') throw invalid('status', 'Статус не допускает действие');
    assertHost(table);
    const target = seats.find((seat) => seat.id === request.seatId);
    if (!target) throw notFound('Стул не найден');
    if (target.position === 1 || target.userId === table.hostId) throw invalid('seatId', 'Стул хоста нельзя удалить');
    if (seats.length <= MIN_SEATS) throw invalid('seats', 'Нужно минимум два стула');
    if (!table.hotSeat && target.userId !== null) throw invalid('seatId', 'Занятый стул нельзя удалить');
    assertVersion(table, request.expectedVersion);
    cardTableStore.replaceSeats(cardTableStore.getSeats().filter((seat) => seat.id !== target.id));
    cardTableStore.replaceSetupChoices(
      cardTableStore
        .getSetupChoices()
        .filter((row) => row.tableId !== table.id || row.scopeKey !== `seat:${target.id}`),
    );
    cardTableStore.replaceCounterRows(
      cardTableStore
        .getCounterRows()
        .filter((row) => !(row.tableId === table.id && row.targetType === 'seat' && row.targetId === target.id)),
    );
    bump(table);
    const chatId = ensureMockTableChat(table, seatsOf(table.id));
    appendMockTableLog(chatId, table.id, `Удаляет стул ${target.position}`);

    return buildDetail(table.id, activeSeatId);
  },

  async setReservation(request: CardTableSetReservationRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    assertMember(table, seats);
    assertHost(table);
    if (table.hotSeat) throw invalid('seatId', 'Хот-сит не поддерживает резервы');
    if (table.status !== 'preparing') throw invalid('status', 'Статус не допускает действие');
    const target = seats.find((seat) => seat.id === request.seatId);
    if (!target) throw notFound('Стул не найден');
    if (target.position === 1 || target.userId !== null) {
      throw invalid('seatId', 'Стул нельзя зарезервировать');
    }
    const reserved = request.reservedUserId;
    if (reserved !== null) {
      const busy = seats.some(
        (seat) => seat.id !== target.id && (seat.userId === reserved || seat.reservedUserId === reserved),
      );
      if (reserved < 1 || reserved === table.hostId || busy) throw invalid('seats', 'Резерв недопустим');
    }

    assertVersion(table, request.expectedVersion);
    target.reservedUserId = reserved;
    bump(table);
    const chatId = ensureMockTableChat(table, seatsOf(table.id));
    appendMockTableLog(
      chatId,
      table.id,
      reserved === null ? `Снимает резерв со стула ${target.position}` : `Назначает резерв на стул ${target.position}`,
    );

    return buildDetail(table.id);
  },

  async setSeatDeck(request: CardTableSetSeatDeckRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    assertMember(table, seats);
    const target = assertControlledSeat(table, seats, request.seatId);
    if (table.status !== 'preparing') throw invalid('status', 'Статус не допускает действие');
    requireManifest(table, true);
    if (request.deckId !== null) validateDeck(table, request.deckId);
    assertVersion(table, request.expectedVersion);
    target.deckId = request.deckId;
    bump(table);
    const chatId = ensureMockTableChat(table, seatsOf(table.id));
    appendMockTableLog(
      chatId,
      table.id,
      request.deckId === null
        ? `Снимает выбор деки у стула ${target.position}`
        : `Выбирает деку для стула ${target.position}`,
    );

    return buildDetail(table.id, request.seatId);
  },

  async setSeatSetup(request: CardTableSetSeatSetupRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    assertMember(table, seats);
    const target = assertControlledSeat(table, seats, request.seatId);
    if (table.status !== 'preparing') throw invalid('status', 'Статус не допускает действие');
    const { record, mode } = requireManifest(table, true);
    const zones = parseZonesRaw(request.zones);
    validateManualChoices(table, record.manifest, mode, 'seat', zones);
    assertVersion(table, request.expectedVersion);
    pushSetupRows(table.id, request.seatId, `seat:${request.seatId}`, zones);
    bump(table);
    const chatId = ensureMockTableChat(table, seatsOf(table.id));
    appendMockTableLog(chatId, table.id, `Меняет стартовые карты стула ${target.position}`);

    return buildDetail(table.id, request.seatId);
  },

  async setTableSetup(request: CardTableSetTableSetupRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    assertMember(table, seats);
    if (request.seatId != null) resolveActiveSeat(table, seats, request.seatId);
    if (table.status !== 'preparing') throw invalid('status', 'Статус не допускает действие');
    assertHost(table);
    const { record, mode } = requireManifest(table, true);
    const zones = parseZonesRaw(request.zones);
    validateManualChoices(table, record.manifest, mode, 'table', zones);
    assertVersion(table, request.expectedVersion);
    pushSetupRows(table.id, null, 'table', zones);
    bump(table);
    const chatId = ensureMockTableChat(table, seatsOf(table.id));
    appendMockTableLog(chatId, table.id, 'Меняет стартовые карты стола');

    return buildDetail(table.id, request.seatId ?? null);
  },

  async startTable(request: CardTableStartRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    assertMember(table, seats);
    if (request.seatId != null) resolveActiveSeat(table, seats, request.seatId);
    if (table.status !== 'preparing') throw invalid('status', 'Статус не допускает действие');
    assertHost(table);
    const { record, mode } = requireManifest(table, true);
    validateStart(table, record.manifest, mode, seats);
    assertVersion(table, request.expectedVersion);
    materializeStart(table, record.manifest, mode, seats);
    const hostSeat = seats.find((seat) => seat.position === 1);
    table.status = 'running';
    table.round = 1;
    table.turnSeatId = hostSeat?.id ?? null;
    if (request.randomTurnOrder) {
      const order = shuffleList(seats.filter((seat) => isSeatOccupied(table, seat)));
      order.forEach((seat, index) => {
        seat.turnOrder = index + 1;
      });
      table.turnSeatId = order[0]?.id ?? table.turnSeatId;
    }
    bump(table);
    const chatId = ensureMockTableChat(table, seatsOf(table.id));
    appendMockTableLog(chatId, table.id, 'Запускает стол');

    return buildDetail(table.id, request.seatId ?? null);
  },

  async finishTable(request: CardTableFinishRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const table = requireTable(request.id);
    const seats = seatsOf(table.id);
    assertMember(table, seats);
    if (request.seatId != null) resolveActiveSeat(table, seats, request.seatId);
    if (table.status !== 'running') throw invalid('status', 'Статус не допускает действие');
    assertHost(table);
    assertVersion(table, request.expectedVersion);
    table.status = 'finished';
    bump(table);
    const chatId = ensureMockTableChat(table, seatsOf(table.id));
    appendMockTableLog(chatId, table.id, 'Завершает стол');

    return buildDetail(table.id, request.seatId ?? null);
  },

  async shuffleDeck(request: CardTableShuffleDeckRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const { zone, manifestZone } = requireCardZoneContext(context.table, request.zoneId);
    if (manifestZone.kind !== 'deck') throw invalid('zoneId', 'Зона не является колодой');
    if (!canUseZone(manifestZone, zone, context.seat)) throw denied('zoneId');
    const cards = sortedInstances(instancesOfZone(zone.id));
    if (cards.length > 1) applyPositions(shuffleList(cards));
    bump(context.table);
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(chatId, context.table.id, 'Перемешивает колоду');

    return buildDetail(context.table.id, context.seat.id);
  },

  async moveCard(request: CardTableMoveCardRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const card = instanceOfId(context.tableId, request.cardId);
    const source = zoneOfId(context.tableId, card.zoneId);
    const target = zoneOfId(context.tableId, request.targetZoneId);
    const sourceManifest = requireCardZoneContext(context.table, source.id).manifestZone;
    const targetManifest = requireCardZoneContext(context.table, target.id).manifestZone;
    if (!canActOnCard(card, sourceManifest, source, context.seat)) throw denied('cardId');
    if (target.seatId !== null && target.seatId !== context.seat.id) throw denied('targetZoneId');
    if (!canUseZone(targetManifest, target, context.seat)) throw denied('targetZoneId');
    if (source.id === target.id) {
      if (targetManifest.kind === 'stack') throw invalid('targetPosition', 'Стек нельзя переупорядочивать');
      const without = sortedInstances(instancesOfZone(source.id)).filter((entry) => entry.id !== card.id);
      if (request.targetPosition < 0 || request.targetPosition > without.length) {
        throw invalid('targetPosition', 'Некорректная позиция');
      }

      applyPositions(insertInstance(without, card, request.targetPosition));
    } else {
      if (sourceManifest.kind === 'stack') {
        const sourceCards = sortedInstances(instancesOfZone(source.id));
        let top = sourceCards[0];
        sourceCards.forEach((entry) => {
          if (top && (entry.position > top.position || (entry.position === top.position && entry.id > top.id))) {
            top = entry;
          }
        });
        if (!top || top.id !== card.id) throw invalid('cardId', 'Можно перенести только верхнюю карту стека');
      }

      const targetCards = sortedInstances(instancesOfZone(target.id));
      if (targetManifest.kind === 'stack' && request.targetPosition !== targetCards.length) {
        throw invalid('targetPosition', 'В стек можно положить только на верх');
      }

      const sourceRemaining = sortedInstances(instancesOfZone(source.id)).filter((entry) => entry.id !== card.id);
      if (request.targetPosition < 0 || request.targetPosition > targetCards.length) {
        throw invalid('targetPosition', 'Некорректная позиция');
      }

      const desired = insertInstance(targetCards, card, request.targetPosition);
      applyPositions(sourceRemaining);
      applyCardStateToZone(card, target, targetManifest);
      if (request.faceUp !== undefined && targetManifest.kind !== 'hand' && targetManifest.kind !== 'deck') {
        card.faceUp = request.faceUp;
      } else if (sourceManifest.kind === 'hand' && targetManifest.kind === 'battlefield') {
        card.faceUp = true;
      }
      card.zoneId = target.id;
      applyPositions(desired);
    }

    bump(context.table);
    const publicFace =
      !isPrivateMockZone(sourceManifest, source) &&
      !isPrivateMockZone(targetManifest, target) &&
      isPublicMockCardFace(card, targetManifest, target);
    const publicName = publicFace ? getMockCardName(card) : '';
    const isPublic = publicName !== '';
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(
      chatId,
      context.table.id,
      isPublic ? `Перемещает карту «${publicName}»` : 'Перемещает карту',
      isPublic ? card.id : undefined,
    );

    return buildDetail(context.table.id, context.seat.id);
  },

  async drawTop(request: CardTableDrawTopRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const { zone: deck, manifestZone: deckManifest } = requireCardZoneContext(context.table, request.deckZoneId);
    const { zone: hand, manifestZone: handManifest } = requireCardZoneContext(context.table, request.handZoneId);
    if (deck.seatId !== context.seat.id || deckManifest.scope !== 'seat') throw denied('deckZoneId');
    if (deckManifest.kind !== 'deck') throw invalid('deckZoneId', 'Зона не является колодой');
    if (hand.seatId !== context.seat.id || handManifest.scope !== 'seat') throw denied('handZoneId');
    if (handManifest.kind !== 'hand') throw invalid('handZoneId', 'Зона не является рукой');
    const deckCards = sortedInstances(instancesOfZone(deck.id));
    const top = assertOccupiedCardsForDeal(deckCards);
    const remaining = deckCards.slice(1);
    const handCards = sortedInstances(instancesOfZone(hand.id));
    const newPosition = handCards.length === 0 ? 0 : Math.max(...handCards.map((entry) => entry.position)) + 1;
    applyPositions(remaining);
    top.zoneId = hand.id;
    top.controllerSeatId = context.seat.id;
    top.faceUp = false;
    top.rotated = false;
    top.position = newPosition;
    bump(context.table);
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(chatId, context.table.id, 'Берёт карту из колоды в руку');

    return buildDetail(context.table.id, context.seat.id);
  },

  async rotateCard(request: CardTableRotateCardRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const card = instanceOfId(context.tableId, request.cardId);
    const { zone, manifestZone } = requireCardZoneContext(context.table, card.zoneId);
    if (!canActOnCard(card, manifestZone, zone, context.seat)) throw denied('cardId');
    card.rotated = request.rotated;
    bump(context.table);
    const publicFace = !isPrivateMockZone(manifestZone, zone) && isPublicMockCardFace(card, manifestZone, zone);
    const publicName = publicFace ? getMockCardName(card) : '';
    const isPublic = publicName !== '';
    const verb = request.rotated ? 'Поворачивает карту' : 'Разворачивает карту';
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(
      chatId,
      context.table.id,
      isPublic ? `${verb} «${publicName}»` : verb,
      isPublic ? card.id : undefined,
    );

    return buildDetail(context.table.id, context.seat.id);
  },

  async flipCard(request: CardTableFlipCardRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const card = instanceOfId(context.tableId, request.cardId);
    const { zone, manifestZone } = requireCardZoneContext(context.table, card.zoneId);
    if (zone.seatId === null && manifestZone.kind === 'deck') throw denied();
    if (!canActOnCard(card, manifestZone, zone, context.seat)) throw denied('cardId');
    if (!request.faceUp && card.controllerSeatId === null) card.controllerSeatId = context.seat.id;
    card.faceUp = request.faceUp;
    bump(context.table);
    const publicFace = !isPrivateMockZone(manifestZone, zone) && isPublicMockCardFace(card, manifestZone, zone);
    const publicName = publicFace ? getMockCardName(card) : '';
    const isPublic = publicName !== '';
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(
      chatId,
      context.table.id,
      isPublic ? `Переворачивает карту «${publicName}» лицом вверх` : 'Переворачивает карту',
      isPublic ? card.id : undefined,
    );

    return buildDetail(context.table.id, context.seat.id);
  },

  async transferCard(request: CardTableTransferCardRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const card = instanceOfId(context.tableId, request.cardId);
    const source = zoneOfId(context.tableId, card.zoneId);
    const target = zoneOfId(context.tableId, request.targetZoneId);
    const sourceManifest = requireCardZoneContext(context.table, source.id).manifestZone;
    const targetManifest = requireCardZoneContext(context.table, target.id).manifestZone;
    assertOwnHand(source, sourceManifest, context.seat);
    const targetSeatId = assertTargetHand(context.table, target, targetManifest, context.seat, context.seats);
    const sourceCards = sortedInstances(instancesOfZone(source.id));
    const remaining = sourceCards.filter((entry) => entry.id !== card.id);
    moveToHand(context.table, card, target, targetSeatId, remaining, source);
    bump(context.table);
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(chatId, context.table.id, 'Передаёт карту из руки');

    return buildDetail(context.table.id, context.seat.id);
  },

  async dealFromSharedDeck(request: CardTableDealSharedRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const { zone: deck, manifestZone: deckManifest } = requireCardZoneContext(context.table, request.deckZoneId);
    if (deck.seatId !== null || deckManifest.scope !== 'table') throw denied('deckZoneId');
    if (deckManifest.kind !== 'deck') throw invalid('deckZoneId', 'Зона не является колодой');
    const { zone: target, manifestZone: targetManifest } = requireCardZoneContext(context.table, request.targetZoneId);
    const targetSeatId = assertTargetHand(context.table, target, targetManifest, context.seat, context.seats);
    const deckCards = sortedInstances(instancesOfZone(deck.id));
    const top = assertOccupiedCardsForDeal(deckCards);
    moveToHand(context.table, top, target, targetSeatId, deckCards.slice(1));
    bump(context.table);
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(chatId, context.table.id, 'Раздаёт карту из общей колоды в руку');

    return buildDetail(context.table.id, context.seat.id);
  },

  async setTurn(request: CardTableSetTurnRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    if (context.table.turnSeatId !== context.seat.id) throw denied();
    let target: CardTableSeatRecord | null | undefined;
    let wrapped = false;
    if (request.advance) {
      const order = context.seats
        .filter((seat) => isSeatOccupied(context.table, seat))
        .sort(
          (left, right) =>
            (left.turnOrder ?? Number.MAX_SAFE_INTEGER) - (right.turnOrder ?? Number.MAX_SAFE_INTEGER) ||
            left.position - right.position ||
            left.id - right.id,
        );
      if (order.length < 2) throw invalid('turnSeatId', 'Нет следующего стула');
      const index = order.findIndex((seat) => seat.id === context.seat.id);
      if (index < 0) throw denied();
      wrapped = index === order.length - 1;
      target = order[wrapped ? 0 : index + 1];
    } else {
      target = context.seats.find((seat) => seat.id === request.targetSeatId);
      if (!target || target.id === context.seat.id || !isSeatOccupied(context.table, target)) {
        throw invalid('targetSeatId', 'Целевой стул недопустим');
      }
    }

    context.table.turnSeatId = target.id;
    if (wrapped) context.table.round += 1;
    bump(context.table);
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(
      chatId,
      context.table.id,
      wrapped
        ? `Передаёт ход на стул ${target.position}, начинается раунд ${context.table.round}`
        : `Передаёт ход на стул ${target.position}`,
    );

    return buildDetail(context.table.id, context.seat.id);
  },

  async showHand(request: CardTableShowHandRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    if (request.cardIds.length === 0 || request.cardIds.length > 50) {
      throw invalid('cardIds', 'Некорректный список карт');
    }
    if (new Set(request.cardIds).size !== request.cardIds.length) throw invalid('cardIds', 'Карты повторяются');
    if (request.targetSeatId !== null) {
      const target = context.seats.find((seat) => seat.id === request.targetSeatId);
      if (!target || target.id === context.seat.id || !isSeatOccupied(context.table, target)) {
        throw invalid('targetSeatId', 'Целевой стул недопустим');
      }
    }
    for (const cardId of request.cardIds) {
      const card = instanceOfId(context.tableId, cardId);
      const { zone, manifestZone } = requireCardZoneContext(context.table, card.zoneId);
      if (zone.seatId !== context.seat.id || manifestZone.kind !== 'hand') {
        throw denied('cardIds');
      }
    }
    const kept = cardTableStore.getOffers().filter((offer) => !request.cardIds.includes(offer.instanceId));
    const created = request.cardIds.map((cardId) => ({
      id: cardTableStore.nextOfferId(),
      tableId: context.tableId,
      instanceId: cardId,
      fromSeatId: context.seat.id,
      targetSeatId: request.targetSeatId,
      faceUp: request.faceUp,
      claimSeatId: null,
      claimKind: null,
    }));
    cardTableStore.replaceOffers([...kept, ...created]);
    bump(context.table);
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(
      chatId,
      context.table.id,
      request.faceUp ? 'Показывает карты из руки в открытую' : 'Показывает карты из руки рубашкой вниз',
    );

    return buildDetail(context.table.id, context.seat.id);
  },

  async claimOffer(request: CardTableClaimOfferRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    if (request.kind !== 'take' && request.kind !== 'play') throw invalid('kind', 'Некорректный вид заявки');
    const offer = cardTableStore
      .getOffers()
      .find((entry) => entry.id === request.offerId && entry.tableId === context.tableId);
    if (!offer) throw notFound('Показ не найден');
    if (offer.fromSeatId === context.seat.id) throw denied('offerId');
    if (offer.targetSeatId !== null && offer.targetSeatId !== context.seat.id) throw denied('offerId');
    if (offer.claimSeatId !== null && offer.claimSeatId !== context.seat.id) throw denied('offerId');
    const card = instanceOfId(context.tableId, offer.instanceId);
    const { zone, manifestZone } = requireCardZoneContext(context.table, card.zoneId);
    if (zone.seatId !== offer.fromSeatId || manifestZone.kind !== 'hand') {
      cardTableStore.replaceOffers(cardTableStore.getOffers().filter((entry) => entry.id !== offer.id));
      throw invalid('offerId', 'Карта уже не в руке');
    }
    offer.claimSeatId = context.seat.id;
    offer.claimKind = request.kind;
    bump(context.table);
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(chatId, context.table.id, 'Оставляет заявку на показанную карту');

    return buildDetail(context.table.id, context.seat.id);
  },

  async resolveOfferClaim(request: CardTableResolveOfferClaimRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const offer = cardTableStore
      .getOffers()
      .find((entry) => entry.id === request.offerId && entry.tableId === context.tableId);
    if (!offer) throw notFound('Показ не найден');
    if (offer.fromSeatId !== context.seat.id) throw denied('offerId');
    if (offer.claimSeatId === null || offer.claimKind === null) throw invalid('offerId', 'Нет заявки');
    let acceptedText: string;
    if (!request.accept) {
      offer.claimSeatId = null;
      offer.claimKind = null;
      acceptedText = 'Отклоняет заявку на показанную карту';
    } else {
      const claimant = context.seats.find((seat) => seat.id === offer.claimSeatId);
      if (!claimant || !isSeatOccupied(context.table, claimant)) throw invalid('offerId', 'Стул заявителя недоступен');
      const card = instanceOfId(context.tableId, offer.instanceId);
      const source = zoneOfId(context.tableId, card.zoneId);
      const sourceManifest = requireCardZoneContext(context.table, source.id).manifestZone;
      if (source.seatId !== offer.fromSeatId || sourceManifest.kind !== 'hand') {
        cardTableStore.replaceOffers(cardTableStore.getOffers().filter((entry) => entry.id !== offer.id));
        throw invalid('offerId', 'Карта уже не в руке');
      }
      const targetKind = offer.claimKind === 'play' ? 'battlefield' : 'hand';
      const mode = findMode(requireManifest(context.table, false).record.manifest, context.table.mode);
      const target = zonesOf(context.tableId).find((zone) => {
        if (zone.seatId !== claimant.id) return false;
        const manifestZone = mode?.zones.find((entry) => entry.code === zone.code);

        return manifestZone?.kind === targetKind;
      });
      if (!target) throw invalid('offerId', 'У заявителя нет целевой зоны');
      const targetManifest = requireCardZoneContext(context.table, target.id).manifestZone;
      const remaining = sortedInstances(instancesOfZone(source.id)).filter((entry) => entry.id !== card.id);
      applyPositions(remaining);
      const targetCards = sortedInstances(instancesOfZone(target.id));
      const desired = [...targetCards, card];
      card.zoneId = target.id;
      card.controllerSeatId = claimant.id;
      card.faceUp = targetManifest.kind === 'hand' ? false : offer.faceUp;
      card.rotated = false;
      applyPositions(desired);
      cardTableStore.replaceOffers(cardTableStore.getOffers().filter((entry) => entry.id !== offer.id));
      acceptedText = 'Подтверждает заявку на показанную карту';
    }
    bump(context.table);
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(chatId, context.table.id, acceptedText);

    return buildDetail(context.table.id, context.seat.id);
  },

  async cancelOffer(request: CardTableCancelOfferRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const offer = cardTableStore
      .getOffers()
      .find((entry) => entry.id === request.offerId && entry.tableId === context.tableId);
    if (!offer) throw notFound('Показ не найден');
    if (offer.fromSeatId !== context.seat.id) throw denied('offerId');
    cardTableStore.replaceOffers(cardTableStore.getOffers().filter((entry) => entry.id !== offer.id));
    bump(context.table);
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(chatId, context.table.id, 'Убирает показ карты');

    return buildDetail(context.table.id, context.seat.id);
  },

  async cancelOffers(request: CardTableCancelOffersRequest, _signal?: AbortSignal): Promise<CardTableDetail> {
    const context = requireCommandContext(request.id, request.expectedVersion, request.seatId ?? null);
    const owned = cardTableStore
      .getOffers()
      .filter((entry) => entry.tableId === context.tableId && entry.fromSeatId === context.seat.id);
    cardTableStore.replaceOffers(
      cardTableStore.getOffers().filter((entry) => !owned.some((offer) => offer.id === entry.id)),
    );
    bump(context.table);
    const chatId = ensureMockTableChat(context.table, seatsOf(context.table.id));
    appendMockTableLog(chatId, context.table.id, 'Завершает все показы');

    return buildDetail(context.table.id, context.seat.id);
  },
};
