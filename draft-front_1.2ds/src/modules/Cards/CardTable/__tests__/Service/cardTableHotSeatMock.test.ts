import { beforeEach, describe, expect, it } from 'vitest';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { resetMockRulesets, rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import { resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { cardDeckStore } from '@/modules/Cards/CardDeck/Mock/cardDeckStore';
import { mockCardTableApi, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import { mockGetChats } from '@/modules/Messages/Chat/Mock/mockChat';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';

beforeEach(() => {
  resetMockCardTableApi();
  resetMockCardDeckApi();
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
});

async function createHotSeat(seatCount: number): Promise<CardTableDetail> {
  return mockCardTableApi.createTable({
    ruleset: 'dki',
    mode: 'commander',
    name: `Хот-сит ${seatCount}`,
    hotSeat: true,
    seats: Array.from({ length: seatCount }, () => ({})),
  });
}

function cloneDeck1(id = 3, name = 'Вторая дека'): void {
  const source = cardDeckStore.getDecks().find((deck) => deck.id === 1);
  if (!source) throw new Error('deck 1 expected');
  cardDeckStore.getDecks().push({ ...source, id, name });
  const entries = cardDeckStore
    .getEntries()
    .filter((entry) => entry.deckId === 1)
    .map((entry) => ({ ...entry, deckId: id }));
  cardDeckStore.getEntries().push(...entries);
}

function zoneOf(detail: CardTableDetail, seatId: number, code: string): CardTableZone {
  const zone = detail.zones.find((entry) => entry.seatId === seatId && entry.code === code);
  if (!zone) throw new Error(`zone ${seatId}:${code} expected`);

  return zone;
}

function findCard(detail: CardTableDetail, cardId: number) {
  for (const zone of detail.zones) {
    const card = zone.cards.find((entry) => entry.id === cardId);
    if (card) return card;
  }

  return null;
}

async function prepareDecksAndHeroes(
  detail: CardTableDetail,
  deckIds: number[],
  heroDefinitionId = 3,
): Promise<number> {
  let version = detail.table.version;
  for (let index = 0; index < detail.seats.length; index += 1) {
    const seat = detail.seats[index];
    if (!seat) continue;
    const withDeck = await mockCardTableApi.setSeatDeck({
      id: detail.table.id,
      seatId: seat.id,
      deckId: deckIds[index] ?? 1,
      expectedVersion: version,
    });
    version = withDeck.table.version;
    const withSetup = await mockCardTableApi.setSeatSetup({
      id: detail.table.id,
      seatId: seat.id,
      zones: [{ zoneCode: 'hero', definitionIds: [heroDefinitionId] }],
      expectedVersion: version,
    });
    version = withSetup.table.version;
  }

  return version;
}

async function startThreeSeatHotSeat(): Promise<{ detail: CardTableDetail; started: CardTableDetail }> {
  const detail = await createHotSeat(3);
  const version = await prepareDecksAndHeroes(detail, [1, 1, 1]);
  const started = await mockCardTableApi.startTable({ id: detail.table.id, expectedVersion: version });

  return { detail, started };
}

describe('mockCardTableApi: хот-сит столы', () => {
  it('создаёт hotSeat 3 и 5 стульев, проецирует владение/сводку/чат и запрещает резервы, join и leave', async () => {
    const three = await createHotSeat(3);
    const seat1 = three.seats[0]!;
    expect(three.table.hotSeat).toBe(true);
    expect(three.mySeatId).toBe(seat1.id);
    expect(three.seats.map((seat) => seat.position)).toEqual([1, 2, 3]);
    expect(three.seats.every((seat) => seat.userId === 1 && seat.reservedUserId === null)).toBe(true);
    expect(three.seats.filter((seat) => seat.isHost).map((seat) => seat.position)).toEqual([1]);
    const rows = cardTableStore
      .getSeats()
      .filter((seat) => seat.tableId === three.table.id)
      .sort((left, right) => left.position - right.position);
    expect(rows[0]?.userId).toBe(1);
    expect(rows.slice(1).every((row) => row.userId === null && row.reservedUserId === null)).toBe(true);

    const summary = (await mockCardTableApi.findTables({})).items.find((item) => item.id === three.table.id);
    expect(summary).toMatchObject({
      hotSeat: true,
      seatCount: 3,
      occupiedSeatCount: 3,
      freeSeatCount: 0,
      relation: 'host',
      mySeatId: seat1.id,
    });
    const active2 = await mockCardTableApi.getTable(three.table.id, three.seats[1]!.id);
    expect(active2.mySeatId).toBe(three.seats[1]!.id);
    expect(active2.seats.every((seat) => seat.userId === 1)).toBe(true);
    await expect(mockCardTableApi.getTable(three.table.id, 99999)).rejects.toMatchObject({
      code: 'CARD_NOT_FOUND',
    });

    const five = await createHotSeat(5);
    const summaryFive = (await mockCardTableApi.findTables({})).items.find((item) => item.id === five.table.id);
    expect(summaryFive).toMatchObject({ hotSeat: true, occupiedSeatCount: 5, freeSeatCount: 0 });
    const active5 = await mockCardTableApi.getTable(five.table.id, five.seats[4]!.id);
    expect(active5.mySeatId).toBe(five.seats[4]!.id);

    const normal = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Обычный',
      hotSeat: false,
      seats: [{}, { reservedUserId: 2 }],
    });
    expect(normal.table.hotSeat).toBe(false);
    expect(normal.seats.map((seat) => [seat.position, seat.userId, seat.reservedUserId])).toEqual([
      [1, 1, null],
      [2, null, 2],
    ]);

    const chatId = three.table.chatId;
    if (chatId === null) throw new Error('chat expected');
    const chat = (await mockGetChats()).find((entry) => entry.id === chatId);
    expect(chat?.members.map((member) => member.userId)).toEqual([1]);

    await expect(createHotSeat(1)).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'seats' } });
    await expect(
      mockCardTableApi.createTable({
        ruleset: 'dki',
        mode: 'commander',
        name: 'X',
        hotSeat: true,
        seats: [{}, { reservedUserId: 2 }],
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'seats.1.reservedUserId' } });

    await expect(
      mockCardTableApi.joinTable({ id: three.table.id, seatId: three.seats[1]!.id, expectedVersion: 1 }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED', details: { field: 'seatId' } });
    await expect(mockCardTableApi.leaveTable({ id: three.table.id, expectedVersion: 1 })).rejects.toMatchObject({
      code: 'CARD_TABLE_DENIED',
    });
    await expect(
      mockCardTableApi.setReservation({
        id: three.table.id,
        seatId: three.seats[1]!.id,
        reservedUserId: null,
        expectedVersion: 1,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'seatId' } });

    const tableRow = cardTableStore.getTables().find((table) => table.id === three.table.id)!;
    tableRow.hostId = 7;
    await expect(mockCardTableApi.getTable(three.table.id)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
    expect((await mockCardTableApi.findTables({})).items.some((item) => item.id === three.table.id)).toBe(false);
    await expect(
      mockCardTableApi.joinTable({ id: three.table.id, seatId: three.seats[1]!.id, expectedVersion: 1 }),
    ).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
    await expect(mockCardTableApi.leaveTable({ id: three.table.id, expectedVersion: 1 })).rejects.toMatchObject({
      code: 'CARD_NOT_FOUND',
    });
    await expect(
      mockCardTableApi.shuffleDeck({ id: three.table.id, zoneId: 1, expectedVersion: 1 }),
    ).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
  });

  it('addSeat/removeSeat в preparing: проекция активного стула, очистка setup, fallback при удалении активного', async () => {
    const created = await createHotSeat(3);
    const tableId = created.table.id;
    const activeSeat = created.seats[2]!;
    let version = created.table.version;
    const added = await mockCardTableApi.addSeat({
      id: tableId,
      position: 4,
      expectedVersion: version,
      seatId: activeSeat.id,
    });
    version = added.table.version;
    expect(added.seats).toHaveLength(4);
    expect(added.mySeatId).toBe(activeSeat.id);
    await expect(
      mockCardTableApi.addSeat({
        id: tableId,
        position: 5,
        reservedUserId: 2,
        expectedVersion: version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'reservedUserId' } });

    const target = added.seats.find((seat) => seat.position === 2)!;
    cardTableStore.replaceSetupChoices([
      ...cardTableStore.getSetupChoices(),
      {
        tableId,
        seatId: target.id,
        scopeKey: `seat:${target.id}`,
        zoneCode: 'hero',
        definitionId: 1,
        position: 0,
      },
    ]);
    const removed = await mockCardTableApi.removeSeat({
      id: tableId,
      seatId: target.id,
      activeSeatId: activeSeat.id,
      expectedVersion: version,
    });
    version = removed.table.version;
    expect(removed.mySeatId).toBe(activeSeat.id);
    expect(removed.seats).toHaveLength(3);
    expect(cardTableStore.getSetupChoices().some((row) => row.tableId === tableId && row.seatId === target.id)).toBe(
      false,
    );

    const removedActive = await mockCardTableApi.removeSeat({
      id: tableId,
      seatId: activeSeat.id,
      activeSeatId: activeSeat.id,
      expectedVersion: version,
    });
    version = removedActive.table.version;
    expect(removedActive.mySeatId).toBe(removedActive.seats.find((seat) => seat.position === 1)!.id);
    expect(removedActive.seats).toHaveLength(2);

    await expect(
      mockCardTableApi.removeSeat({ id: tableId, seatId: removedActive.seats[0]!.id, expectedVersion: version }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'seatId' } });
    await expect(
      mockCardTableApi.removeSeat({ id: tableId, seatId: removedActive.seats[1]!.id, expectedVersion: version }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'seats' } });
    await expect(
      mockCardTableApi.removeSeat({
        id: tableId,
        seatId: removedActive.seats[1]!.id,
        activeSeatId: 99999,
        expectedVersion: version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
  });

  it('подготовка 3 стульев: ошибки дека/сетап, одинаковые деки допустимы, независимая материализация и приватность рук', async () => {
    const bare = await createHotSeat(3);
    await expect(
      mockCardTableApi.startTable({ id: bare.table.id, expectedVersion: bare.table.version }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'deckId' } });

    const detail = await createHotSeat(3);
    await expect(
      mockCardTableApi.setSeatDeck({
        id: detail.table.id,
        seatId: detail.seats[1]!.id,
        deckId: 2,
        expectedVersion: 1,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'deckId' } });
    const inactive = cardDeckStore.getDecks().find((deck) => deck.id === 1)!;
    cardDeckStore.getDecks().push({ ...inactive, id: 4, name: 'Выключенная', active: false });
    await expect(
      mockCardTableApi.setSeatDeck({
        id: detail.table.id,
        seatId: detail.seats[1]!.id,
        deckId: 4,
        expectedVersion: 1,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'deckId' } });

    const version = await prepareDecksAndHeroes(detail, [1, 1, 1]);
    const started = await mockCardTableApi.startTable({ id: detail.table.id, expectedVersion: version });
    expect(started.table.status).toBe('running');
    expect(started.table.turnSeatId).toBe(detail.seats[0]!.id);
    expect(started.setup).toBeNull();
    const cardIds = new Set<number>();
    let totalHandCards = 0;
    for (const seat of detail.seats) {
      const active = await mockCardTableApi.getTable(detail.table.id, seat.id);
      const hand = zoneOf(active, seat.id, 'hand');
      const deck = zoneOf(active, seat.id, 'deck');
      const hero = zoneOf(active, seat.id, 'hero');
      expect(hand.hidden).toBe(false);
      expect(hand.count).toBe(4);
      expect(hand.cards).toHaveLength(4);
      expect(hand.cards.every((card) => !card.faceUp && card.controllerSeatId === seat.id)).toBe(true);
      expect(deck.count).toBe(1);
      expect(hero.count).toBe(1);
      expect(hero.cards[0]?.faceUp).toBe(true);
      hand.cards.forEach((card) => {
        expect(cardIds.has(card.id)).toBe(false);
        cardIds.add(card.id);
      });
      totalHandCards += hand.cards.length;
    }
    expect(totalHandCards).toBe(12);

    const active2 = await mockCardTableApi.getTable(detail.table.id, detail.seats[1]!.id);
    expect(active2.mySeatId).toBe(detail.seats[1]!.id);
    const hand1 = zoneOf(active2, detail.seats[0]!.id, 'hand');
    const hand2 = zoneOf(active2, detail.seats[1]!.id, 'hand');
    const hand3 = zoneOf(active2, detail.seats[2]!.id, 'hand');
    expect(hand1.hidden).toBe(true);
    expect(hand1.cards).toEqual([]);
    expect(hand1.count).toBe(4);
    expect(hand3.hidden).toBe(true);
    expect(hand3.cards).toEqual([]);
    expect(hand2.hidden).toBe(false);
    expect(hand2.cards).toHaveLength(4);
    expect(zoneOf(active2, detail.seats[0]!.id, 'deck').hidden).toBe(true);
    expect(zoneOf(active2, detail.seats[1]!.id, 'deck').hidden).toBe(false);
  });

  it('5 стульев: разные и одинаковые деки независимы, команды и счётчики работают от активного стула 5', async () => {
    cloneDeck1(3);
    const detail = await createHotSeat(5);
    const seats = detail.seats;
    const version = await prepareDecksAndHeroes(detail, [1, 3, 1, 3, 1]);
    const started = await mockCardTableApi.startTable({ id: detail.table.id, expectedVersion: version });
    expect(started.seats).toHaveLength(5);
    expect(started.table.turnSeatId).toBe(seats[0]!.id);
    const instanceIdsBySeat = new Map<number, number[]>();
    for (const seat of seats) {
      const hand = zoneOf(started, seat.id, 'hand');
      const deck = zoneOf(started, seat.id, 'deck');
      expect(hand.count).toBe(4);
      expect(hand.cards.every((card) => card.controllerSeatId === seat.id)).toBe(true);
      const ids = [...hand.cards, ...deck.cards].map((card) => card.id);
      instanceIdsBySeat.set(seat.id, ids);
    }
    const seatWithDeck1 = seats.filter((_, index) => [0, 2, 4].includes(index));
    const allDeck1Ids = seatWithDeck1.flatMap((seat) => instanceIdsBySeat.get(seat.id) ?? []);
    expect(new Set(allDeck1Ids).size).toBe(allDeck1Ids.length);

    const active5 = await mockCardTableApi.getTable(detail.table.id, seats[4]!.id);
    expect(active5.mySeatId).toBe(seats[4]!.id);
    expect(zoneOf(active5, seats[4]!.id, 'hand').hidden).toBe(false);
    expect(zoneOf(active5, seats[0]!.id, 'hand').hidden).toBe(true);
    let next = await mockCardTableApi.drawTop({
      id: detail.table.id,
      seatId: seats[4]!.id,
      deckZoneId: zoneOf(active5, seats[4]!.id, 'deck').id,
      handZoneId: zoneOf(active5, seats[4]!.id, 'hand').id,
      expectedVersion: active5.table.version,
    });
    expect(next.mySeatId).toBe(seats[4]!.id);
    expect(zoneOf(next, seats[4]!.id, 'hand').count).toBe(5);

    next = await mockCardTableApi.setCounter({
      id: detail.table.id,
      seatId: seats[4]!.id,
      targetType: 'seat',
      targetId: seats[4]!.id,
      type: 'mana',
      count: 2,
      expectedVersion: next.table.version,
    });
    expect(next.mySeatId).toBe(seats[4]!.id);
    expect(next.seats.find((seat) => seat.id === seats[4]!.id)?.counters).toEqual([{ type: 'mana', count: 2 }]);
    await expect(
      mockCardTableApi.setCounter({
        id: detail.table.id,
        seatId: seats[4]!.id,
        targetType: 'seat',
        targetId: seats[0]!.id,
        type: 'mana',
        count: 1,
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED', details: { field: 'targetId' } });
  });

  it('setSeatSetup private-зоны видны только активному стулу и в setup/seats', async () => {
    rulesetStore.mutate((records) =>
      records.map((record) => {
        if (record.code !== 'dki') return record;
        const manifest = structuredClone(record.manifest);
        const hero = manifest.modes[0]!.zones.find((zone) => zone.code === 'hero');
        if (hero) hero.visibility = 'private';

        return { ...record, manifest };
      }),
    );
    const created = await createHotSeat(3);
    const seat1 = created.seats[0]!;
    const seat2 = created.seats[1]!;
    const seat3 = created.seats[2]!;
    const version = created.table.version;
    const setup1 = await mockCardTableApi.setSeatSetup({
      id: created.table.id,
      seatId: seat1.id,
      zones: [{ zoneCode: 'hero', definitionIds: [1] }],
      expectedVersion: version,
    });
    const nextVersion = setup1.table.version;
    const setup2 = await mockCardTableApi.setSeatSetup({
      id: created.table.id,
      seatId: seat2.id,
      zones: [{ zoneCode: 'hero', definitionIds: [2] }],
      expectedVersion: nextVersion,
    });
    expect(setup2.mySeatId).toBe(seat2.id);

    const active1 = await mockCardTableApi.getTable(created.table.id, seat1.id);
    expect(active1.mySeatId).toBe(seat1.id);
    expect(active1.setup?.seats.find((seat) => seat.seatId === seat1.id)?.zones).toEqual([
      { zoneCode: 'hero', definitionIds: [1] },
    ]);
    expect(active1.setup?.seats.find((seat) => seat.seatId === seat2.id)?.zones).toEqual([]);
    expect(active1.seats.every((seat) => seat.deckId === null && seat.userId === 1)).toBe(true);

    const active2 = await mockCardTableApi.getTable(created.table.id, seat2.id);
    expect(active2.setup?.seats.find((seat) => seat.seatId === seat2.id)?.zones).toEqual([
      { zoneCode: 'hero', definitionIds: [2] },
    ]);
    expect(active2.setup?.seats.find((seat) => seat.seatId === seat1.id)?.zones).toEqual([]);

    const active3 = await mockCardTableApi.getTable(created.table.id, seat3.id);
    expect(active3.mySeatId).toBe(seat3.id);
    expect(active3.setup?.seats.every((seat) => seat.zones.length === 0)).toBe(true);
  });

  it('команды от активного стула: draw/move/shuffle/transfer/rotate/flip/setTurn/round/phase/override/link/token/untap/reset', async () => {
    const { detail: created, started } = await startThreeSeatHotSeat();
    const tableId = created.table.id;
    const seat1 = created.seats[0]!;
    const seat2 = created.seats[1]!;
    const seat3 = created.seats[2]!;
    let current: CardTableDetail = await mockCardTableApi.getTable(tableId, seat2.id);
    expect(current.mySeatId).toBe(seat2.id);
    let version = current.table.version;

    current = await mockCardTableApi.drawTop({
      id: tableId,
      seatId: seat2.id,
      deckZoneId: zoneOf(current, seat2.id, 'deck').id,
      handZoneId: zoneOf(current, seat2.id, 'hand').id,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    expect(zoneOf(current, seat2.id, 'hand').count).toBe(5);
    expect(zoneOf(current, seat1.id, 'hand').hidden).toBe(true);

    current = await mockCardTableApi.shuffleDeck({
      id: tableId,
      seatId: seat2.id,
      zoneId: zoneOf(current, seat2.id, 'deck').id,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    await expect(
      mockCardTableApi.shuffleDeck({
        id: tableId,
        seatId: seat2.id,
        zoneId: zoneOf(current, seat1.id, 'deck').id,
        expectedVersion: version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED', details: { field: 'zoneId' } });

    const handCard = zoneOf(current, seat2.id, 'hand').cards[0]!;
    current = await mockCardTableApi.moveCard({
      id: tableId,
      seatId: seat2.id,
      cardId: handCard.id,
      targetZoneId: zoneOf(current, seat2.id, 'graveyard').id,
      targetPosition: 0,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    expect(findCard(current, handCard.id)?.zoneId).toBe(zoneOf(current, seat2.id, 'graveyard').id);

    const transferCard = zoneOf(current, seat2.id, 'hand').cards[0]!;
    const hand3Before = zoneOf(current, seat3.id, 'hand').count;
    current = await mockCardTableApi.transferCard({
      id: tableId,
      seatId: seat2.id,
      cardId: transferCard.id,
      targetZoneId: zoneOf(current, seat3.id, 'hand').id,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    expect(zoneOf(current, seat3.id, 'hand').hidden).toBe(true);
    expect(zoneOf(current, seat3.id, 'hand').count).toBe(hand3Before + 1);
    const active3 = await mockCardTableApi.getTable(tableId, seat3.id);
    expect(zoneOf(active3, seat3.id, 'hand').cards.some((card) => card.id === transferCard.id)).toBe(true);

    const hero2Zone = zoneOf(current, seat2.id, 'hero');
    const hero2Card = hero2Zone.cards[0]!;
    current = await mockCardTableApi.rotateCard({
      id: tableId,
      seatId: seat2.id,
      cardId: hero2Card.id,
      rotated: true,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    expect(findCard(current, hero2Card.id)?.rotated).toBe(true);
    current = await mockCardTableApi.flipCard({
      id: tableId,
      seatId: seat2.id,
      cardId: hero2Card.id,
      faceUp: false,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    expect(findCard(current, hero2Card.id)?.faceUp).toBe(false);

    const seat1HeroCard = zoneOf(current, seat1.id, 'hero').cards[0]!;
    await expect(
      mockCardTableApi.flipCard({
        id: tableId,
        seatId: seat2.id,
        cardId: seat1HeroCard.id,
        faceUp: true,
        expectedVersion: version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED', details: { field: 'cardId' } });

    await expect(
      mockCardTableApi.setTurn({
        id: tableId,
        seatId: seat2.id,
        targetSeatId: seat3.id,
        expectedVersion: version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED' });
    current = await mockCardTableApi.setTurn({
      id: tableId,
      seatId: seat1.id,
      targetSeatId: seat3.id,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat1.id);
    expect(current.table.turnSeatId).toBe(seat3.id);
    current = await mockCardTableApi.setTurn({
      id: tableId,
      seatId: seat3.id,
      targetSeatId: seat2.id,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat3.id);
    expect(current.table.turnSeatId).toBe(seat2.id);

    current = await mockCardTableApi.setRound({ id: tableId, seatId: seat2.id, round: 2, expectedVersion: version });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    expect(current.table.round).toBe(2);
    current = await mockCardTableApi.setPhase({
      id: tableId,
      seatId: seat2.id,
      phase: ' main ',
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    expect(current.table.phase).toBe('main');

    current = await mockCardTableApi.setCounter({
      id: tableId,
      seatId: seat2.id,
      targetType: 'seat',
      targetId: seat2.id,
      type: 'mana',
      count: 2,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    current = await mockCardTableApi.adjustCounter({
      id: tableId,
      seatId: seat2.id,
      targetType: 'seat',
      targetId: seat2.id,
      type: 'mana',
      delta: 1,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.seats.find((seat) => seat.id === seat2.id)?.counters).toEqual([{ type: 'mana', count: 3 }]);
    current = await mockCardTableApi.removeCounter({
      id: tableId,
      seatId: seat2.id,
      targetType: 'seat',
      targetId: seat2.id,
      type: 'mana',
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    expect(current.seats.find((seat) => seat.id === seat2.id)?.counters).toEqual([]);

    const heroZone = zoneOf(current, seat2.id, 'hero');
    const heroCard = heroZone.cards[0]!;
    current = await mockCardTableApi.setOverride({
      id: tableId,
      seatId: seat2.id,
      cardId: heroCard.id,
      field: 'wall',
      value: 5,
      until: 'turn',
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    expect(findCard(current, heroCard.id)?.overrides.find((override) => override.field === 'wall')?.value).toBe(5);
    current = await mockCardTableApi.removeOverride({
      id: tableId,
      seatId: seat2.id,
      cardId: heroCard.id,
      field: 'wall',
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);

    const childCard = zoneOf(current, seat2.id, 'hand').cards[0]!;
    current = await mockCardTableApi.linkCard({
      id: tableId,
      seatId: seat2.id,
      parentInstanceId: heroCard.id,
      childInstanceId: childCard.id,
      kind: 'attach',
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    const link = current.links.find(
      (entry) => entry.parentInstanceId === heroCard.id && entry.childInstanceId === childCard.id,
    );
    expect(link).toBeDefined();
    current = await mockCardTableApi.unlinkCard({
      id: tableId,
      seatId: seat2.id,
      linkId: link!.id,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);

    current = await mockCardTableApi.createToken({
      id: tableId,
      seatId: seat2.id,
      definitionId: 3,
      targetZoneId: zoneOf(current, seat2.id, 'graveyard').id,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    const token = zoneOf(current, seat2.id, 'graveyard').cards.find((card) => card.isToken);
    expect(token).toBeDefined();
    expect(token?.controllerSeatId).toBe(seat2.id);
    current = await mockCardTableApi.deleteToken({
      id: tableId,
      seatId: seat2.id,
      cardId: token!.id,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    expect(findCard(current, token!.id)).toBeNull();

    const seat1HeroInternal = cardTableStore
      .getInstances()
      .find((instance) => instance.zoneId === zoneOf(current, seat1.id, 'hero').id)!;
    seat1HeroInternal.rotated = true;
    const ownRotated = cardTableStore
      .getInstances()
      .find((instance) => instance.zoneId === zoneOf(current, seat2.id, 'hero').id)!;
    ownRotated.rotated = true;
    current = await mockCardTableApi.untapMine({
      id: tableId,
      seatId: seat2.id,
      expectedVersion: version,
    });
    version = current.table.version;
    expect(current.mySeatId).toBe(seat2.id);
    expect(cardTableStore.getInstances().find((instance) => instance.id === ownRotated.id)?.rotated).toBe(false);
    expect(cardTableStore.getInstances().find((instance) => instance.id === seat1HeroInternal.id)?.rotated).toBe(true);

    const handBeforeReset = zoneOf(current, seat2.id, 'hand').count;
    current = await mockCardTableApi.resetHand({
      id: tableId,
      seatId: seat2.id,
      handZoneId: zoneOf(current, seat2.id, 'hand').id,
      graveyardZoneId: zoneOf(current, seat2.id, 'graveyard').id,
      expectedVersion: version,
    });
    expect(current.mySeatId).toBe(seat2.id);
    expect(zoneOf(current, seat2.id, 'hand').count).toBe(0);
    expect(zoneOf(current, seat2.id, 'graveyard').count).toBeGreaterThanOrEqual(handBeforeReset);
    expect(started.table.status).toBe('running');
  });

  it('общая колода раздаётся в руку другого стула hotSeat от активного стула', async () => {
    rulesetStore.mutate((records) =>
      records.map((record) => {
        if (record.code !== 'dki') return record;
        const manifest = structuredClone(record.manifest);
        manifest.modes[0]!.zones.push({
          code: 'shared_deck',
          title: 'Общая колода',
          scope: 'table',
          kind: 'deck',
          visibility: 'public',
          ownerOnly: false,
          active: true,
          starting: { source: 'manual', min: 0, max: 2 },
        });

        return { ...record, manifest };
      }),
    );
    const created = await createHotSeat(3);
    const tableId = created.table.id;
    const seat1 = created.seats[0]!;
    const seat2 = created.seats[1]!;
    const seat3 = created.seats[2]!;
    let version = await prepareDecksAndHeroes(created, [1, 1, 1]);
    const withTable = await mockCardTableApi.setTableSetup({
      id: tableId,
      zones: [{ zoneCode: 'shared_deck', definitionIds: [1] }],
      expectedVersion: version,
    });
    version = withTable.table.version;
    const started = await mockCardTableApi.startTable({ id: tableId, expectedVersion: version });
    expect(started.table.status).toBe('running');
    let current = await mockCardTableApi.getTable(tableId, seat2.id);
    expect(current.mySeatId).toBe(seat2.id);
    const shared = current.zones.find((zone) => zone.seatId === null && zone.code === 'shared_deck')!;
    expect(shared.count).toBe(1);
    const hand3Before = zoneOf(current, seat3.id, 'hand').count;
    current = await mockCardTableApi.dealFromSharedDeck({
      id: tableId,
      seatId: seat2.id,
      deckZoneId: shared.id,
      targetZoneId: zoneOf(current, seat3.id, 'hand').id,
      expectedVersion: current.table.version,
    });
    expect(current.mySeatId).toBe(seat2.id);
    expect(current.zones.find((zone) => zone.id === shared.id)?.count).toBe(0);
    expect(zoneOf(current, seat3.id, 'hand').count).toBe(hand3Before + 1);
    expect(zoneOf(current, seat3.id, 'hand').hidden).toBe(true);
    const active3 = await mockCardTableApi.getTable(tableId, seat3.id);
    const dealt = cardTableStore
      .getInstances()
      .find(
        (instance) =>
          instance.zoneId === zoneOf(active3, seat3.id, 'hand').id &&
          instance.controllerSeatId === seat3.id &&
          instance.ownerSeatId === null,
      );
    expect(dealt).toBeDefined();
    expect(zoneOf(active3, seat3.id, 'hand').count).toBe(hand3Before + 1);
    expect(active3.mySeatId).toBe(seat3.id);
    void seat1;
  });

  it('ошибки seatId, CARD_CONFLICT и host-only finish/архив на hotSeat', async () => {
    const detail = await createHotSeat(3);
    const tableId = detail.table.id;
    const seat2 = detail.seats[1]!;
    await expect(
      mockCardTableApi.shuffleDeck({ id: tableId, zoneId: 1, expectedVersion: 1, seatId: 99999 }),
    ).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
    await expect(
      mockCardTableApi.updateTable({ id: tableId, name: 'X', expectedVersion: 99, seatId: seat2.id }),
    ).rejects.toMatchObject({
      code: 'CARD_CONFLICT',
      details: { expectedVersion: 99, actualVersion: 1 },
    });

    const version = await prepareDecksAndHeroes(detail, [1, 1, 1]);
    let current = await mockCardTableApi.startTable({ id: tableId, expectedVersion: version, seatId: seat2.id });
    expect(current.mySeatId).toBe(seat2.id);
    current = await mockCardTableApi.finishTable({
      id: tableId,
      expectedVersion: current.table.version,
      seatId: detail.seats[2]!.id,
    });
    expect(current.table.status).toBe('finished');
    expect(current.mySeatId).toBe(detail.seats[2]!.id);
    await expect(
      mockCardTableApi.shuffleDeck({
        id: tableId,
        seatId: detail.seats[2]!.id,
        zoneId: zoneOf(current, detail.seats[2]!.id, 'deck').id,
        expectedVersion: current.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'status' } });
    await expect(
      mockCardTableApi.finishTable({
        id: tableId,
        expectedVersion: current.table.version,
        seatId: detail.seats[2]!.id,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'status' } });

    // Обычный стол: чужой/несуществующий seatId отвергается резолвером.
    await expect(mockCardTableApi.getTable(1, 2)).rejects.toMatchObject({
      code: 'CARD_TABLE_DENIED',
      details: { field: 'seatId' },
    });
    await expect(mockCardTableApi.getTable(1, 999)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
    await expect(
      mockCardTableApi.shuffleDeck({ id: 1, zoneId: 13, expectedVersion: 3, seatId: 2 }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED', details: { field: 'seatId' } });
  });

  describe('mockCardTableApi: setReservation hotSeat', () => {
    it('возвращает CARD_INVALID field=seatId в running и finished, а не ошибку статуса', async () => {
      const detail = await createHotSeat(3);
      const table = cardTableStore.getTables().find((entry) => entry.id === detail.table.id)!;
      const request = {
        id: detail.table.id,
        seatId: detail.seats[1]!.id,
        reservedUserId: null,
        expectedVersion: table.version,
      };
      table.status = 'running';
      await expect(mockCardTableApi.setReservation(request)).rejects.toMatchObject({
        code: 'CARD_INVALID',
        details: { field: 'seatId' },
      });
      table.status = 'finished';
      await expect(mockCardTableApi.setReservation(request)).rejects.toMatchObject({
        code: 'CARD_INVALID',
        details: { field: 'seatId' },
      });
      expect(table.version).toBe(detail.table.version);
      expect(cardTableStore.getSeats().find((seat) => seat.id === request.seatId)?.reservedUserId).toBeNull();
    });
  });

  describe('mockCardTableApi: показ руки и заявки', () => {
    it('показывает карту только цели, принимает заявку и переносит карту подтверждением', async () => {
      const { detail } = await startThreeSeatHotSeat();
      const tableId = detail.table.id;
      const [seat1, seat2, seat3] = detail.seats;
      const seat1View = await mockCardTableApi.getTable(tableId, seat1!.id);
      const cardId = zoneOf(seat1View, seat1!.id, 'hand').cards[0]!.id;
      const seat3HandBefore = zoneOf(await mockCardTableApi.getTable(tableId, seat3!.id), seat3!.id, 'hand').count;

      let current = await mockCardTableApi.showHand({
        id: tableId,
        cardIds: [cardId],
        targetSeatId: seat3!.id,
        faceUp: true,
        expectedVersion: seat1View.table.version,
        seatId: seat1!.id,
      });
      expect(current.offers).toHaveLength(1);
      expect(current.offers?.[0]?.mine).toBe(true);
      expect((await mockCardTableApi.getTable(tableId, seat2!.id)).offers).toEqual([]);
      const seat3View = await mockCardTableApi.getTable(tableId, seat3!.id);
      expect(seat3View.offers).toHaveLength(1);
      expect(seat3View.offers?.[0]?.card?.id).toBe(cardId);
      expect(seat3View.offers?.[0]?.card?.definition).not.toBeNull();

      current = await mockCardTableApi.claimOffer({
        id: tableId,
        offerId: seat3View.offers![0]!.id,
        kind: 'take',
        expectedVersion: seat3View.table.version,
        seatId: seat3!.id,
      });
      expect(current.offers?.[0]?.claim).toEqual({ seatId: seat3!.id, kind: 'take' });

      const seat1OwnerView = await mockCardTableApi.getTable(tableId, seat1!.id);
      await mockCardTableApi.resolveOfferClaim({
        id: tableId,
        offerId: seat1OwnerView.offers![0]!.id,
        accept: true,
        expectedVersion: seat1OwnerView.table.version,
        seatId: seat1!.id,
      });

      const seat3After = await mockCardTableApi.getTable(tableId, seat3!.id);
      expect(seat3After.offers).toEqual([]);
      expect(zoneOf(seat3After, seat3!.id, 'hand').count).toBe(seat3HandBefore + 1);
      expect(zoneOf(seat3After, seat3!.id, 'hand').cards.map((card) => card.id)).toContain(cardId);
    });

    it('рубашкой вниз скрывает лицо и позволяет отклонить заявку', async () => {
      const { detail } = await startThreeSeatHotSeat();
      const tableId = detail.table.id;
      const [seat1, seat2] = detail.seats;
      const seat1View = await mockCardTableApi.getTable(tableId, seat1!.id);
      const cardId = zoneOf(seat1View, seat1!.id, 'hand').cards[0]!.id;
      await mockCardTableApi.showHand({
        id: tableId,
        cardIds: [cardId],
        targetSeatId: null,
        faceUp: false,
        expectedVersion: seat1View.table.version,
        seatId: seat1!.id,
      });

      let seat2View = await mockCardTableApi.getTable(tableId, seat2!.id);
      expect(seat2View.offers).toHaveLength(1);
      expect(seat2View.offers?.[0]?.card).toBeNull();
      expect(seat2View.offers?.[0]?.faceUp).toBe(false);
      await mockCardTableApi.claimOffer({
        id: tableId,
        offerId: seat2View.offers![0]!.id,
        kind: 'play',
        expectedVersion: seat2View.table.version,
        seatId: seat2!.id,
      });

      const ownerView = await mockCardTableApi.getTable(tableId, seat1!.id);
      expect(ownerView.offers?.[0]?.claim?.kind).toBe('play');
      await mockCardTableApi.resolveOfferClaim({
        id: tableId,
        offerId: ownerView.offers![0]!.id,
        accept: false,
        expectedVersion: ownerView.table.version,
        seatId: seat1!.id,
      });

      seat2View = await mockCardTableApi.getTable(tableId, seat2!.id);
      expect(seat2View.offers?.[0]?.claim).toBeNull();
      expect(seat2View.offers?.[0]?.claimPending).toBe(false);
    });

    it('владелец завершает показ, снимая ожидающую заявку', async () => {
      const { detail } = await startThreeSeatHotSeat();
      const tableId = detail.table.id;
      const [seat1, seat2] = detail.seats;
      const seat1View = await mockCardTableApi.getTable(tableId, seat1!.id);
      const cardId = zoneOf(seat1View, seat1!.id, 'hand').cards[0]!.id;
      await mockCardTableApi.showHand({
        id: tableId,
        cardIds: [cardId],
        targetSeatId: seat2!.id,
        faceUp: true,
        expectedVersion: seat1View.table.version,
        seatId: seat1!.id,
      });

      const seat2View = await mockCardTableApi.getTable(tableId, seat2!.id);
      await mockCardTableApi.claimOffer({
        id: tableId,
        offerId: seat2View.offers![0]!.id,
        kind: 'take',
        expectedVersion: seat2View.table.version,
        seatId: seat2!.id,
      });

      const ownerView = await mockCardTableApi.getTable(tableId, seat1!.id);
      expect(ownerView.offers?.[0]?.claim?.seatId).toBe(seat2!.id);
      await mockCardTableApi.cancelOffer({
        id: tableId,
        offerId: ownerView.offers![0]!.id,
        expectedVersion: ownerView.table.version,
        seatId: seat1!.id,
      });

      expect((await mockCardTableApi.getTable(tableId, seat1!.id)).offers).toEqual([]);
      expect((await mockCardTableApi.getTable(tableId, seat2!.id)).offers).toEqual([]);
      expect(
        zoneOf(await mockCardTableApi.getTable(tableId, seat1!.id), seat1!.id, 'hand').cards.map((card) => card.id),
      ).toContain(cardId);
    });

    it('владелец завершает все показы одним запросом', async () => {
      const { detail } = await startThreeSeatHotSeat();
      const tableId = detail.table.id;
      const [seat1, seat2] = detail.seats;
      const seat1View = await mockCardTableApi.getTable(tableId, seat1!.id);
      const hand = zoneOf(seat1View, seat1!.id, 'hand');
      await mockCardTableApi.showHand({
        id: tableId,
        cardIds: hand.cards.slice(0, 2).map((card) => card.id),
        targetSeatId: seat2!.id,
        faceUp: true,
        expectedVersion: seat1View.table.version,
        seatId: seat1!.id,
      });

      const ownerView = await mockCardTableApi.getTable(tableId, seat1!.id);
      expect(ownerView.offers).toHaveLength(2);
      await mockCardTableApi.cancelOffers({
        id: tableId,
        expectedVersion: ownerView.table.version,
        seatId: seat1!.id,
      });

      expect((await mockCardTableApi.getTable(tableId, seat1!.id)).offers).toEqual([]);
      expect((await mockCardTableApi.getTable(tableId, seat2!.id)).offers).toEqual([]);
    });
  });
});
