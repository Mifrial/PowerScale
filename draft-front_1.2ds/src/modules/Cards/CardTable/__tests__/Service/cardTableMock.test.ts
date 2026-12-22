import { beforeEach, describe, expect, it } from 'vitest';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { resetMockRulesets, rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import { resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { mockCardTableApi, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import { mockCardTableValidation } from '@/modules/Cards/CardTable/Mock/mockCardTableValidation';
import { syncMockChatMembers } from '@/modules/Cards/CardTable/Mock/mockCardTableChat';
import {
  mockCreateTypedChat,
  mockDeleteChat,
  mockGetChats,
  mockGetMessages,
} from '@/modules/Messages/Chat/Mock/mockChat';

beforeEach(() => {
  resetMockCardTableApi();
  resetMockCardDeckApi();
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
});

describe('mockCardTableApi: жизненный цикл и проекции', () => {
  it('findTables: мои раньше open, фильтр завершённых, reset возвращает эталон', async () => {
    const page = await mockCardTableApi.findTables({});
    expect(page.items.map((item) => item.id)).toEqual([1, 2]);
    expect(page.items.map((item) => item.relation)).toEqual(['host', 'open']);
    const finished = await mockCardTableApi.getTable(1);
    await mockCardTableApi.finishTable({ id: 1, expectedVersion: finished.table.version });
    expect((await mockCardTableApi.findTables({})).items.map((item) => item.id)).toEqual([2]);
    expect((await mockCardTableApi.findTables({ includeFinished: true })).items.map((item) => item.id)).toEqual([1, 2]);
    const first = await mockCardTableApi.getTable(2);
    first.table.name = 'Изменено';
    expect((await mockCardTableApi.getTable(2)).table.name).toBe('Дуэльная арена');
  });

  it('access=open: подготовительная проекция без setup и join в свободный стул', async () => {
    const open = await mockCardTableApi.getTable(2);
    expect(open.access).toBe('open');
    expect(open.setup).toBeNull();
    expect(open.mySeatId).toBeNull();
    expect(open.zones).toEqual([]);
    const joined = await mockCardTableApi.joinTable({ id: 2, seatId: 4, expectedVersion: open.table.version });
    expect(joined.access).toBe('seat');
    expect(joined.mySeatId).toBe(4);
    expect(joined.seats.find((seat) => seat.id === 4)?.userId).toBe(1);
    // Все свободные стулья заняты — посторонний (мок-пользователь не хост/не участник) не видит стол.
    cardTableStore.getTables().push({
      ...structuredClone(joined.table),
      id: 99,
      hostId: 7,
      name: 'Закрытый',
      version: 1,
      turnSeatId: null,
    });
    cardTableStore
      .getSeats()
      .push(
        { id: 91, tableId: 99, position: 1, userId: 7, reservedUserId: null, deckId: null },
        { id: 92, tableId: 99, position: 2, userId: 8, reservedUserId: null, deckId: null },
      );
    await expect(mockCardTableApi.getTable(99)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
  });

  it('create: 2-6 стульев, хост на 1, резервы и валидации', async () => {
    await expect(
      mockCardTableApi.createTable({ ruleset: 'dki', mode: 'commander', name: 'X', seats: [{}] }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'seats' } });
    await expect(
      mockCardTableApi.createTable({
        ruleset: 'dki',
        mode: 'commander',
        name: 'X',
        seats: [{ reservedUserId: 2 }, {}],
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'seats' } });
    await expect(
      mockCardTableApi.createTable({
        ruleset: 'dki',
        mode: 'commander',
        name: 'X',
        seats: [{}, {}, { reservedUserId: 2 }, { reservedUserId: 2 }],
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID' });
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: ' Новый стол ',
      seats: [{}, { reservedUserId: 2 }, {}],
    });
    expect(created.table.name).toBe('Новый стол');
    expect(created.access).toBe('host');
    expect(created.seats.map((seat) => [seat.position, seat.userId, seat.reservedUserId])).toEqual([
      [1, 1, null],
      [2, null, 2],
      [3, null, null],
    ]);
    // Занять чужой резерв нельзя; свободный стул вторым стулом — нельзя.
    await expect(
      mockCardTableApi.joinTable({ id: created.table.id, seatId: created.seats[1]!.id, expectedVersion: 1 }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED', details: { field: 'seatId' } });
    await expect(
      mockCardTableApi.joinTable({ id: created.table.id, seatId: created.seats[2]!.id, expectedVersion: 1 }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED' });
  });

  it('выбор деки: своя/чужая того же TableKind, несовпадение/неактивность; setup manual и stale', async () => {
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Стол',
      seats: [{}, {}],
    });
    const seatId = created.mySeatId!;
    await expect(
      mockCardTableApi.setSeatDeck({ id: created.table.id, seatId, deckId: 2, expectedVersion: 1 }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'deckId' } });
    await expect(
      mockCardTableApi.setSeatDeck({ id: created.table.id, seatId, deckId: 999, expectedVersion: 1 }),
    ).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
    const selected = await mockCardTableApi.setSeatDeck({
      id: created.table.id,
      seatId,
      deckId: 1,
      expectedVersion: 1,
    });
    expect(selected.seats.find((seat) => seat.id === seatId)?.deckId).toBe(1);
    const setup = await mockCardTableApi.setSeatSetup({
      id: created.table.id,
      seatId,
      zones: [
        { zoneCode: 'hero', definitionIds: [1] },
        { zoneCode: 'battlefield', definitionIds: [2, 3] },
      ],
      expectedVersion: 2,
    });
    expect(setup.setup?.seats.find((seat) => seat.seatId === seatId)?.zones).toHaveLength(2);
    await expect(
      mockCardTableApi.setSeatSetup({
        id: created.table.id,
        seatId,
        zones: [{ zoneCode: 'hero', definitionIds: [] }],
        expectedVersion: 3,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'zones.0.definitionIds' } });
    await expect(
      mockCardTableApi.setSeatSetup({
        id: created.table.id,
        seatId,
        zones: [{ zoneCode: 'nope', definitionIds: [1] }],
        expectedVersion: 3,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'zones.0.zoneCode' } });
  });

  it('старт строго по source и материализация: рука/колода/перемешивание/ручные зоны', async () => {
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Стол',
      seats: [{}, {}],
    });
    const tableId = created.table.id;
    const seat1 = created.seats[0]!;
    const seat2 = created.seats[1]!;
    cardTableStore.getSeats().find((seat) => seat.id === seat2.id)!.userId = 2;
    await mockCardTableApi.setSeatDeck({ id: tableId, seatId: seat1.id, deckId: 1, expectedVersion: 1 });
    cardTableStore.getSeats().find((seat) => seat.id === seat2.id)!.deckId = 1;
    await mockCardTableApi.setSeatSetup({
      id: tableId,
      seatId: seat1.id,
      zones: [{ zoneCode: 'hero', definitionIds: [1] }],
      expectedVersion: 2,
    });
    cardTableStore.replaceSetupChoices([
      ...cardTableStore.getSetupChoices(),
      {
        tableId,
        seatId: seat2.id,
        scopeKey: `seat:${seat2.id}`,
        zoneCode: 'hero',
        definitionId: 1,
        position: 0,
      },
    ]);
    // seat2 hero ещё не сохранён через API, но строка есть; старт проходит.
    const ready = await mockCardTableApi.getTable(tableId);
    const started = await mockCardTableApi.startTable({
      id: tableId,
      expectedVersion: ready.table.version,
      randomTurnOrder: true,
    });
    expect(started.table.status).toBe('running');
    expect([seat1.id, seat2.id]).toContain(started.table.turnSeatId);
    expect(started.table.round).toBe(1);
    expect(started.seats.map((seat) => seat.turnOrder).sort()).toEqual([1, 2]);
    expect(started.setup).toBeNull();
    const zones = cardTableStore.getZones().filter((zone) => zone.tableId === tableId);
    const hand1 = zones.find((zone) => zone.seatId === seat1.id && zone.code === 'hand')!;
    const deck1 = zones.find((zone) => zone.seatId === seat1.id && zone.code === 'deck')!;
    const hero1 = zones.find((zone) => zone.seatId === seat1.id && zone.code === 'hero')!;
    const handCards = cardTableStore.getInstances().filter((instance) => instance.zoneId === hand1.id);
    const deckCards = cardTableStore.getInstances().filter((instance) => instance.zoneId === deck1.id);
    const heroCards = cardTableStore.getInstances().filter((instance) => instance.zoneId === hero1.id);
    expect(handCards).toHaveLength(4);
    expect(deckCards).toHaveLength(1);
    expect(heroCards).toHaveLength(1);
    expect(handCards.every((card) => !card.faceUp && card.controllerSeatId === seat1.id)).toBe(true);
    expect(handCards.map((card) => card.position).sort()).toEqual([0, 1, 2, 3]);
    expect(heroCards[0]?.faceUp).toBe(true);
    const full = await mockCardTableApi.getTable(tableId);
    const ownHandZone = full.zones.find((zone) => zone.seatId === seat1.id && zone.code === 'hand')!;
    expect(ownHandZone.cards).toHaveLength(4);
    expect(ownHandZone.cards.every((card) => card.definition !== null && !card.hidden)).toBe(true);
    const otherHandZone = full.zones.find((zone) => zone.seatId === seat2.id && zone.code === 'hand')!;
    expect(otherHandZone.hidden).toBe(true);
    expect(otherHandZone.cards).toEqual([]);
    expect(otherHandZone.count).toBe(4);
    expect(full.seats.find((seat) => seat.id === seat2.id)?.handCount).toBe(4);
  });

  it('команды, властность, CAS и finished read-only', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const version = detail.table.version;
    const common = detail.zones.find((zone) => zone.seatId === null)!;
    expect(common.cards[0]?.ownerSeatId).toBeNull();
    const ownDeck = detail.zones.find((zone) => zone.seatId === 1 && zone.code === 'deck')!;
    const ownHand = detail.zones.find((zone) => zone.seatId === 1 && zone.code === 'hand')!;
    const foreignHand = detail.zones.find((zone) => zone.seatId === 2 && zone.code === 'hand')!;
    expect(foreignHand.hidden).toBe(true);
    expect(foreignHand.cards).toEqual([]);
    const rotated = await mockCardTableApi.rotateCard({
      id: 1,
      cardId: common.cards[0]!.id,
      rotated: true,
      expectedVersion: version,
    });
    expect(rotated.table.version).toBe(version + 1);
    await expect(
      mockCardTableApi.rotateCard({
        id: 1,
        cardId: common.cards[0]!.id,
        rotated: false,
        expectedVersion: version,
      }),
    ).rejects.toMatchObject({
      code: 'CARD_CONFLICT',
      details: { expectedVersion: version, actualVersion: version + 1 },
    });

    const drawn = await mockCardTableApi.drawTop({
      id: 1,
      deckZoneId: ownDeck.id,
      handZoneId: ownHand.id,
      expectedVersion: rotated.table.version,
    });
    const ownHandAfter = drawn.zones.find((zone) => zone.id === ownHand.id)!;
    expect(ownHandAfter.count).toBe(3);
    const transferred = await mockCardTableApi.transferCard({
      id: 1,
      cardId: ownHand.cards[0]!.id,
      targetZoneId: foreignHand.id,
      expectedVersion: drawn.table.version,
    });
    const foreignAfter = transferred.zones.find((zone) => zone.id === foreignHand.id)!;
    expect(foreignAfter.count).toBe(2);
    expect(foreignAfter.hidden).toBe(true);
    await expect(
      mockCardTableApi.moveCard({
        id: 1,
        cardId: common.cards[0]!.id,
        targetZoneId: foreignHand.id,
        targetPosition: 0,
        expectedVersion: transferred.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED' });

    const flippedDown = await mockCardTableApi.flipCard({
      id: 1,
      cardId: common.cards[0]!.id,
      faceUp: false,
      expectedVersion: transferred.table.version,
    });
    const flippedDownCard = flippedDown.zones
      .flatMap((zone) => zone.cards)
      .find((card) => card.id === common.cards[0]!.id)!;
    expect(flippedDownCard.faceUp).toBe(false);
    expect(flippedDownCard.controllerSeatId).toBe(1);
    const flippedUp = await mockCardTableApi.flipCard({
      id: 1,
      cardId: common.cards[0]!.id,
      faceUp: true,
      expectedVersion: flippedDown.table.version,
    });
    const flippedUpCard = flippedUp.zones
      .flatMap((zone) => zone.cards)
      .find((card) => card.id === common.cards[0]!.id)!;
    expect(flippedUpCard.faceUp).toBe(true);
    expect(flippedUpCard.hidden).toBe(false);
    expect(flippedUp.table.version).toBe(flippedDown.table.version + 1);
    const turned = await mockCardTableApi.setTurn({
      id: 1,
      targetSeatId: 2,
      expectedVersion: flippedUp.table.version,
    });
    expect(turned.table.turnSeatId).toBe(2);
    await expect(
      mockCardTableApi.setTurn({ id: 1, targetSeatId: 1, expectedVersion: turned.table.version }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED' });

    const finished = await mockCardTableApi.finishTable({
      id: 1,
      expectedVersion: turned.table.version,
    });
    expect(finished.table.status).toBe('finished');
    await expect(
      mockCardTableApi.shuffleDeck({ id: 1, zoneId: ownDeck.id, expectedVersion: finished.table.version }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'status' } });
    await expect(
      mockCardTableApi.finishTable({ id: 1, expectedVersion: finished.table.version }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'status' } });
    cardTableStore.getTables().find((table) => table.id === 1)!.hostId = 9;
    cardTableStore
      .getSeats()
      .filter((seat) => seat.tableId === 1)
      .forEach((seat) => {
        seat.userId = 9;
      });
    await expect(mockCardTableApi.getTable(1)).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
  });

  it('передача хода по порядку: следующий по turnOrder, после последнего раунд +1', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const seats = cardTableStore
      .getSeats()
      .filter((seat) => seat.tableId === 1)
      .sort((left, right) => left.position - right.position);
    const first = seats[0]!;
    const second = seats[1]!;
    const table = cardTableStore.getTables().find((entry) => entry.id === 1)!;
    first.turnOrder = 1;
    second.turnOrder = 2;
    table.turnSeatId = first.id;
    const forward = await mockCardTableApi.setTurn({
      id: 1,
      advance: true,
      expectedVersion: detail.table.version,
    });
    expect(forward.table.turnSeatId).toBe(second.id);
    expect(forward.table.round).toBe(detail.table.round);

    first.turnOrder = 2;
    second.turnOrder = 1;
    table.turnSeatId = first.id;
    const wrapped = await mockCardTableApi.setTurn({
      id: 1,
      advance: true,
      expectedVersion: forward.table.version,
    });
    expect(wrapped.table.turnSeatId).toBe(second.id);
    expect(wrapped.table.round).toBe(detail.table.round + 1);
  });

  it('розыгрыш на поле: по умолчанию лицом вверх, faceUp=false закрывает карту', async () => {
    const template = cardTableStore
      .getZones()
      .find((zone) => zone.tableId === 1 && zone.seatId === 1 && zone.code === 'graveyard')!;
    const battlefieldId = cardTableStore.nextZoneId();
    cardTableStore.replaceZones([
      ...cardTableStore.getZones(),
      { ...template, id: battlefieldId, code: 'battlefield', position: 9 },
    ]);
    const detail = await mockCardTableApi.getTable(1);
    const hand = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'hand')!;
    const field = detail.zones.find((zone) => zone.id === battlefieldId)!;
    const [first, second] = hand.cards;

    const playedOpen = await mockCardTableApi.moveCard({
      id: 1,
      cardId: first!.id,
      targetZoneId: field.id,
      targetPosition: field.cards.length,
      expectedVersion: detail.table.version,
    });
    const openCard = playedOpen.zones.flatMap((zone) => zone.cards).find((card) => card.id === first!.id)!;
    expect(openCard.faceUp).toBe(true);

    const fieldAfter = playedOpen.zones.find((zone) => zone.id === field.id)!;
    const playedHidden = await mockCardTableApi.moveCard({
      id: 1,
      cardId: second!.id,
      targetZoneId: field.id,
      targetPosition: fieldAfter.cards.length,
      expectedVersion: playedOpen.table.version,
      faceUp: false,
    });
    const hiddenCard = playedHidden.zones.flatMap((zone) => zone.cards).find((card) => card.id === second!.id)!;
    expect(hiddenCard.faceUp).toBe(false);
  });

  it('вторая система duel работает без DKI-ветвлений: создание, setup, старт', async () => {
    const created = await mockCardTableApi.createTable({
      ruleset: 'duel',
      mode: 'arena',
      name: 'Дуэль',
      seats: [{}, {}],
    });
    const seat1 = created.seats[0]!;
    const seat2 = created.seats[1]!;
    cardTableStore.getSeats().find((seat) => seat.id === seat2.id)!.userId = 2;
    cardTableStore.getSeats().find((seat) => seat.id === seat2.id)!.deckId = 2;
    await mockCardTableApi.setSeatDeck({
      id: created.table.id,
      seatId: seat1.id,
      deckId: 2,
      expectedVersion: 1,
    });
    const started = await mockCardTableApi.startTable({
      id: created.table.id,
      expectedVersion: 2,
    });
    expect(started.table.status).toBe('running');
    const hand = started.zones.find((zone) => zone.seatId === seat1.id && zone.code === 'hand')!;
    expect(hand.count).toBe(3);
    const board = started.zones.find((zone) => zone.seatId === null && zone.code === 'board')!;
    expect(board.cards).toEqual([]);
    expect(started.zones.some((zone) => zone.kind === 'stack')).toBe(false);
  });

  it('removeSeat удаляет setup только удаляемого стула', async () => {
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Стол',
      seats: [{}, { reservedUserId: 2 }, {}],
    });
    const tableId = created.table.id;
    const seat1 = created.seats[0]!;
    const seat2 = created.seats[1]!;
    const seat3 = created.seats[2]!;
    cardTableStore.replaceSetupChoices([
      { tableId, seatId: seat1.id, scopeKey: `seat:${seat1.id}`, zoneCode: 'hero', definitionId: 1, position: 0 },
      { tableId, seatId: seat2.id, scopeKey: `seat:${seat2.id}`, zoneCode: 'hero', definitionId: 1, position: 0 },
      { tableId, seatId: seat3.id, scopeKey: `seat:${seat3.id}`, zoneCode: 'hero', definitionId: 1, position: 0 },
    ]);
    await mockCardTableApi.removeSeat({ id: tableId, seatId: seat3.id, expectedVersion: 1 });
    const seatIds = cardTableStore
      .getSetupChoices()
      .map((row) => row.seatId)
      .sort();
    expect(seatIds).toEqual([seat1.id, seat2.id]);
  });

  it('stale setup отклоняется стартом, общая колода раздаётся в чужую руку', async () => {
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
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Стол',
      seats: [{}, { reservedUserId: 2 }],
    });
    const tableId = created.table.id;
    const seat1 = created.seats[0]!;
    const seat2 = created.seats[1]!;
    cardTableStore.getSeats().find((seat) => seat.id === seat2.id)!.userId = 2;
    cardTableStore.getSeats().find((seat) => seat.id === seat2.id)!.deckId = 1;
    await mockCardTableApi.setSeatDeck({ id: tableId, seatId: seat1.id, deckId: 1, expectedVersion: 1 });
    await mockCardTableApi.setSeatSetup({
      id: tableId,
      seatId: seat1.id,
      zones: [{ zoneCode: 'hero', definitionIds: [1] }],
      expectedVersion: 2,
    });
    cardTableStore.replaceSetupChoices([
      ...cardTableStore.getSetupChoices(),
      {
        tableId,
        seatId: seat2.id,
        scopeKey: `seat:${seat2.id}`,
        zoneCode: 'hero',
        definitionId: 1,
        position: 0,
      },
    ]);
    await mockCardTableApi.setTableSetup({
      id: tableId,
      zones: [{ zoneCode: 'shared_deck', definitionIds: [1] }],
      expectedVersion: 3,
    });
    const started = await mockCardTableApi.startTable({ id: tableId, expectedVersion: 4 });
    const shared = started.zones.find((zone) => zone.seatId === null && zone.code === 'shared_deck')!;
    expect(shared.cards).toHaveLength(1);
    expect(shared.cards[0]!.faceUp).toBe(false);
    expect(shared.cards[0]!.controllerSeatId).toBeNull();
    const sharedCardId = shared.cards[0]!.id;
    const dealt = await mockCardTableApi.dealFromSharedDeck({
      id: tableId,
      deckZoneId: shared.id,
      targetZoneId: started.zones.find((zone) => zone.seatId === seat2.id && zone.code === 'hand')!.id,
      expectedVersion: started.table.version,
    });
    const sharedAfter = dealt.zones.find((zone) => zone.id === shared.id)!;
    expect(sharedAfter.count).toBe(0);
    const moved = cardTableStore.getInstances().find((card) => card.id === sharedCardId)!;
    expect(moved.controllerSeatId).toBe(seat2.id);
    expect(moved.ownerSeatId).toBeNull();
    await expect(
      mockCardTableApi.dealFromSharedDeck({
        id: tableId,
        deckZoneId: shared.id,
        targetZoneId: started.zones.find((zone) => zone.seatId === seat1.id && zone.code === 'hand')!.id,
        expectedVersion: dealt.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'targetZoneId' } });

    // Stale-строка setup (зона перестала быть manual) отклоняется стартом.
    const stale = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Stale',
      seats: [{}, { reservedUserId: 2 }],
    });
    const staleSeat2 = stale.seats[1]!;
    cardTableStore.getSeats().find((seat) => seat.id === stale.seats[0]!.id)!.deckId = 1;
    cardTableStore.getSeats().find((seat) => seat.id === staleSeat2.id)!.userId = 2;
    cardTableStore.getSeats().find((seat) => seat.id === staleSeat2.id)!.deckId = 1;
    cardTableStore.replaceSetupChoices([
      {
        tableId: stale.table.id,
        seatId: stale.seats[0]!.id,
        scopeKey: `seat:${stale.seats[0]!.id}`,
        zoneCode: 'hero',
        definitionId: 1,
        position: 0,
      },
      {
        tableId: stale.table.id,
        seatId: staleSeat2.id,
        scopeKey: `seat:${staleSeat2.id}`,
        zoneCode: 'hero',
        definitionId: 1,
        position: 0,
      },
    ]);
    rulesetStore.mutate((records) =>
      records.map((record) => {
        if (record.code !== 'dki') return record;
        const manifest = structuredClone(record.manifest);
        const hero = manifest.modes[0]!.zones.find((zone) => zone.code === 'hero');
        if (hero) hero.starting = { source: 'none' };
        manifest.modes[0]!.zones = manifest.modes[0]!.zones.filter((zone) => zone.code !== 'shared_deck');

        return { ...record, manifest };
      }),
    );
    await expect(mockCardTableApi.startTable({ id: stale.table.id, expectedVersion: 1 })).rejects.toMatchObject({
      code: 'CARD_INVALID',
      details: { field: 'zones.seat.hero' },
    });
  });

  it('счётчики: все цели, токены/лимиты, права, скрытые цели и табличная нормализация', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const version = detail.table.version;
    const stack = detail.zones.find((zone) => zone.kind === 'stack')!;
    const ownGrave = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'graveyard')!;
    const foreignHand = detail.zones.find((zone) => zone.seatId === 2 && zone.kind === 'hand')!;
    const card = stack.cards[0]!;
    let next = await mockCardTableApi.setCounter({
      id: 1,
      targetType: 'table',
      type: '+1/+1',
      count: 2,
      expectedVersion: version,
    });
    expect(next.table.version).toBe(version + 1);
    expect(next.table.counters.find((counter) => counter.type === '+1/+1')?.count).toBe(2);
    next = await mockCardTableApi.setCounter({
      id: 1,
      targetType: 'card',
      targetId: card.id,
      type: 'shield',
      count: 0,
      expectedVersion: next.table.version,
    });
    const updatedCard = next.zones.flatMap((zone) => zone.cards).find((entry) => entry.id === card.id)!;
    expect(updatedCard.counters.find((counter) => counter.type === 'shield')?.count).toBe(0);
    await expect(
      mockCardTableApi.adjustCounter({
        id: 1,
        targetType: 'card',
        targetId: card.id,
        type: 'shield',
        delta: -1,
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'count' } });
    next = await mockCardTableApi.adjustCounter({
      id: 1,
      targetType: 'card',
      targetId: card.id,
      type: 'shield',
      delta: 2,
      expectedVersion: next.table.version,
    });
    expect(
      next.zones
        .flatMap((zone) => zone.cards)
        .find((entry) => entry.id === card.id)!
        .counters.find((counter) => counter.type === 'shield')?.count,
    ).toBe(2);
    await expect(
      mockCardTableApi.setCounter({
        id: 1,
        targetType: 'table',
        targetId: 99,
        type: 'hp',
        count: 1,
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'targetId' } });
    await expect(
      mockCardTableApi.setCounter({
        id: 1,
        targetType: 'seat',
        targetId: 2,
        type: 'mana',
        count: 1,
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED', details: { field: 'targetId' } });
    await expect(
      mockCardTableApi.setCounter({
        id: 1,
        targetType: 'zone',
        targetId: foreignHand.id,
        type: 'shield',
        count: 1,
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED', details: { field: 'targetId' } });
    await expect(
      mockCardTableApi.setCounter({
        id: 1,
        targetType: 'card',
        targetId: card.id,
        type: 'unknown_type',
        count: 1,
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'type' } });
    next = await mockCardTableApi.removeCounter({
      id: 1,
      targetType: 'card',
      targetId: card.id,
      type: 'shield',
      expectedVersion: next.table.version,
    });
    expect(
      next.zones
        .flatMap((zone) => zone.cards)
        .find((entry) => entry.id === card.id)!
        .counters.some((counter) => counter.type === 'shield'),
    ).toBe(false);
    const afterRemove = await mockCardTableApi.removeCounter({
      id: 1,
      targetType: 'card',
      targetId: card.id,
      type: 'shield',
      expectedVersion: next.table.version,
    });
    expect(afterRemove.table.version).toBe(next.table.version + 1);
    expect(ownGrave.counters).toEqual([{ type: 'shield', count: 2 }]);
    void detail;
  });

  it('оверрайды: типы полей, image-файл, маркер токена, скрытие и отсутствие автоснятия', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const card = detail.zones.flatMap((zone) => zone.cards).find((entry) => entry.id === 6)!;
    let next = await mockCardTableApi.setOverride({
      id: 1,
      cardId: card.id,
      field: 'wall',
      value: 7,
      until: 'turn',
      expectedVersion: detail.table.version,
    });
    let updated = next.zones.flatMap((zone) => zone.cards).find((entry) => entry.id === card.id)!;
    expect(updated.overrides.find((override) => override.field === 'wall')?.value).toBe(7);
    await expect(
      mockCardTableApi.setOverride({
        id: 1,
        cardId: card.id,
        field: 'wall',
        value: '7' as never,
        until: 'turn',
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'value' } });
    await expect(
      mockCardTableApi.setOverride({
        id: 1,
        cardId: card.id,
        field: 'wall',
        value: null as never,
        until: 'turn',
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'value' } });
    next = await mockCardTableApi.setOverride({
      id: 1,
      cardId: card.id,
      field: 'tags',
      value: [' некроконструкт ', 'некроконструкт', 'стена'],
      until: 'round',
      expectedVersion: next.table.version,
    });
    updated = next.zones.flatMap((zone) => zone.cards).find((entry) => entry.id === card.id)!;
    expect(updated.overrides.find((override) => override.field === 'tags')?.value).toEqual(['некроконструкт', 'стена']);
    await expect(
      mockCardTableApi.setOverride({
        id: 1,
        cardId: card.id,
        field: 'destroy_at_turn_end',
        value: true,
        until: 'end_of_turn',
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'field' } });
    const token = detail.zones.flatMap((zone) => zone.cards).find((entry) => entry.isToken)!;
    next = await mockCardTableApi.setOverride({
      id: 1,
      cardId: token.id,
      field: 'destroy_at_turn_end',
      value: true,
      until: 'end_of_turn',
      expectedVersion: next.table.version,
    });
    const updatedToken = next.zones.flatMap((zone) => zone.cards).find((entry) => entry.id === token.id)!;
    expect(updatedToken.overrides.find((override) => override.field === 'destroy_at_turn_end')?.value).toBe(true);
    await expect(
      mockCardTableApi.setOverride({
        id: 1,
        cardId: token.id,
        field: 'destroy_at_turn_end',
        value: 'yes' as never,
        until: 'end_of_turn',
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'value' } });
    await expect(
      mockCardTableApi.setOverride({
        id: 1,
        cardId: 8,
        field: 'wall',
        value: 1,
        until: 'turn',
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED', details: { field: 'cardId' } });
    next = await mockCardTableApi.setTurn({ id: 1, targetSeatId: 2, expectedVersion: next.table.version });
    expect(
      next.zones
        .flatMap((zone) => zone.cards)
        .find((entry) => entry.id === token.id)!
        .overrides.some((override) => override.field === 'destroy_at_turn_end'),
    ).toBe(true);
    next = await mockCardTableApi.removeOverride({
      id: 1,
      cardId: card.id,
      field: 'wall',
      expectedVersion: next.table.version,
    });
    expect(
      next.zones
        .flatMap((zone) => zone.cards)
        .find((entry) => entry.id === card.id)!
        .overrides.some((override) => override.field === 'wall'),
    ).toBe(false);
    const absent = await mockCardTableApi.removeOverride({
      id: 1,
      cardId: card.id,
      field: 'wall',
      expectedVersion: next.table.version,
    });
    expect(absent.table.version).toBe(next.table.version + 1);
    void detail;
  });

  it('связи: attach/embed, дубли, цикл, скрытый конец, позиция и удаление', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const card3 = detail.zones.flatMap((zone) => zone.cards).find((entry) => entry.id === 3)!;
    const card4 = detail.zones.flatMap((zone) => zone.cards).find((entry) => entry.id === 4)!;
    let next = await mockCardTableApi.linkCard({
      id: 1,
      parentInstanceId: card3.id,
      childInstanceId: card4.id,
      kind: 'embed',
      expectedVersion: detail.table.version,
    });
    expect(next.links.some((link) => link.parentInstanceId === card3.id && link.childInstanceId === card4.id)).toBe(
      true,
    );
    await expect(
      mockCardTableApi.linkCard({
        id: 1,
        parentInstanceId: card3.id,
        childInstanceId: card4.id,
        kind: 'embed',
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'childInstanceId' } });
    await expect(
      mockCardTableApi.linkCard({
        id: 1,
        parentInstanceId: card3.id,
        childInstanceId: card3.id,
        kind: 'attach',
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'childInstanceId' } });
    const card1 = detail.zones.flatMap((zone) => zone.cards).find((entry) => entry.id === 1)!;
    await expect(
      mockCardTableApi.linkCard({
        id: 1,
        parentInstanceId: card3.id,
        childInstanceId: card1.id,
        kind: 'attach',
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'childInstanceId' } });
    await expect(
      mockCardTableApi.linkCard({
        id: 1,
        parentInstanceId: card1.id,
        childInstanceId: 8,
        kind: 'attach',
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED', details: { field: 'childInstanceId' } });
    await expect(
      mockCardTableApi.linkCard({
        id: 1,
        parentInstanceId: card3.id,
        childInstanceId: card4.id,
        kind: 'attach',
        position: 1000001,
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'position' } });
    const linkId = next.links.find(
      (link) => link.parentInstanceId === card3.id && link.childInstanceId === card4.id,
    )!.id;
    next = await mockCardTableApi.unlinkCard({ id: 1, linkId, expectedVersion: next.table.version });
    expect(next.links.some((link) => link.id === linkId)).toBe(false);
    await expect(
      mockCardTableApi.unlinkCard({ id: 1, linkId, expectedVersion: next.table.version }),
    ).rejects.toMatchObject({ code: 'CARD_NOT_FOUND' });
    void detail;
  });

  it('фишки: создание из определения/копии, XOR, overrides, convert/delete с чисткой', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const ownHand = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'hand')!;
    const ownGrave = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'graveyard')!;
    const ownDeck = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'deck')!;
    await expect(
      mockCardTableApi.createToken({
        id: 1,
        targetZoneId: ownGrave.id,
        expectedVersion: detail.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'definitionId' } });
    await expect(
      mockCardTableApi.createToken({
        id: 1,
        definitionId: 1,
        sourceInstanceId: 3,
        targetZoneId: ownGrave.id,
        expectedVersion: detail.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'sourceInstanceId' } });
    await expect(
      mockCardTableApi.createToken({
        id: 1,
        definitionId: 1,
        targetZoneId: ownDeck.id,
        expectedVersion: detail.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'targetZoneId' } });
    let next = await mockCardTableApi.createToken({
      id: 1,
      definitionId: 3,
      targetZoneId: ownHand.id,
      overrides: [
        { field: 'wall', value: 9, until: 'turn' },
        { field: 'destroy_at_turn_end', value: true, until: 'end_of_turn' },
      ],
      expectedVersion: detail.table.version,
    });
    const created = next.zones.find((zone) => zone.id === ownHand.id)!.cards.find((card) => card.isToken)!;
    expect(created.faceUp).toBe(false);
    expect(created.controllerSeatId).toBe(1);
    expect(created.sourceInstanceId).toBeNull();
    expect(created.overrides.map((override) => override.field)).toEqual(['destroy_at_turn_end', 'wall']);
    await expect(
      mockCardTableApi.createToken({
        id: 1,
        definitionId: 3,
        targetZoneId: ownGrave.id,
        overrides: [
          { field: 'wall', value: 1, until: 'turn' },
          { field: 'wall', value: 2, until: 'turn' },
        ],
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'overrides.1.field' } });
    const copy = await mockCardTableApi.createToken({
      id: 1,
      sourceInstanceId: created.id,
      targetZoneId: ownGrave.id,
      expectedVersion: next.table.version,
    });
    const copied = copy.zones.flatMap((zone) => zone.cards).find((card) => card.sourceInstanceId === created.id)!;
    expect(copied.definitionId).toBe(3);
    next = await mockCardTableApi.setCounter({
      id: 1,
      targetType: 'card',
      targetId: created.id,
      type: 'shield',
      count: 2,
      expectedVersion: copy.table.version,
    });
    next = await mockCardTableApi.linkCard({
      id: 1,
      parentInstanceId: 3,
      childInstanceId: created.id,
      kind: 'attach',
      expectedVersion: next.table.version,
    });
    next = await mockCardTableApi.deleteToken({
      id: 1,
      cardId: created.id,
      expectedVersion: next.table.version,
    });
    expect(next.zones.flatMap((zone) => zone.cards).some((card) => card.id === created.id)).toBe(false);
    expect(next.links.some((link) => link.parentInstanceId === created.id || link.childInstanceId === created.id)).toBe(
      false,
    );
    const remainingCopy = next.zones.flatMap((zone) => zone.cards).find((card) => card.id === copied.id)!;
    expect(remainingCopy.sourceInstanceId).toBeNull();
    const fixtureToken = detail.zones.flatMap((zone) => zone.cards).find((card) => card.isToken)!;
    await expect(
      mockCardTableApi.deleteToken({
        id: 1,
        cardId: 3,
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'cardId' } });
    const converted = await mockCardTableApi.convertToken({
      id: 1,
      cardId: fixtureToken.id,
      expectedVersion: next.table.version,
    });
    const convertedCard = converted.zones.flatMap((zone) => zone.cards).find((card) => card.id === fixtureToken.id)!;
    expect(convertedCard.isToken).toBe(false);
    expect(convertedCard.sourceInstanceId).toBeNull();
    expect(convertedCard.overrides.some((override) => override.field === 'destroy_at_turn_end')).toBe(false);
  });

  it('стек LIFO, stackToGraveyard с проверкой доступа, прогресс и массовые команды', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const stack = detail.zones.find((zone) => zone.kind === 'stack')!;
    const ownGrave = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'graveyard')!;
    const ownHand = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'hand')!;
    const card3 = ownGrave.cards.find((card) => card.id === 3)!;
    const card4 = ownGrave.cards.find((card) => card.id === 4)!;
    await expect(
      mockCardTableApi.pushToStack({
        id: 1,
        cardId: card3.id,
        stackZoneId: stack.id,
        expectedVersion: detail.table.version,
      }),
    ).resolves.toMatchObject({ table: { version: detail.table.version + 1 } });
    let next = await mockCardTableApi.getTable(1);
    next = await mockCardTableApi.pushToStack({
      id: 1,
      cardId: card4.id,
      stackZoneId: stack.id,
      expectedVersion: next.table.version,
    });
    let stackAfter = next.zones.find((zone) => zone.kind === 'stack')!;
    expect(stackAfter.cards.map((card) => card.id)).toEqual([1, 3, 4]);
    await expect(
      mockCardTableApi.pushToStack({
        id: 1,
        cardId: card4.id,
        stackZoneId: stack.id,
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'stackZoneId' } });
    await expect(
      mockCardTableApi.moveCard({
        id: 1,
        cardId: 1,
        targetZoneId: stack.id,
        targetPosition: 0,
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'targetPosition' } });
    await expect(
      mockCardTableApi.moveCard({
        id: 1,
        cardId: 1,
        targetZoneId: ownGrave.id,
        targetPosition: 0,
        expectedVersion: next.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'cardId' } });
    next = await mockCardTableApi.popFromStack({
      id: 1,
      stackZoneId: stack.id,
      targetZoneId: ownGrave.id,
      expectedVersion: next.table.version,
    });
    stackAfter = next.zones.find((zone) => zone.kind === 'stack')!;
    expect(stackAfter.cards.map((card) => card.id)).toEqual([1, 3]);

    // Скрытая карта в стеке запрещает stackToGraveyard без частичного переноса.
    const hiddenId = cardTableStore.nextInstanceId();
    cardTableStore.replaceInstances([
      ...cardTableStore.getInstances(),
      {
        id: hiddenId,
        zoneId: stack.id,
        definitionId: 1,
        sourceInstanceId: null,
        ownerSeatId: 2,
        controllerSeatId: 2,
        faceUp: false,
        rotated: false,
        isToken: false,
        position: stackAfter.cards.length,
      },
    ]);
    const withHidden = await mockCardTableApi.getTable(1);
    await expect(
      mockCardTableApi.stackToGraveyard({
        id: 1,
        stackZoneId: stack.id,
        graveyardZoneId: ownGrave.id,
        expectedVersion: withHidden.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED', details: { field: 'stackZoneId' } });
    const unchanged = await mockCardTableApi.getTable(1);
    expect(unchanged.table.version).toBe(withHidden.table.version);
    expect(unchanged.zones.find((zone) => zone.id === stack.id)!.count).toBe(
      withHidden.zones.find((zone) => zone.id === stack.id)!.count,
    );
    cardTableStore.replaceInstances(cardTableStore.getInstances().filter((card) => card.id !== hiddenId));

    const beforeClear = await mockCardTableApi.getTable(1);
    next = await mockCardTableApi.stackToGraveyard({
      id: 1,
      stackZoneId: stack.id,
      graveyardZoneId: ownGrave.id,
      expectedVersion: beforeClear.table.version,
    });
    expect(next.zones.find((zone) => zone.id === stack.id)!.count).toBe(0);
    expect(next.zones.find((zone) => zone.id === ownGrave.id)!.count).toBeGreaterThan(
      beforeClear.zones.find((zone) => zone.id === ownGrave.id)!.count,
    );
    const emptyClear = await mockCardTableApi.stackToGraveyard({
      id: 1,
      stackZoneId: stack.id,
      graveyardZoneId: ownGrave.id,
      expectedVersion: next.table.version,
    });
    expect(emptyClear.table.version).toBe(next.table.version + 1);

    next = await mockCardTableApi.setRound({ id: 1, round: 3, expectedVersion: emptyClear.table.version });
    expect(next.table.round).toBe(3);
    next = await mockCardTableApi.setPhase({ id: 1, phase: ' main ', expectedVersion: next.table.version });
    expect(next.table.phase).toBe('main');
    await expect(
      mockCardTableApi.setRound({ id: 1, round: -1, expectedVersion: next.table.version }),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'round' } });

    const handCard = ownHand.cards[0]!;
    cardTableStore.getInstances().find((card) => card.id === handCard.id)!.rotated = true;
    const foreignCard = cardTableStore.getInstances().find((card) => card.zoneId === 15)!;
    foreignCard.rotated = true;
    const beforeUntap = await mockCardTableApi.getTable(1);
    const untapped = await mockCardTableApi.untapMine({
      id: 1,
      expectedVersion: beforeUntap.table.version,
    });
    expect(untapped.table.version).toBe(beforeUntap.table.version + 1);
    expect(cardTableStore.getInstances().find((card) => card.id === handCard.id)!.rotated).toBe(false);
    expect(cardTableStore.getInstances().find((card) => card.id === foreignCard.id)!.rotated).toBe(true);

    const beforeReset = await mockCardTableApi.getTable(1);
    const reset = await mockCardTableApi.resetHand({
      id: 1,
      handZoneId: ownHand.id,
      graveyardZoneId: ownGrave.id,
      expectedVersion: beforeReset.table.version,
    });
    expect(reset.table.version).toBe(beforeReset.table.version + 1);
    expect(reset.zones.find((zone) => zone.id === ownHand.id)!.count).toBe(0);
    const moved = reset.zones.find((zone) => zone.id === ownGrave.id)!.cards.filter((card) => card.id === handCard.id);
    expect(moved).toHaveLength(1);
    expect(moved[0]!.controllerSeatId).toBe(1);
    expect(moved[0]!.faceUp).toBe(false);
    await expect(
      mockCardTableApi.resetHand({
        id: 1,
        handZoneId: ownHand.id,
        graveyardZoneId: detail.zones.find((zone) => zone.seatId === 2 && zone.kind === 'graveyard')!.id,
        expectedVersion: reset.table.version,
      }),
    ).rejects.toMatchObject({ code: 'CARD_TABLE_DENIED' });
  });

  it('mock-валидация image-оверрайда проверяет активность файла мок-файлов', async () => {
    const manifest = rulesetStore.getByCode('duel')!.manifest;
    const table = cardTableStore.getTables().find((entry) => entry.id === 1)!;
    const valid = await mockCardTableValidation.validateOverride(table, manifest, 7, false, 'portrait', 3, 'turn');
    expect(valid).toEqual({ field: 'portrait', value: 3, until: 'turn' });
    for (const bad of [1, 999, '3', 0]) {
      await expect(
        mockCardTableValidation.validateOverride(table, manifest, 7, false, 'portrait', bad, 'turn'),
      ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'value' } });
    }
    await expect(
      mockCardTableValidation.validateOverride(table, manifest, 7, false, 'portrait', 3, ' '),
    ).rejects.toMatchObject({ code: 'CARD_INVALID', details: { field: 'until' } });
  });

  it('mock-журнал: create/join/leave/delete создают card_table чат, ведут членство и prune до хоста', async () => {
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Журнал',
      seats: [{}, {}],
    });
    const chatId = created.table.chatId;
    expect(typeof chatId).toBe('number');
    if (chatId === null) throw new Error('chatId expected');
    let chats = await mockGetChats();
    let chat = chats.find((entry) => entry.id === chatId);
    expect(chat?.type).toBe('card_table');
    expect(chat?.name).toBe('Журнал');
    expect(chat?.members.map((member) => member.userId)).toContain(1);
    let messages = await mockGetMessages(chatId, 100, 0);
    expect(messages.map((message) => message.content)).toEqual(['Создаёт стол «Журнал»']);
    expect(messages[0]?.attachments).toEqual([{ type: 'card_table', payload: { tableId: created.table.id } }]);

    const openTable = await mockCardTableApi.getTable(2);
    expect(openTable.table.chatId).toBeNull();
    const joined = await mockCardTableApi.joinTable({
      id: 2,
      seatId: 4,
      expectedVersion: openTable.table.version,
    });
    expect(typeof joined.table.chatId).toBe('number');
    const joinedChatId = joined.table.chatId;
    if (joinedChatId === null) throw new Error('chatId expected after join');
    chats = await mockGetChats();
    chat = chats.find((entry) => entry.id === joinedChatId);
    expect(chat?.members.map((member) => member.userId)).toEqual(expect.arrayContaining([1, 2]));
    messages = await mockGetMessages(joinedChatId, 100, 0);
    expect(messages[messages.length - 1]?.content).toBe('Занимает стул 2');

    const left = await mockCardTableApi.leaveTable({
      id: 2,
      expectedVersion: joined.table.version,
    });
    expect(left.access).toBe('open');
    expect(left.table.chatId).toBeNull();
    chats = await mockGetChats();
    chat = chats.find((entry) => entry.id === joinedChatId);
    expect(chat?.members.map((member) => member.userId)).toEqual([2]);
    messages = await mockGetMessages(joinedChatId, 100, 0);
    expect(messages[messages.length - 1]?.content).toBe('Освобождает стул 2');

    syncMockChatMembers(chatId, [1, 2]);
    await mockCardTableApi.deleteTable({ id: created.table.id, expectedVersion: created.table.version });
    chats = await mockGetChats();
    chat = chats.find((entry) => entry.id === chatId);
    expect(chat?.members.map((member) => member.userId)).toEqual([1]);
    messages = await mockGetMessages(chatId, 100, 0);
    expect(messages[messages.length - 1]?.content).toBe('Отменяет стол «Журнал»');
  });

  it('mock-журнал: move/rotate/flip публичной карты пишут имя и cardId, скрытой — абстрактно', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const publicZone = detail.zones.find((zone) => zone.seatId === 1 && zone.code === 'graveyard')!;
    const publicCard = publicZone.cards.find(
      (card) => !card.hidden && card.faceUp && card.controllerSeatId === 1 && card.definition !== null,
    )!;
    const publicName = publicCard.definition?.name ?? '';
    expect(publicName).not.toBe('');

    const rotated = await mockCardTableApi.rotateCard({
      id: 1,
      cardId: publicCard.id,
      rotated: true,
      expectedVersion: detail.table.version,
    });
    const chatId = rotated.table.chatId;
    if (chatId === null) throw new Error('chatId expected');
    let messages = await mockGetMessages(chatId, 100, 0);
    expect(messages[messages.length - 1]?.content).toBe(`Поворачивает карту «${publicName}»`);
    expect(messages[messages.length - 1]?.attachments[0]?.payload).toEqual({
      tableId: 1,
      cardId: publicCard.id,
    });

    const flippedDown = await mockCardTableApi.flipCard({
      id: 1,
      cardId: publicCard.id,
      faceUp: false,
      expectedVersion: rotated.table.version,
    });
    messages = await mockGetMessages(chatId, 100, 0);
    expect(messages[messages.length - 1]?.content).toBe('Переворачивает карту');
    expect(Object.keys((messages[messages.length - 1]?.attachments[0]?.payload ?? {}) as object)).toEqual(['tableId']);

    const flippedUp = await mockCardTableApi.flipCard({
      id: 1,
      cardId: publicCard.id,
      faceUp: true,
      expectedVersion: flippedDown.table.version,
    });
    messages = await mockGetMessages(chatId, 100, 0);
    expect(messages[messages.length - 1]?.content).toBe(`Переворачивает карту «${publicName}» лицом вверх`);
    expect(messages[messages.length - 1]?.attachments[0]?.payload).toEqual({
      tableId: 1,
      cardId: publicCard.id,
    });

    const current = await mockCardTableApi.getTable(1);
    const targetPosition =
      current.zones.find((zone) => zone.id === publicZone.id)!.cards[0]?.id === publicCard.id ? 1 : 0;
    const moved = await mockCardTableApi.moveCard({
      id: 1,
      cardId: publicCard.id,
      targetZoneId: publicZone.id,
      targetPosition,
      expectedVersion: flippedUp.table.version,
    });
    messages = await mockGetMessages(chatId, 100, 0);
    expect(messages[messages.length - 1]?.content).toBe(`Перемещает карту «${publicName}»`);
    expect(messages[messages.length - 1]?.attachments[0]?.payload).toEqual({
      tableId: 1,
      cardId: publicCard.id,
    });

    const hiddenRotated = await mockCardTableApi.rotateCard({
      id: 1,
      cardId: 5,
      rotated: true,
      expectedVersion: moved.table.version,
    });
    expect(hiddenRotated.table.version).toBe(moved.table.version + 1);
    messages = await mockGetMessages(chatId, 100, 0);
    expect(messages[messages.length - 1]?.content).toBe('Поворачивает карту');
    expect(Object.keys((messages[messages.length - 1]?.attachments[0]?.payload ?? {}) as object)).toEqual(['tableId']);
  });

  it('mock-журнал: delete без chatId не создаёт чат, reset удаляет созданные, адаптер шлёт {userId, role}', async () => {
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Без чата',
      seats: [{}, {}],
    });
    const chatId = created.table.chatId;
    if (chatId === null) throw new Error('chatId expected');
    const table = cardTableStore.getTables().find((entry) => entry.id === created.table.id)!;
    table.chatId = null;
    const before = await mockGetChats();
    await mockCardTableApi.deleteTable({ id: created.table.id, expectedVersion: created.table.version });
    const after = await mockGetChats();
    expect(after).toHaveLength(before.length);

    const typedId = mockCreateTypedChat('card_table', 'Адаптер', [1]);
    syncMockChatMembers(typedId, [1, 2]);
    const typed = (await mockGetChats()).find((entry) => entry.id === typedId);
    expect(typed?.members.map((member) => ({ userId: member.userId, role: member.role }))).toEqual(
      expect.arrayContaining([
        { userId: 1, role: 'member' },
        { userId: 2, role: 'member' },
      ]),
    );
    mockDeleteChat(typedId);

    const another = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Сброс',
      seats: [{}, {}],
    });
    const anotherChatId = another.table.chatId;
    if (anotherChatId === null) throw new Error('chatId expected');
    resetMockCardTableApi();
    const resetChats = await mockGetChats();
    expect(resetChats.some((entry) => entry.id === anotherChatId)).toBe(false);
    expect(resetChats.some((entry) => entry.id === chatId)).toBe(false);
  });
});
