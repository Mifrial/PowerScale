import type { CardInstance } from '@/modules/Cards/CardTable/Dto/CardInstance';
import type { CardTableSeatRecord } from '@/modules/Cards/CardTable/Dto/CardTableSeatRecord';
import type { CardTableZoneRecord } from '@/modules/Cards/CardTable/Dto/CardTableZoneRecord';
import type { CardTableInfo } from '@/modules/Cards/CardTable/Dto/CardTableInfo';
import type { TableSetupChoice } from '@/modules/Cards/CardTable/Dto/TableSetupChoice';
import type { CounterRow } from '@/modules/Cards/CardTable/Dto/CounterRow';
import type { OverrideRow } from '@/modules/Cards/CardTable/Dto/OverrideRow';
import type { LinkRow } from '@/modules/Cards/CardTable/Dto/LinkRow';
import { cardTableFixtures } from '@/modules/Cards/CardTable/Mock/cardTableFixtures';

export interface CardTableOfferRow {
  id: number;
  tableId: number;
  instanceId: number;
  fromSeatId: number;
  targetSeatId: number | null;
  faceUp: boolean;
  claimSeatId: number | null;
  claimKind: 'take' | 'play' | null;
}

let tables: CardTableInfo[] = [];
let seats: CardTableSeatRecord[] = [];
let zones: CardTableZoneRecord[] = [];
let instances: CardInstance[] = [];
let setupChoices: TableSetupChoice[] = [];
let counterRows: CounterRow[] = [];
let overrideRows: OverrideRow[] = [];
let links: LinkRow[] = [];
let offers: CardTableOfferRow[] = [];
let nextTableId = 1;
let nextSeatId = 1;
let nextZoneId = 1;
let nextInstanceId = 1;
let nextCounterId = 1;
let nextLinkId = 1;
let nextOfferId = 1;
const resetHooks: (() => void)[] = [];

function resetState(): void {
  tables = structuredClone(cardTableFixtures.tables);
  seats = structuredClone(cardTableFixtures.seats).map((seat, index) => ({
    id: seat.id,
    tableId: index < 2 ? 1 : 2,
    position: seat.position,
    userId: seat.userId,
    reservedUserId: seat.reservedUserId,
    deckId: seat.deckId,
  }));
  zones = structuredClone(cardTableFixtures.zones).map((zone) => ({
    id: zone.id,
    tableId: zone.id === 10 || (zone.seatId !== null && zone.seatId <= 2) ? 1 : 2,
    seatId: zone.seatId,
    scopeKey: zone.seatId === null ? 'table' : `seat:${zone.seatId}`,
    code: zone.code,
    position: zone.position,
  }));
  instances = structuredClone(cardTableFixtures.instances);
  setupChoices = structuredClone(cardTableFixtures.setupChoices);
  counterRows = structuredClone(cardTableFixtures.counterRows);
  overrideRows = structuredClone(cardTableFixtures.overrideRows);
  links = structuredClone(cardTableFixtures.links);
  offers = [];
  nextTableId = Math.max(0, ...tables.map((table) => table.id)) + 1;
  nextSeatId = Math.max(0, ...seats.map((seat) => seat.id)) + 1;
  nextZoneId = Math.max(0, ...zones.map((zone) => zone.id)) + 1;
  nextInstanceId = Math.max(0, ...instances.map((instance) => instance.id)) + 1;
  nextCounterId = 1;
  nextLinkId = Math.max(0, ...links.map((link) => link.id)) + 1;
  nextOfferId = 1;
}

resetState();

/** Общее in-memory состояние карточных столов для моков Cards. */
export const cardTableStore = {
  reset(): void {
    for (const hook of resetHooks) hook();
    resetState();
  },

  registerResetHook(hook: () => void): void {
    resetHooks.push(hook);
  },

  getTables(): CardTableInfo[] {
    return tables;
  },

  getSeats(): CardTableSeatRecord[] {
    return seats;
  },

  getZones(): CardTableZoneRecord[] {
    return zones;
  },

  getInstances(): CardInstance[] {
    return instances;
  },

  getSetupChoices(): TableSetupChoice[] {
    return setupChoices;
  },

  getCounterRows(): CounterRow[] {
    return counterRows;
  },

  getOverrideRows(): OverrideRow[] {
    return overrideRows;
  },

  getLinks(): LinkRow[] {
    return links;
  },

  getOffers(): CardTableOfferRow[] {
    return offers;
  },

  replaceSeats(nextSeats: CardTableSeatRecord[]): void {
    seats = nextSeats;
  },

  replaceZones(nextZones: CardTableZoneRecord[]): void {
    zones = nextZones;
  },

  replaceInstances(nextInstances: CardInstance[]): void {
    instances = nextInstances;
  },

  replaceSetupChoices(nextChoices: TableSetupChoice[]): void {
    setupChoices = nextChoices;
  },

  replaceCounterRows(nextRows: CounterRow[]): void {
    counterRows = nextRows;
  },

  replaceOverrideRows(nextRows: OverrideRow[]): void {
    overrideRows = nextRows;
  },

  replaceLinks(nextLinks: LinkRow[]): void {
    links = nextLinks;
  },

  replaceOffers(nextOffers: CardTableOfferRow[]): void {
    offers = nextOffers;
  },

  nextTableId(): number {
    return nextTableId++;
  },

  nextSeatId(): number {
    return nextSeatId++;
  },

  nextZoneId(): number {
    return nextZoneId++;
  },

  nextInstanceId(): number {
    return nextInstanceId++;
  },

  nextCounterId(): number {
    return nextCounterId++;
  },

  nextLinkId(): number {
    return nextLinkId++;
  },

  nextOfferId(): number {
    return nextOfferId++;
  },
};

/** Сбрасывает мок карточных столов. */
export function resetMockCardTableApi(): void {
  cardTableStore.reset();
}
