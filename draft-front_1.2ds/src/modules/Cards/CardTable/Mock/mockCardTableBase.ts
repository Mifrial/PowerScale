import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { ManifestMode } from '@/modules/Cards/Card/Dto/ManifestMode';
import type { ManifestZone } from '@/modules/Cards/Card/Dto/ManifestZone';
import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import { cardSetStore } from '@/modules/Cards/CardSet/Mock/cardSetStore';
import { cardDeckStore } from '@/modules/Cards/CardDeck/Mock/cardDeckStore';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardInstance } from '@/modules/Cards/CardTable/Dto/CardInstance';
import type { CounterRow } from '@/modules/Cards/CardTable/Dto/CounterRow';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableInfo } from '@/modules/Cards/CardTable/Dto/CardTableInfo';
import type { CardTableOffer } from '@/modules/Cards/CardTable/Dto/CardTableOffer';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { CardTableSeatRecord } from '@/modules/Cards/CardTable/Dto/CardTableSeatRecord';
import type { CardTableSummary } from '@/modules/Cards/CardTable/Dto/CardTableSummary';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardTableZoneRecord } from '@/modules/Cards/CardTable/Dto/CardTableZoneRecord';
import type { TableSetup } from '@/modules/Cards/CardTable/Dto/TableSetup';
import type { TableSetupChoice } from '@/modules/Cards/CardTable/Dto/TableSetupChoice';
import type { TableSetupZoneChoice } from '@/modules/Cards/CardTable/Dto/TableSetupZoneChoice';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import { ensureMockTableChat } from '@/modules/Cards/CardTable/Mock/mockCardTableChat';

export { resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import type { CardTableRelation } from '@/modules/Cards/CardTable/Enum/CardTableRelation';

const MOCK_USER_ID = 1;
const MIN_SEATS = 2;
const MAX_SEATS = 6;
const NAME_MAX = 255;

function fail(code: string, message: string, details?: unknown): ActionFailure {
  return new ActionFailure(code, message, details);
}

function invalid(field: string, message: string): ActionFailure {
  return fail('CARD_INVALID', message, { field });
}

function denied(field?: string): ActionFailure {
  return fail('CARD_TABLE_DENIED', 'Доступ к столу запрещён', field ? { field } : undefined);
}

function notFound(message = 'Стол не найден'): ActionFailure {
  return fail('CARD_NOT_FOUND', message);
}

function nowUnix(): number {
  return Math.floor(Date.now() / 1000);
}

function requireTable(id: number): CardTableInfo {
  const table = cardTableStore.getTables().find((entry) => entry.id === id);
  if (!table) throw notFound();

  return table;
}

function seatsOf(tableId: number): CardTableSeatRecord[] {
  return cardTableStore
    .getSeats()
    .filter((seat) => seat.tableId === tableId)
    .sort((left, right) => left.position - right.position);
}

function zonesOf(tableId: number): CardTableZoneRecord[] {
  return cardTableStore.getZones().filter((zone) => zone.tableId === tableId);
}

function instancesOfZone(zoneId: number): CardInstance[] {
  return cardTableStore
    .getInstances()
    .filter((instance) => instance.zoneId === zoneId)
    .sort((left, right) => left.position - right.position || left.id - right.id);
}

function zoneOfId(tableId: number, zoneId: number): CardTableZoneRecord {
  const zone = zonesOf(tableId).find((entry) => entry.id === zoneId);
  if (!zone) throw notFound('Зона не найдена');

  return zone;
}

function instanceOfId(tableId: number, cardId: number): CardInstance {
  const instance = cardTableStore.getInstances().find((entry) => entry.id === cardId);
  if (!instance) throw notFound('Карта не найдена');
  const zone = zonesOf(tableId).find((entry) => entry.id === instance.zoneId);
  if (!zone) throw notFound('Карта не найдена');

  return instance;
}

function findMode(manifest: RuleSetManifest, code: string): ManifestMode | null {
  return manifest.modes.find((mode) => mode.code === code) ?? null;
}

function findZone(mode: ManifestMode | null, code: string): ManifestZone | null {
  return mode?.zones.find((zone) => zone.code === code) ?? null;
}

function zoneIsActive(zone: ManifestZone): boolean {
  return zone.active !== false;
}

function isSeatOccupied(table: CardTableInfo, seat: CardTableSeatRecord): boolean {
  return table.hotSeat || seat.userId !== null;
}

function hasOpenSeat(table: CardTableInfo, seats: CardTableSeatRecord[]): boolean {
  if (table.hotSeat) return false;

  return seats.some((seat) => seat.userId === null && seat.reservedUserId === null);
}

function getRelation(table: CardTableInfo, seats: CardTableSeatRecord[], userId: number): CardTableRelation | 'none' {
  if (table.hostId === userId) return 'host';
  if (table.hotSeat) return 'none';
  if (seats.some((seat) => seat.userId === userId)) return 'seat';
  if (table.status !== 'preparing') return 'none';
  if (seats.some((seat) => seat.reservedUserId === userId)) return 'reserved';
  if (hasOpenSeat(table, seats)) return 'open';

  return 'none';
}

function seatOfUser(seats: CardTableSeatRecord[], userId: number): CardTableSeatRecord | null {
  return seats.find((seat) => seat.userId === userId) ?? null;
}

function resolveActiveSeat(
  table: CardTableInfo,
  seats: CardTableSeatRecord[],
  requestedSeatId: number | null = null,
): { relation: CardTableRelation; seat: CardTableSeatRecord | null } {
  const relation = getRelation(table, seats, MOCK_USER_ID);
  if (relation === 'none') throw notFound();
  if (table.hotSeat) {
    if (requestedSeatId === null) {
      const seat = seats.find((entry) => entry.position === 1) ?? null;
      if (!seat) throw notFound('Стул не найден');

      return { relation, seat };
    }
    const seat = seats.find((entry) => entry.id === requestedSeatId) ?? null;
    if (!seat) throw notFound('Стул не найден');

    return { relation, seat };
  }
  const ownSeat = seatOfUser(seats, MOCK_USER_ID);
  if (requestedSeatId === null) return { relation, seat: ownSeat };
  const seat = seats.find((entry) => entry.id === requestedSeatId) ?? null;
  if (!seat) throw notFound('Стул не найден');
  if (!ownSeat || ownSeat.id !== seat.id) throw denied('seatId');

  return { relation, seat: ownSeat };
}

function assertControlledSeat(table: CardTableInfo, seats: CardTableSeatRecord[], seatId: number): CardTableSeatRecord {
  if (getRelation(table, seats, MOCK_USER_ID) === 'none') throw notFound();
  const seat = seats.find((entry) => entry.id === seatId) ?? null;
  if (!seat) throw notFound('Стул не найден');
  if (table.hotSeat) return seat;
  if (seat.userId !== MOCK_USER_ID) throw denied('seatId');

  return seat;
}

function requireManifest(table: CardTableInfo, activeOnly: boolean): { record: RuleSetRecord; mode: ManifestMode } {
  const record = rulesetStore.getByCode(table.ruleset);
  if (!record) throw notFound('Система правил не найдена');
  if (activeOnly && !record.active) throw invalid('ruleset', 'Система правил выключена');
  const mode = findMode(record.manifest, table.mode);
  if (!mode || (activeOnly && mode.active === false)) throw invalid('mode', 'Режим выключен или отсутствует');

  return { record, mode };
}

function assertVersion(table: CardTableInfo, expectedVersion: number): void {
  if (table.version !== expectedVersion) {
    throw fail('CARD_CONFLICT', 'Версия стола устарела', {
      expectedVersion,
      actualVersion: table.version,
    });
  }
}

function bump(table: CardTableInfo): void {
  table.version += 1;
  table.updatedAt = nowUnix();
}

function assertMember(table: CardTableInfo, seats: CardTableSeatRecord[]): CardTableRelation {
  const relation = getRelation(table, seats, MOCK_USER_ID);
  if (relation === 'none') throw notFound();

  return relation;
}

function assertHost(table: CardTableInfo): void {
  if (table.hostId !== MOCK_USER_ID) throw denied();
}

function sortedInstances(list: CardInstance[]): CardInstance[] {
  return [...list].sort((left, right) => left.position - right.position || left.id - right.id);
}

function insertInstance(list: CardInstance[], card: CardInstance, position: number): CardInstance[] {
  const without = list.filter((entry) => entry.id !== card.id);
  if (position < 0 || position > without.length) throw invalid('targetPosition', 'Некорректная позиция');

  return [...without.slice(0, position), card, ...without.slice(position)];
}

function applyPositions(list: CardInstance[]): void {
  list.forEach((card, index) => {
    card.position = index;
  });
}

function parseSeats(raw: unknown, hostId: number, hotSeat = false): { reservedUserId: number | null }[] {
  if (!Array.isArray(raw)) throw invalid('seats', 'Список стульев должен быть массивом');
  if (raw.length < MIN_SEATS || raw.length > MAX_SEATS) throw invalid('seats', 'Нужно от 2 до 6 стульев');
  const seen = new Set<number>();

  return raw.map((element, index) => {
    if (typeof element !== 'object' || element === null || Array.isArray(element)) {
      throw invalid('seats', 'Стул должен быть объектом');
    }

    const map = element as Record<string, unknown>;
    if (Object.keys(map).some((key) => key !== 'reservedUserId')) {
      throw invalid('seats', 'Некорректные ключи стула');
    }

    const reserved = map.reservedUserId ?? null;
    if (reserved === null) return { reservedUserId: null };
    if (typeof reserved !== 'number' || !Number.isInteger(reserved) || reserved < 1) {
      throw invalid(`seats.${index}.reservedUserId`, 'Некорректный резерв');
    }

    if (hotSeat) throw invalid(`seats.${index}.reservedUserId`, 'Хот-сит не поддерживает резервы');
    if (index === 0) throw invalid('seats', 'Стул хоста нельзя резервировать');
    if (reserved === hostId || seen.has(reserved)) {
      throw invalid(`seats.${index}.reservedUserId`, 'Резерв повторяется или совпадает с хостом');
    }

    seen.add(reserved);

    return { reservedUserId: reserved };
  });
}

function parseZonesRaw(raw: unknown): TableSetupZoneChoice[] {
  if (!Array.isArray(raw)) throw invalid('zones', 'Выборы зон должны быть списком');
  const seen = new Set<string>();

  return raw.map((element, index) => {
    if (typeof element !== 'object' || element === null || Array.isArray(element)) {
      throw invalid(`zones.${index}.zoneCode`, 'Элемент зоны должен быть объектом');
    }

    const map = element as Record<string, unknown>;
    const keys = Object.keys(map);
    if (keys.length !== 2 || !keys.includes('zoneCode') || !keys.includes('definitionIds')) {
      throw invalid(`zones.${index}.zoneCode`, 'Некорректные ключи зоны');
    }

    const zoneCode = map.zoneCode;
    if (typeof zoneCode !== 'string' || zoneCode.trim() === '') {
      throw invalid(`zones.${index}.zoneCode`, 'Некорректный код зоны');
    }

    if (seen.has(zoneCode)) throw invalid(`zones.${index}.zoneCode`, 'Зона указана дважды');
    seen.add(zoneCode);
    const ids = map.definitionIds;
    if (!Array.isArray(ids)) throw invalid(`zones.${index}.definitionIds`, 'definitionIds должен быть списком');
    const definitionIds = ids.map((definitionId) => {
      if (typeof definitionId !== 'number' || !Number.isInteger(definitionId) || definitionId < 1) {
        throw invalid(`zones.${index}.definitionIds`, 'Некорректный definitionId');
      }

      return definitionId;
    });

    return { zoneCode, definitionIds };
  });
}

function isManualZone(zone: ManifestZone | null, scope: 'seat' | 'table'): zone is ManifestZone {
  return zone !== null && zoneIsActive(zone) && zone.scope === scope && zone.starting.source === 'manual';
}

function validateManualDefinitions(
  table: CardTableInfo,
  manifest: RuleSetManifest,
  definitionIds: number[],
  field: string,
): void {
  const types = new Map(manifest.types.map((type) => [type.code, type]));
  definitionIds.forEach((definitionId) => {
    const definition = cardSetStore.getDefinitionById(definitionId);
    if (!definition || !definition.active) throw invalid(field, 'Карта выключена или не найдена');
    const set = cardSetStore.getSetById(definition.setId);
    if (!set || !set.active || set.ruleset !== table.ruleset) {
      throw invalid(field, 'Набор выключен или из другой системы');
    }

    if (definition.form === 'typed') {
      definition.types.forEach((typeCode) => {
        const type = types.get(typeCode);
        if (!type || type.active === false) throw invalid(field, 'Тип карты выключен или отсутствует');
      });
    }
  });
}

function validateManualChoices(
  table: CardTableInfo,
  manifest: RuleSetManifest,
  mode: ManifestMode,
  scope: 'seat' | 'table',
  zones: TableSetupZoneChoice[],
): void {
  const provided = new Set<string>();
  zones.forEach((choice, index) => {
    const zone = findZone(mode, choice.zoneCode);
    if (!isManualZone(zone, scope)) throw invalid(`zones.${index}.zoneCode`, 'Зона не является ручной для области');
    provided.add(choice.zoneCode);
    const count = choice.definitionIds.length;
    if (count < (zone.starting.min ?? 0) || count > (zone.starting.max ?? 0)) {
      throw invalid(`zones.${index}.definitionIds`, 'Некорректное число карт в зоне');
    }

    validateManualDefinitions(table, manifest, choice.definitionIds, `zones.${index}.definitionIds`);
  });

  mode.zones.forEach((zone) => {
    if (!isManualZone(zone, scope) || provided.has(zone.code)) return;
    if ((zone.starting.min ?? 0) > 0) {
      throw invalid(`zones.${scope}.${zone.code}`, 'Обязательная ручная зона не заполнена');
    }
  });
}

function validateStoredSetup(
  table: CardTableInfo,
  manifest: RuleSetManifest,
  mode: ManifestMode,
  seats: CardTableSeatRecord[],
): void {
  const choices = cardTableStore.getSetupChoices().filter((choice) => choice.tableId === table.id);
  const seatMap = new Map(seats.map((seat) => [seat.id, seat]));
  const grouped = new Map<string, TableSetupChoice[]>();
  choices.forEach((choice) => {
    const scope = choice.scopeKey.startsWith('seat:') ? 'seat' : 'table';
    const field = `zones.${scope}.${choice.zoneCode}`;
    const zone = findZone(mode, choice.zoneCode);
    if (!isManualZone(zone, scope) || zone.scope !== scope) throw invalid(field, 'Устаревшая строка сетапа');
    if (scope === 'table') {
      if (choice.scopeKey !== 'table' || choice.seatId !== null) throw invalid(field, 'Некорректная область сетапа');
    } else {
      const seat = choice.seatId === null ? null : seatMap.get(choice.seatId);
      if (!seat || !isSeatOccupied(table, seat) || choice.scopeKey !== `seat:${seat.id}`) {
        throw invalid(field, 'Сетап ссылается на неактивный стул');
      }
    }

    const key = `${choice.scopeKey}|${choice.zoneCode}`;

    const existing = grouped.get(key) ?? [];
    existing.push(choice);
    grouped.set(key, existing);
  });

  const checkZone = (zone: ManifestZone, scope: 'seat' | 'table', key: string): void => {
    const rows = (grouped.get(key) ?? []).sort((left, right) => left.position - right.position);
    const ids = rows.map((row) => row.definitionId);
    const field = `zones.${scope}.${zone.code}`;
    if (ids.length < (zone.starting.min ?? 0) || ids.length > (zone.starting.max ?? 0)) {
      throw invalid(field, 'Нарушены лимиты ручной зоны');
    }

    validateManualDefinitions(table, manifest, ids, field);
  };

  mode.zones.forEach((zone) => {
    if (!isManualZone(zone, 'table')) return;
    checkZone(zone, 'table', `table|${zone.code}`);
  });
  seats.forEach((seat) => {
    if (!isSeatOccupied(table, seat)) return;
    mode.zones.forEach((zone) => {
      if (!isManualZone(zone, 'seat')) return;
      checkZone(zone, 'seat', `seat:${seat.id}|${zone.code}`);
    });
  });
}

function deckPlan(mode: ManifestMode): {
  hasSource: boolean;
  deckZone: ManifestZone | null;
  drawZones: ManifestZone[];
} {
  const activeSeatZones = mode.zones.filter((zone) => zoneIsActive(zone) && zone.scope === 'seat');
  const sourceZones = activeSeatZones.filter((zone) => zone.starting.source === 'seatDeck');
  const drawZones = activeSeatZones.filter((zone) => zone.starting.source === 'drawFromDeck');
  const validDecks = sourceZones.filter((zone) => zone.kind === 'deck');

  return {
    hasSource: sourceZones.length > 0 || drawZones.length > 0,
    deckZone: validDecks.length === 1 ? (validDecks[0] ?? null) : null,
    drawZones,
  };
}

function validateDeck(table: CardTableInfo, deckId: number): void {
  const deck = cardDeckStore.getDecks().find((entry) => entry.id === deckId);
  if (!deck) throw notFound('Колода не найдена');
  if (!deck.active) throw invalid('deckId', 'Колода выключена');
  if (deck.ruleset !== table.ruleset || deck.mode !== table.mode) {
    throw invalid('deckId', 'Тип колоды не совпадает с типом стола');
  }
  const record = rulesetStore.getByCode(table.ruleset);
  const mode = record ? findMode(record.manifest, table.mode) : null;
  const deckConfig = mode?.deck ?? null;
  if (!deckConfig) return;
  const deckEntries = cardDeckStore.getEntries().filter((entry) => entry.deckId === deck.id);
  const totals = new Map<string, number>();
  for (const entry of deckEntries) {
    const definition = cardSetStore.getDefinitionById(entry.definitionId);
    const set = definition ? cardSetStore.getSetById(definition.setId) : undefined;
    if (!definition || !definition.active || !set || !set.active || definition.deckable === false) {
      throw invalid('deckId', 'В колоде есть недоступная карта');
    }
    if (!entry.sectionCode) throw invalid('deckId', 'Черновик колоды не заполнен');
    totals.set(entry.sectionCode, (totals.get(entry.sectionCode) ?? 0) + entry.count);
  }
  for (const section of deckConfig.sections) {
    const total = totals.get(section.code) ?? 0;
    if (total < section.min || total > section.max) {
      throw invalid('deckId', 'Черновик колоды не может быть подан на игру');
    }
  }
}

function deckDefinitionIds(deckId: number): number[] {
  const ids: number[] = [];
  cardDeckStore
    .getEntries()
    .filter((entry) => entry.deckId === deckId)
    .forEach((entry) => {
      for (let index = 0; index < entry.count; index += 1) ids.push(entry.definitionId);
    });

  return ids;
}

function deckDefinitionIdsForZone(deckId: number, mode: ManifestMode, deckZoneCode: string | null): number[] {
  if (!mode.deck) return deckDefinitionIds(deckId);
  if (deckZoneCode === null) return [];
  const codes = new Set(
    mode.deck.sections.filter((section) => section.targetZone === deckZoneCode).map((section) => section.code),
  );
  const ids: number[] = [];
  cardDeckStore
    .getEntries()
    .filter((entry) => entry.deckId === deckId && entry.sectionCode && codes.has(entry.sectionCode))
    .forEach((entry) => {
      for (let index = 0; index < entry.count; index += 1) ids.push(entry.definitionId);
    });

  return ids;
}

function shuffleList<T>(items: T[]): T[] {
  const copy = [...items];
  for (let index = copy.length - 1; index > 0; index -= 1) {
    const other = Math.floor(Math.random() * (index + 1));
    const current = copy[index] as T;
    copy[index] = copy[other] as T;
    copy[other] = current;
  }

  return copy;
}

function buildSetup(table: CardTableInfo, manifest: RuleSetManifest, mySeatId: number | null): TableSetup {
  const mode = findMode(manifest, table.mode);
  const choices = cardTableStore.getSetupChoices().filter((choice) => choice.tableId === table.id);
  const zoneChoices = (seatId: number | null): TableSetupZoneChoice[] => {
    const result: TableSetupZoneChoice[] = [];
    const scopeKey = seatId === null ? 'table' : `seat:${seatId}`;
    if (mode) {
      mode.zones.forEach((zone) => {
        if (!isManualZone(zone, seatId === null ? 'table' : 'seat')) return;
        if (seatId !== null && seatId !== mySeatId && zone.visibility === 'private') return;
        const rows = choices
          .filter((row) => row.seatId === seatId && row.scopeKey === scopeKey && row.zoneCode === zone.code)
          .sort((left, right) => left.position - right.position);
        if (rows.length > 0) {
          result.push({ zoneCode: zone.code, definitionIds: rows.map((row) => row.definitionId) });
        }
      });
    }

    return result;
  };

  return {
    seats: seatsOf(table.id).map((seat) => ({
      seatId: seat.id,
      deckId: seat.deckId,
      zones: zoneChoices(seat.id),
    })),
    tableZones: zoneChoices(null),
  };
}

function counterList(tableId: number, targetType: 'card' | 'seat' | 'zone' | 'table', targetId: number) {
  return cardTableStore
    .getCounterRows()
    .filter((row) => row.tableId === tableId && row.targetType === targetType && row.targetId === targetId)
    .map((row) => ({ type: row.type, count: row.count }))
    .sort((left, right) => left.type.localeCompare(right.type));
}

function overrideList(instanceId: number) {
  return cardTableStore
    .getOverrideRows()
    .filter((row) => row.instanceId === instanceId)
    .map((row) => ({ field: row.field, value: row.value, until: row.until }))
    .sort((left, right) => left.field.localeCompare(right.field));
}

function linkViews(tableId: number, visibleIds: Set<number>) {
  return cardTableStore
    .getLinks()
    .filter(
      (link) =>
        link.tableId === tableId && visibleIds.has(link.parentInstanceId) && visibleIds.has(link.childInstanceId),
    )
    .sort(
      (left, right) =>
        left.parentInstanceId - right.parentInstanceId ||
        left.kind.localeCompare(right.kind) ||
        left.position - right.position ||
        left.id - right.id,
    )
    .map((link) => ({
      id: link.id,
      parentInstanceId: link.parentInstanceId,
      childInstanceId: link.childInstanceId,
      kind: link.kind,
      position: link.position,
    }));
}

async function viewForDefinition(definitionId: number): Promise<CardDefinition> {
  const definition = cardSetStore.getDefinitionById(definitionId);
  if (!definition) throw invalid('cardId', 'Определение карты не найдено');

  return cardSetStore.createDefinitionView(definition);
}

async function buildZones(table: CardTableInfo, mySeatId: number | null): Promise<CardTableZone[]> {
  const record = rulesetStore.getByCode(table.ruleset);
  if (!record) throw notFound('Система правил не найдена');
  const mode = findMode(record.manifest, table.mode);
  const order = new Map<string, number>();
  if (mode) mode.zones.forEach((zone, index) => order.set(zone.code, index));
  const zones = [...zonesOf(table.id)].sort((left, right) => {
    const leftOrder = order.get(left.code) ?? Number.MAX_SAFE_INTEGER;
    const rightOrder = order.get(right.code) ?? Number.MAX_SAFE_INTEGER;

    return (
      leftOrder - rightOrder ||
      left.code.localeCompare(right.code) ||
      (left.seatId ?? 0) - (right.seatId ?? 0) ||
      left.id - right.id
    );
  });
  const result: CardTableZone[] = [];
  for (const zone of zones) {
    const manifestZone = findZone(mode, zone.code);
    const scope = manifestZone?.scope ?? (zone.seatId === null ? 'table' : 'seat');
    const kind = manifestZone?.kind ?? 'storage';
    const visibility = manifestZone?.visibility ?? 'private';
    const cards = instancesOfZone(zone.id);
    const publicFace = (manifestZone?.publicFace ?? false) || kind === 'graveyard' || kind === 'exile';
    const privateZone =
      zone.seatId !== null && zone.seatId !== mySeatId && (kind === 'hand' || visibility === 'private');
    const views: CardInstanceView[] = [];
    if (!privateZone) {
      for (const card of cards) {
        const hidden = !publicFace && !card.faceUp && (mySeatId === null || card.controllerSeatId !== mySeatId);
        const definition = hidden || card.definitionId === null ? null : await viewForDefinition(card.definitionId);
        views.push({
          ...card,
          hidden,
          sourceInstanceId: hidden ? null : card.sourceInstanceId,
          definitionId: hidden ? null : card.definitionId,
          definition,
          counters: hidden ? [] : counterList(table.id, 'card', card.id),
          overrides: hidden ? [] : overrideList(card.id),
        });
      }
    }

    result.push({
      id: zone.id,
      seatId: zone.seatId,
      code: zone.code,
      title: manifestZone?.title ?? zone.code,
      scope,
      kind,
      visibility,
      ownerOnly: manifestZone?.ownerOnly ?? true,
      active: manifestZone ? manifestZone.active !== false : false,
      publicFace,
      position: zone.position,
      count: cards.length,
      hidden: privateZone,
      counters: privateZone ? [] : counterList(table.id, 'zone', zone.id),
      cards: views,
    });
  }

  return result;
}

async function buildOffers(table: CardTableInfo, mySeatId: number | null): Promise<CardTableOffer[]> {
  if (mySeatId === null) return [];
  const { record } = requireManifest(table, false);
  const mode = findMode(record.manifest, table.mode);
  const result: CardTableOffer[] = [];
  for (const offer of cardTableStore.getOffers().filter((row) => row.tableId === table.id)) {
    const card = cardTableStore.getInstances().find((instance) => instance.id === offer.instanceId);
    if (!card) continue;
    const zone = zonesOf(table.id).find((entry) => entry.id === card.zoneId);
    if (!zone || zone.seatId !== offer.fromSeatId) continue;
    const manifestZone = findZone(mode, zone.code);
    if (manifestZone?.kind !== 'hand') continue;
    const isOwner = offer.fromSeatId === mySeatId;
    const isTarget = offer.targetSeatId === null ? !isOwner : offer.targetSeatId === mySeatId;
    if (!isOwner && !isTarget) continue;
    const visibleFace = isOwner || offer.faceUp;
    const definition = visibleFace && card.definitionId !== null ? await viewForDefinition(card.definitionId) : null;
    result.push({
      id: offer.id,
      fromSeatId: offer.fromSeatId,
      targetSeatId: offer.targetSeatId,
      faceUp: offer.faceUp,
      mine: isOwner,
      card: visibleFace
        ? {
            ...card,
            hidden: false,
            sourceInstanceId: card.sourceInstanceId,
            definitionId: card.definitionId,
            definition,
            counters: counterList(table.id, 'card', card.id),
            overrides: overrideList(card.id),
          }
        : null,
      claim:
        offer.claimSeatId !== null && offer.claimKind !== null && (isOwner || offer.claimSeatId === mySeatId)
          ? { seatId: offer.claimSeatId, kind: offer.claimKind }
          : null,
      claimPending: offer.claimSeatId !== null,
    });
  }

  return result;
}

async function buildDetail(tableId: number, requestedSeatId: number | null = null): Promise<CardTableDetail> {
  const table = requireTable(tableId);
  const seats = seatsOf(tableId);
  const resolution = resolveActiveSeat(table, seats, requestedSeatId);
  const relation = resolution.relation;
  const participant = relation === 'host' || relation === 'seat';
  if (participant) ensureMockTableChat(table, seats);
  const { record } = requireManifest(table, false);
  const mySeatId = participant && resolution.seat ? resolution.seat.id : null;
  const preparing = table.status === 'preparing';
  const open = relation === 'open';
  const visibleChatId = participant ? table.chatId : null;
  const zones = preparing ? [] : await buildZones(table, mySeatId);
  const handCounts = new Map<number, number>();
  zones.forEach((zone) => {
    if (zone.seatId !== null && zone.kind === 'hand') handCounts.set(zone.seatId, zone.count);
  });
  const seatViews: CardTableSeat[] = seats.map((seat) => ({
    id: seat.id,
    position: seat.position,
    turnOrder: seat.turnOrder ?? null,
    userId: table.hotSeat ? table.hostId : seat.userId,
    reservedUserId: table.hotSeat ? null : seat.reservedUserId,
    deckId: seat.deckId,
    isHost: table.hotSeat ? seat.position === 1 : seat.userId === table.hostId,
    handCount: preparing ? 0 : (handCounts.get(seat.id) ?? 0),
    counters: preparing ? [] : counterList(tableId, 'seat', seat.id),
  }));
  const visibleIds = new Set<number>();
  zones.forEach((zone) => {
    if (zone.hidden) return;
    zone.cards.forEach((card) => {
      if (!card.hidden) visibleIds.add(card.id);
    });
  });

  return structuredClone({
    table: { ...table, chatId: visibleChatId, counters: preparing ? [] : counterList(tableId, 'table', tableId) },
    manifest: record.manifest,
    seats: seatViews,
    setup: preparing && !open ? buildSetup(table, record.manifest, mySeatId) : null,
    mySeatId,
    access: relation,
    zones,
    links: preparing ? [] : linkViews(tableId, visibleIds),
    offers: preparing ? [] : await buildOffers(table, mySeatId),
  });
}

function summaryFor(table: CardTableInfo, seats: CardTableSeatRecord[]): CardTableSummary | null {
  const relation = getRelation(table, seats, MOCK_USER_ID);
  if (relation === 'none') return null;
  const mySeat = table.hotSeat
    ? relation === 'host'
      ? (seats.find((seat) => seat.position === 1) ?? null)
      : null
    : relation === 'host' || relation === 'seat'
      ? seatOfUser(seats, MOCK_USER_ID)
      : null;

  return {
    id: table.id,
    hostId: table.hostId,
    ruleset: table.ruleset,
    mode: table.mode,
    hotSeat: table.hotSeat,
    name: table.name,
    status: table.status,
    version: table.version,
    seatCount: seats.length,
    occupiedSeatCount: seats.filter((seat) => isSeatOccupied(table, seat)).length,
    freeSeatCount: seats.filter((seat) => !isSeatOccupied(table, seat) && seat.reservedUserId === null).length,
    mySeatId: mySeat?.id ?? null,
    relation,
    createdAt: table.createdAt,
    updatedAt: table.updatedAt,
  };
}

function requireCardZoneContext(
  table: CardTableInfo,
  zoneId: number,
): {
  zone: CardTableZoneRecord;
  manifestZone: ManifestZone;
} {
  const zone = zoneOfId(table.id, zoneId);
  const { record } = requireManifest(table, false);
  const mode = findMode(record.manifest, table.mode);
  const manifestZone = findZone(mode, zone.code);
  if (!manifestZone) throw invalid('zoneId', 'Зона отсутствует в манифесте');

  return { zone, manifestZone };
}

function canUseZone(zone: ManifestZone, record: CardTableZoneRecord, seat: CardTableSeatRecord): boolean {
  if (zone.scope === 'table' || record.seatId === null) return !zone.ownerOnly;

  return record.seatId === seat.id;
}

function canActOnCard(
  card: CardInstance,
  zone: ManifestZone,
  record: CardTableZoneRecord,
  seat: CardTableSeatRecord,
): boolean {
  if (!canUseZone(zone, record, seat)) return false;

  return card.faceUp || card.controllerSeatId === seat.id;
}

function clearSetup(tableId: number): void {
  cardTableStore.replaceSetupChoices(cardTableStore.getSetupChoices().filter((row) => row.tableId !== tableId));
}

function createInstance(
  zoneId: number,
  definitionId: number,
  ownerSeatId: number | null,
  faceUp: boolean,
  position: number,
): CardInstance {
  return {
    id: cardTableStore.nextInstanceId(),
    zoneId,
    definitionId,
    sourceInstanceId: null,
    ownerSeatId,
    controllerSeatId: ownerSeatId,
    faceUp,
    rotated: false,
    isToken: false,
    position,
  };
}

function assertOccupiedCardsForDeal(cards: CardInstance[]): CardInstance {
  const top = sortedInstances(cards)[0];
  if (!top) throw invalid('deckZoneId', 'Колода пуста');

  return top;
}

function assertTargetHand(
  table: CardTableInfo,
  zone: CardTableZoneRecord,
  manifestZone: ManifestZone,
  seat: CardTableSeatRecord,
  seats: CardTableSeatRecord[],
): number {
  const targetSeatId = zone.seatId;
  if (
    targetSeatId === null ||
    targetSeatId === seat.id ||
    manifestZone.scope !== 'seat' ||
    manifestZone.kind !== 'hand'
  ) {
    throw invalid('targetZoneId', 'Целевая рука недопустима');
  }

  const targetSeat = seats.find((entry) => entry.id === targetSeatId);
  if (!targetSeat || !isSeatOccupied(table, targetSeat)) throw invalid('targetZoneId', 'Целевой стул не занят');

  return targetSeatId;
}

function assertOwnHand(zone: CardTableZoneRecord, manifestZone: ManifestZone, seat: CardTableSeatRecord): void {
  if (zone.seatId !== seat.id || manifestZone.scope !== 'seat' || manifestZone.kind !== 'hand') {
    throw denied('cardId');
  }
}

function moveToHand(
  table: CardTableInfo,
  card: CardInstance,
  targetZone: CardTableZoneRecord,
  targetSeatId: number,
  remainingSource: CardInstance[],
  sourceZone?: CardTableZoneRecord,
): void {
  const targetCards = sortedInstances(instancesOfZone(targetZone.id));
  const desired = [...targetCards, card];
  applyPositions(remainingSource);
  if (sourceZone && sourceZone.id === targetZone.id) return;
  desired.forEach((entry, index) => {
    entry.position = index;
  });
  card.zoneId = targetZone.id;
  card.controllerSeatId = targetSeatId;
  card.faceUp = false;
  card.rotated = false;
}

function applyCardStateToZone(card: CardInstance, targetZone: CardTableZoneRecord, manifestZone: ManifestZone): void {
  if (targetZone.seatId !== null) {
    card.controllerSeatId = targetZone.seatId;
    if (manifestZone.kind === 'hand') {
      card.faceUp = false;
      card.rotated = false;
    }

    return;
  }

  if (manifestZone.kind === 'deck') {
    card.faceUp = false;
    card.controllerSeatId = null;
  }
}

function validateStart(
  table: CardTableInfo,
  manifest: RuleSetManifest,
  mode: ManifestMode,
  seats: CardTableSeatRecord[],
): void {
  if (seats.length < MIN_SEATS || seats.length > MAX_SEATS) throw invalid('seats', 'Нужно от 2 до 6 стульев');
  const hostSeat = seats.find((seat) => seat.position === 1);
  if (!hostSeat || hostSeat.userId !== table.hostId) throw invalid('seats', 'Хост должен занимать стул 1');
  if (table.hotSeat) {
    if (seats.some((seat) => seat.reservedUserId !== null)) {
      throw invalid('reserved', 'Хот-сит не поддерживает резервы');
    }
    if (seats.some((seat) => seat.position !== 1 && seat.userId !== null)) {
      throw invalid('seats', 'Некорректный стул хот-сит-стола');
    }
  } else if (seats.some((seat) => seat.reservedUserId !== null && seat.userId !== seat.reservedUserId)) {
    throw invalid('reserved', 'Не все резервированные стулья заняты');
  }

  if (seats.filter((seat) => isSeatOccupied(table, seat)).length < 2) {
    throw invalid('seats', 'Нужно минимум два занятых стула');
  }

  const plan = deckPlan(mode);
  if (plan.hasSource) {
    if (!plan.deckZone) throw invalid('mode', 'Нет единственной колоды-источника');
  }
  if (plan.hasSource || mode.deck) {
    seats.forEach((seat) => {
      if (!isSeatOccupied(table, seat)) return;
      if (seat.deckId === null) throw invalid('deckId', 'Нужна дека стула');
      validateDeck(table, seat.deckId);
    });
  }

  validateStoredSetup(table, manifest, mode, seats);
  if (plan.hasSource) {
    const drawTotal = plan.drawZones.reduce((sum, zone) => sum + (zone.starting.count ?? 0), 0);
    seats.forEach((seat) => {
      if (!isSeatOccupied(table, seat) || seat.deckId === null) return;
      const ids = deckDefinitionIdsForZone(seat.deckId, mode, plan.deckZone?.code ?? null);
      if (ids.length < drawTotal) throw invalid('deck', 'В колоде недостаточно карт');
    });
  }
}

function materializeStart(
  table: CardTableInfo,
  manifest: RuleSetManifest,
  mode: ManifestMode,
  seats: CardTableSeatRecord[],
): void {
  const occupied = seats.filter((seat) => isSeatOccupied(table, seat));
  const zoneRecords: CardTableZoneRecord[] = [];
  const zoneIds = new Map<string, number>();
  const manifestZones = new Map<string, ManifestZone>();
  mode.zones.forEach((zone, index) => {
    if (!zoneIsActive(zone)) return;
    manifestZones.set(zone.code, zone);
    if (zone.scope === 'table') {
      const id = cardTableStore.nextZoneId();
      zoneRecords.push({ id, tableId: table.id, seatId: null, scopeKey: 'table', code: zone.code, position: index });
      zoneIds.set(`table|${zone.code}`, id);

      return;
    }

    occupied.forEach((seat) => {
      const id = cardTableStore.nextZoneId();
      const scopeKey = `seat:${seat.id}`;
      zoneRecords.push({ id, tableId: table.id, seatId: seat.id, scopeKey, code: zone.code, position: index });
      zoneIds.set(`${scopeKey}|${zone.code}`, id);
    });
  });

  const newInstances: CardInstance[] = [];
  const newCounters: CounterRow[] = [];
  const nextPositions = new Map<number, number>();
  const nextPosition = (zoneId: number): number => {
    const position = nextPositions.get(zoneId) ?? 0;
    nextPositions.set(zoneId, position + 1);

    return position;
  };
  const queueCard = (
    zoneId: number,
    definitionId: number,
    ownerSeatId: number | null,
    faceUp: boolean,
    applyCounters: boolean,
  ): void => {
    const instance = createInstance(zoneId, definitionId, ownerSeatId, faceUp, nextPosition(zoneId));
    newInstances.push(instance);
    if (!applyCounters) return;
    const definition = cardSetStore.getDefinitionById(definitionId);
    if (!definition) return;
    for (const counter of definition.startingCounters ?? []) {
      newCounters.push({
        tableId: table.id,
        targetType: 'card',
        targetId: instance.id,
        type: counter.type,
        count: counter.count,
      });
    }
  };
  const queueWithBundle = (
    zoneId: number,
    manifestZone: ManifestZone,
    definitionId: number,
    ownerSeatId: number | null,
    faceUp: boolean,
  ): void => {
    const startingZone = manifestZone.kind !== 'deck' && manifestZone.kind !== 'hand';
    queueCard(zoneId, definitionId, ownerSeatId, faceUp, startingZone);
    if (!startingZone) return;
    const host = cardSetStore.getDefinitionById(definitionId);
    if (!host) throw invalid('startingCards', 'Определение карты не найдено');
    for (const entry of host.startingCards ?? []) {
      const child = cardSetStore.getDefinitionById(entry.definitionId);
      const childSet = child ? cardSetStore.getSetById(child.setId) : undefined;
      if (!child || !child.active || !childSet || !childSet.active) {
        throw invalid('startingCards', 'Стартовая карта комплекта недоступна');
      }
      for (let index = 0; index < entry.count; index += 1) {
        queueCard(zoneId, entry.definitionId, ownerSeatId, faceUp, true);
      }
    }
  };

  const plan = deckPlan(mode);
  occupied.forEach((seat) => {
    if (seat.deckId !== null && plan.deckZone) {
      const deckZoneId = zoneIds.get(`seat:${seat.id}|${plan.deckZone.code}`);
      if (!deckZoneId) throw invalid('mode', 'Зона колоды не создана');
      let definitions = deckDefinitionIdsForZone(seat.deckId, mode, plan.deckZone.code);
      if (plan.deckZone.starting.shuffle === true) definitions = shuffleList(definitions);
      const remaining = [...definitions];
      plan.drawZones.forEach((drawZone) => {
        const targetId = zoneIds.get(`seat:${seat.id}|${drawZone.code}`);
        if (!targetId) throw invalid('mode', 'Зона добора не создана');
        const count = drawZone.starting.count ?? 0;
        for (let index = 0; index < count; index += 1) {
          const definitionId = remaining.shift();
          if (definitionId === undefined) throw invalid('deck', 'В колоде недостаточно карт');
          queueCard(targetId, definitionId, seat.id, false, false);
        }
      });
      remaining.forEach((definitionId) => {
        queueCard(deckZoneId, definitionId, seat.id, false, false);
      });
    }

    if (mode.deck) {
      const entries =
        seat.deckId === null ? [] : cardDeckStore.getEntries().filter((entry) => entry.deckId === seat.deckId);
      for (const section of mode.deck.sections) {
        if (plan.deckZone && section.targetZone === plan.deckZone.code) continue;
        const sectionEntries = entries.filter((entry) => entry.sectionCode === section.code);
        let ids: number[] = [];
        for (const entry of sectionEntries) {
          for (let index = 0; index < entry.count; index += 1) ids.push(entry.definitionId);
        }
        if (section.shuffle) ids = shuffleList(ids);
        const zoneId = zoneIds.get(`seat:${seat.id}|${section.targetZone}`);
        const manifestZone = manifestZones.get(section.targetZone);
        if (!zoneId || !manifestZone) throw invalid('mode', 'Зона секции колоды не создана');
        const faceUp = section.faceUp ?? (manifestZone.kind !== 'deck' && manifestZone.kind !== 'hand');
        ids.forEach((definitionId) => queueWithBundle(zoneId, manifestZone, definitionId, seat.id, faceUp));
      }
    }

    mode.zones.forEach((zone) => {
      if (!isManualZone(zone, 'seat')) return;
      const zoneId = zoneIds.get(`seat:${seat.id}|${zone.code}`);
      if (!zoneId) return;
      const rows = cardTableStore
        .getSetupChoices()
        .filter((row) => row.tableId === table.id && row.seatId === seat.id && row.zoneCode === zone.code)
        .sort((left, right) => left.position - right.position);
      const faceUp = zone.kind !== 'deck' && zone.kind !== 'hand';
      rows.forEach((row) => queueWithBundle(zoneId, zone, row.definitionId, seat.id, faceUp));
    });
  });

  mode.zones.forEach((zone) => {
    if (!isManualZone(zone, 'table')) return;
    const zoneId = zoneIds.get(`table|${zone.code}`);
    if (!zoneId) return;
    const rows = cardTableStore
      .getSetupChoices()
      .filter((row) => row.tableId === table.id && row.seatId === null && row.zoneCode === zone.code)
      .sort((left, right) => left.position - right.position);
    const faceUp = zone.kind !== 'deck' && zone.kind !== 'hand';
    rows.forEach((row) => queueWithBundle(zoneId, zone, row.definitionId, null, faceUp));
  });

  cardTableStore.replaceZones([...cardTableStore.getZones(), ...zoneRecords]);
  cardTableStore.replaceInstances([...cardTableStore.getInstances(), ...newInstances]);
  cardTableStore.replaceCounterRows([...cardTableStore.getCounterRows(), ...newCounters]);
  clearSetup(table.id);
}

function requireCommandContext(
  tableId: number,
  expectedVersion: number,
  requestedSeatId: number | null = null,
): {
  table: CardTableInfo;
  seats: CardTableSeatRecord[];
  seat: CardTableSeatRecord;
  tableId: number;
  expectedVersion: number;
} {
  const table = requireTable(tableId);
  const seats = seatsOf(tableId);
  if (getRelation(table, seats, MOCK_USER_ID) === 'none') throw notFound();
  const resolution = resolveActiveSeat(table, seats, requestedSeatId);
  if (!resolution.seat) throw denied();
  if (table.status !== 'running') throw invalid('status', 'Статус стола не допускает команду');
  assertVersion(table, expectedVersion);

  return { table, seats, seat: resolution.seat, tableId, expectedVersion };
}

function pushSetupRows(tableId: number, seatId: number | null, scopeKey: string, zones: TableSetupZoneChoice[]): void {
  const rows: TableSetupChoice[] = [];
  zones.forEach((zone) => {
    zone.definitionIds.forEach((definitionId, position) => {
      rows.push({ tableId, seatId, scopeKey, zoneCode: zone.zoneCode, definitionId, position });
    });
  });
  cardTableStore.replaceSetupChoices([
    ...cardTableStore.getSetupChoices().filter((row) => row.tableId !== tableId || row.scopeKey !== scopeKey),
    ...rows,
  ]);
}

export const mockCardTableBase = {
  MOCK_USER_ID,
  MIN_SEATS,
  MAX_SEATS,
  NAME_MAX,
  fail,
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
  findZone,
  zoneIsActive,
  isSeatOccupied,
  hasOpenSeat,
  getRelation,
  resolveActiveSeat,
  assertControlledSeat,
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
  isManualZone,
  validateManualDefinitions,
  validateManualChoices,
  validateStoredSetup,
  deckPlan,
  validateDeck,
  deckDefinitionIds,
  shuffleList,
  buildSetup,
  viewForDefinition,
  buildZones,
  buildDetail,
  counterList,
  overrideList,
  linkViews,
  summaryFor,
  requireCardZoneContext,
  canUseZone,
  canActOnCard,
  clearSetup,
  createInstance,
  assertOccupiedCardsForDeal,
  assertTargetHand,
  assertOwnHand,
  moveToHand,
  applyCardStateToZone,
  validateStart,
  materializeStart,
  requireCommandContext,
  pushSetupRows,
};
