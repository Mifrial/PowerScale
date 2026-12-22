import { beforeEach, describe, expect, it } from 'vitest';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { resetMockRulesets } from '@/modules/Cards/Card/Mock/rulesetStore';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';
import { resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { mockCardTableApi, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { TableStatus } from '@/modules/Cards/CardTable/Enum/TableStatus';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';

beforeEach(() => {
  resetMockCardTableApi();
  resetMockCardDeckApi();
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
});

function makeSeat(overrides: Partial<CardTableSeat> = {}): CardTableSeat {
  return {
    id: 1,
    position: 1,
    userId: 1,
    reservedUserId: null,
    deckId: 1,
    isHost: true,
    handCount: 0,
    counters: [],
    ...overrides,
  };
}

function makeCard(overrides: Partial<CardInstanceView> = {}): CardInstanceView {
  return {
    id: 1,
    zoneId: 1,
    definitionId: 10,
    sourceInstanceId: null,
    ownerSeatId: 1,
    controllerSeatId: 1,
    faceUp: true,
    rotated: false,
    isToken: false,
    position: 0,
    hidden: false,
    definition: {
      id: 10,
      setId: 1,
      ruleset: 'dki',
      form: 'typed',
      types: ['creature'],
      name: 'Тестовая карта',
      fields: {},
      imageId: null,
      active: true,
      createdAt: 0,
      updatedAt: 0,
    },
    counters: [],
    overrides: [],
    ...overrides,
  };
}

function makeZone(overrides: Partial<CardTableZone> = {}): CardTableZone {
  return {
    id: 1,
    seatId: 1,
    code: 'hand',
    title: 'Рука',
    scope: 'seat',
    kind: 'hand',
    visibility: 'private',
    ownerOnly: true,
    active: true,
    publicFace: false,
    position: 0,
    count: 0,
    hidden: false,
    counters: [],
    cards: [],
    ...overrides,
  };
}

function makeDetail(overrides: Partial<CardTableDetail> = {}): CardTableDetail {
  return {
    table: {
      id: 1,
      hostId: 1,
      ruleset: 'dki',
      mode: 'commander',
      hotSeat: false,
      name: 'Стол',
      status: 'running' as TableStatus,
      version: 1,
      chatId: null,
      turnSeatId: 1,
      round: 1,
      phase: 'Фаза',
      createdAt: 0,
      updatedAt: 0,
      counters: [],
    },
    manifest: { code: 'dki', title: 'DKI', modes: [], types: [], tokenTypes: [] },
    seats: [],
    setup: null,
    mySeatId: 1,
    access: 'host',
    zones: [],
    links: [],
    ...overrides,
  };
}

describe('CardTableBoardService: раскладка', () => {
  it('обычный стол: активный стул отделён от оппонентов, общие зоны в центре', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const layout = cardTableBoardService.getLayout(detail, 1);
    expect(layout.activeSeat?.seat.id).toBe(1);
    expect(layout.activeSeat?.isActive).toBe(true);
    expect(layout.opponents.map((entry) => entry.seat.id)).toEqual([2]);
    expect(layout.opponents.some((entry) => entry.seat.id === 1)).toBe(false);
    expect(layout.table.stackZones.map((zone) => zone.id)).toEqual([10]);
    expect(layout.isReadOnly).toBe(false);
    expect(layout.isCurrentTurn).toBe(true);
    expect(layout.activeSeatLabel).toBe('Ваш стул: 1');
    expect(layout.turnLabel).toBe('Ход: Стул 1');
    expect(layout.hasActiveSeat).toBe(true);
  });

  it.each([2, 3, 5, 6])('хот-сит на %i стульев: активный запрошенный, остальные оппоненты', async (seats) => {
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: `Хот-сит ${seats}`,
      hotSeat: true,
      seats: Array.from({ length: seats }, () => ({})),
    });
    const active = created.seats[Math.min(1, created.seats.length - 1)]!;
    const detail = await mockCardTableApi.getTable(created.table.id, active.id);
    const layout = cardTableBoardService.getLayout(detail, 1);
    expect(layout.activeSeat?.seat.id).toBe(active.id);
    expect(layout.opponents).toHaveLength(seats - 1);
    expect(layout.opponents.map((entry) => entry.seat.id)).not.toContain(active.id);
    expect(layout.isHotSeat).toBe(true);
    expect(layout.activeSeatLabel).toBe(`Вы: Стул ${active.position}`);
  });

  it('без активного стула доска не падает и сохраняет табличные зоны', () => {
    const detail = makeDetail({
      seats: [],
      mySeatId: null,
      zones: [makeZone({ id: 7, seatId: null, scope: 'table', title: 'Стек', kind: 'stack', position: 0 })],
    });
    const layout = cardTableBoardService.getLayout(detail, 999);
    expect(layout.activeSeat).toBeNull();
    expect(layout.hasActiveSeat).toBe(false);
    expect(layout.activeSeatLabel).toBe('Наблюдатель');
    expect(layout.table.stackZones.map((zone) => zone.id)).toEqual([7]);
  });

  it('свободные пустые стулья не попадают в оппонентов обычного стола, в хот-сите видны все', () => {
    const seats = [
      makeSeat({ id: 1, position: 1 }),
      makeSeat({ id: 2, position: 2, userId: null }),
      makeSeat({ id: 3, position: 3, userId: 3 }),
    ];
    const normal = makeDetail({ seats });
    expect(cardTableBoardService.getLayout(normal, 1).opponents.map((entry) => entry.seat.id)).toEqual([3]);
    const hotSeat = makeDetail({ seats, table: { ...normal.table, hotSeat: true } });
    expect(cardTableBoardService.getLayout(hotSeat, 1).opponents.map((entry) => entry.seat.id)).toEqual([2, 3]);
  });

  it('группирует все ZoneKind по стулу и столу, сохраняет пустые и порядок, не теряет неожиданные зоны', () => {
    const zones = [
      makeZone({ id: 1, seatId: 1, kind: 'hand', title: 'Рука', position: 0, count: 2 }),
      makeZone({ id: 2, seatId: 1, kind: 'deck', title: 'Колода', position: 1 }),
      makeZone({ id: 3, seatId: 1, kind: 'graveyard', title: 'Кладбище', position: 2 }),
      makeZone({ id: 4, seatId: 1, kind: 'exile', title: 'Изгнание', position: 3 }),
      makeZone({ id: 5, seatId: 1, kind: 'battlefield', title: 'Поле', position: 4 }),
      makeZone({ id: 6, seatId: 1, kind: 'storage', title: 'Особое', position: 5 }),
      makeZone({ id: 7, seatId: 1, kind: 'battlefield', title: 'Второе поле', position: 6 }),
      makeZone({ id: 8, seatId: null, scope: 'table', kind: 'stack', title: 'Стек', position: 0 }),
      makeZone({ id: 9, seatId: null, scope: 'table', kind: 'hand', title: 'Общая рука', position: 1 }),
    ];
    const detail = makeDetail({ seats: [makeSeat()], zones });
    const layout = cardTableBoardService.getLayout(detail, 1);
    expect(layout.activeSeat?.handZones.map((zone) => zone.id)).toEqual([1]);
    expect(layout.activeSeat?.battlefieldZones.map((zone) => zone.id)).toEqual([5, 7]);
    expect(layout.activeSeat?.pileZones.map((zone) => zone.id)).toEqual([2, 3, 4, 6]);
    expect(layout.activeSeat?.groups.map((group) => group.kind)).toEqual([
      'hand',
      'deck',
      'graveyard',
      'exile',
      'battlefield',
      'storage',
    ]);
    expect(layout.table.otherZones.map((zone) => zone.id)).toEqual([9]);
    expect(layout.table.groups.map((group) => group.kind)).toEqual(['stack', 'hand']);
  });
});

describe('CardTableBoardService: лицо, верх и счётчики', () => {
  it('isCardFaceVisible: правило для hidden/faceUp/definition и своей руки', () => {
    const zone = makeZone({ kind: 'battlefield' });
    const hand = makeZone({ kind: 'hand' });
    expect(cardTableBoardService.isCardFaceVisible(zone, makeCard())).toBe(true);
    expect(cardTableBoardService.isCardFaceVisible({ ...zone, hidden: true }, makeCard())).toBe(false);
    expect(cardTableBoardService.isCardFaceVisible(zone, makeCard({ hidden: true }))).toBe(false);
    expect(cardTableBoardService.isCardFaceVisible(zone, makeCard({ faceUp: false }))).toBe(false);
    expect(cardTableBoardService.isCardFaceVisible(zone, makeCard({ definition: null }))).toBe(false);
    expect(cardTableBoardService.isCardFaceVisible({ ...zone, publicFace: true }, makeCard({ faceUp: false }))).toBe(
      true,
    );
    expect(cardTableBoardService.isCardFaceVisible(hand, makeCard({ faceUp: false }))).toBe(true);
    expect(cardTableBoardService.isCardFaceVisible({ ...hand, hidden: true }, makeCard({ faceUp: false }))).toBe(false);
  });

  it('верх стопки: колода первая, стек и кладбище последняя по позиции', () => {
    const cards = [
      makeCard({ id: 1, position: 2 }),
      makeCard({ id: 2, position: 0 }),
      makeCard({ id: 3, position: 1 }),
    ];
    expect(cardTableBoardService.getPileTopCard(makeZone({ kind: 'deck', cards }))?.id).toBe(2);
    expect(cardTableBoardService.getPileTopCard(makeZone({ kind: 'stack', cards }))?.id).toBe(1);
    expect(cardTableBoardService.getPileTopCard(makeZone({ kind: 'graveyard', cards }))?.id).toBe(1);
    expect(cardTableBoardService.getPileTopCard(makeZone({ kind: 'graveyard', cards: [] }))).toBeNull();
  });

  it('zone.count авторитетен, getZoneCards не достраивает недостающие карты', () => {
    const zone = makeZone({ count: 5, cards: [makeCard({ id: 1 })] });
    expect(cardTableBoardService.getZoneDisplayCount(zone)).toBe(5);
    expect(cardTableBoardService.getZoneCards(zone)).toHaveLength(1);
    expect(cardTableBoardService.getZoneCards(zone)[0]?.id).toBe(1);
  });

  it('рука: seat.handCount приоритетом, fallback по зонам, без задвоения', () => {
    const zones = [
      makeZone({ id: 1, seatId: 1, kind: 'hand', count: 2 }),
      makeZone({ id: 2, seatId: 1, kind: 'hand', count: 3 }),
    ];
    const seat = makeSeat({ handCount: 4 });
    const detail = makeDetail({ seats: [seat], zones });
    expect(cardTableBoardService.getSeatHandCount(detail, seat)).toBe(4);
    const fallbackSeat = { ...seat, handCount: undefined as unknown as number };
    expect(cardTableBoardService.getSeatHandCount(detail, fallbackSeat)).toBe(5);
  });

  it('активная рука: лишние рубашки считаются в компоненте руки, раскладка стула их не дублирует', () => {
    const zones = [makeZone({ id: 1, seatId: 1, kind: 'hand', count: 4, cards: [makeCard({ id: 1 })] })];
    const seat = makeSeat({ handCount: 4 });
    const detail = makeDetail({ seats: [seat], zones });
    expect(cardTableBoardService.getSeatLayout(detail, seat, 1, 'active').handCount).toBe(4);
  });

  it('завершённый стол read-only, но раскладка сохраняется', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const finished = await mockCardTableApi.finishTable({ id: 1, expectedVersion: detail.table.version });
    const layout = cardTableBoardService.getLayout(finished, 1);
    expect(layout.isReadOnly).toBe(true);
    expect(layout.activeSeat).not.toBeNull();
    expect(layout.table.stackZones).toHaveLength(1);
    const stack = finished.zones.find((zone) => zone.kind === 'stack')!;
    const top = cardTableBoardService.getPileTopCard(stack)!;
    expect(cardTableBoardService.getCardActions(finished, top, stack, 1).map((action) => action.id)).toEqual([
      'preview',
    ]);
  });

  it('вторая система правил раскладывается по kind/title, а не по кодам', () => {
    const duel = rulesetManifests.find((record) => record.code === 'duel')!.manifest;
    const detail = makeDetail({
      manifest: duel,
      seats: [makeSeat()],
      zones: [
        makeZone({ id: 1, kind: 'battlefield', title: 'Поле', position: 0 }),
        makeZone({ id: 2, kind: 'storage', title: 'Резерв', position: 1 }),
        makeZone({ id: 3, kind: 'graveyard', title: 'Сброс', position: 2 }),
      ],
    });
    const layout = cardTableBoardService.getLayout(detail, 1);
    expect(layout.activeSeat?.battlefieldZones.map((zone) => zone.title)).toEqual(['Поле']);
    expect(layout.activeSeat?.pileZones.map((zone) => zone.title)).toEqual(['Резерв', 'Сброс']);
  });
});

describe('CardTableBoardService: перемещение и действия', () => {
  function runningDetail(): CardTableDetail {
    const ownField = makeZone({ id: 1, seatId: 1, kind: 'battlefield', title: 'Поле', scope: 'seat', position: 3 });
    const ownHand = makeZone({ id: 2, seatId: 1, kind: 'hand', title: 'Рука', position: 0 });
    const ownDeck = makeZone({
      id: 3,
      seatId: 1,
      kind: 'deck',
      title: 'Колода',
      position: 1,
      count: 1,
      cards: [makeCard({ id: 20, zoneId: 3, position: 0 })],
    });
    const ownGrave = makeZone({ id: 4, seatId: 1, kind: 'graveyard', title: 'Кладбище', position: 2 });
    const stack = makeZone({
      id: 5,
      seatId: null,
      scope: 'table',
      kind: 'stack',
      title: 'Стек',
      ownerOnly: false,
      position: 4,
    });
    const foreignHand = makeZone({ id: 6, seatId: 2, kind: 'hand', title: 'Рука', hidden: true, position: 0 });
    const hiddenZone = makeZone({ id: 7, seatId: 1, kind: 'storage', title: 'Скрытая', hidden: true, position: 5 });
    const card = makeCard({ id: 10, zoneId: 1, position: 0 });
    ownField.cards = [card];
    ownField.count = 1;

    return makeDetail({
      seats: [makeSeat({ id: 1, position: 1 }), makeSeat({ id: 2, position: 2, userId: 2 })],
      mySeatId: 1,
      zones: [ownHand, ownDeck, ownGrave, ownField, stack, foreignHand, hiddenZone],
    });
  }

  it('валидные цели: без скрытых, чужих рук и исходной зоны; стек через push', () => {
    const detail = runningDetail();
    const card = detail.zones[3]!.cards[0]!;
    const targets = cardTableBoardService.getValidMoveTargets(detail, card, detail.zones[3]!, 1);
    const ids = targets.map((target) => target.zone.id).sort((left, right) => left - right);
    expect(ids).toEqual([2, 3, 4, 5]);
    expect(targets.find((target) => target.zone.id === 3)?.position).toBe(0);
    expect(targets.find((target) => target.zone.id === 4)?.position).toBe(0);
    expect(targets.find((target) => target.zone.id === 5)?.useStackPush).toBe(true);
    expect(cardTableBoardService.canDropOnZone(detail, detail.zones[5]!, 1)).toBe(false);
    expect(cardTableBoardService.canDropOnZone(detail, detail.zones[4]!, 1)).toBe(true);
  });

  it('resolveDropIndex: обычный, same-zone, fallback и колода', () => {
    const zone = makeZone({ kind: 'battlefield' });
    expect(cardTableBoardService.resolveDropIndex(zone, [1, 2, 3], 2, 9, false)).toBe(2);
    expect(cardTableBoardService.resolveDropIndex(zone, [1, 2, 3], 3, 2, true)).toBe(2);
    expect(cardTableBoardService.resolveDropIndex(zone, [1, 2, 3], 0, 2, true)).toBe(0);
    expect(cardTableBoardService.resolveDropIndex(zone, [1, 2, 3], -1, 9, false)).toBe(3);
    expect(cardTableBoardService.resolveDropIndex(zone, [1, 2, 3], Number.NaN, 9, false)).toBe(3);
    expect(cardTableBoardService.resolveDropIndex(zone, [1, 2, 3], 99, 9, false)).toBe(3);
    const deck = makeZone({ kind: 'deck' });
    expect(cardTableBoardService.resolveDropIndex(deck, [1, 2, 3], -1, 9, false)).toBe(0);
    expect(cardTableBoardService.resolveDropIndex(deck, [1, 2, 3], Number.NaN, 9, false)).toBe(0);
  });

  it('действия карты отражают права: своя рука с faceUp=false видна и даёт preview', () => {
    const detail = runningDetail();
    const field = detail.zones[3]!;
    const faceCard = field.cards[0]!;
    const fieldActions = cardTableBoardService.getCardActions(detail, faceCard, field, 1);
    expect(fieldActions.map((action) => action.id)).toEqual(
      expect.arrayContaining(['preview', 'rotate', 'flip', 'counters', 'copyToken', 'arrow', 'other']),
    );
    expect(fieldActions.map((action) => action.id)).not.toContain('move');
    expect(fieldActions.find((action) => action.id === 'other')?.children?.map((action) => action.id)).toEqual(
      expect.arrayContaining(['move', 'overrides']),
    );
    const facedown = makeCard({ id: 11, zoneId: 2, faceUp: false });
    const hand = detail.zones[0]!;
    hand.cards = [facedown];
    const actions = cardTableBoardService.getCardActions(detail, facedown, hand, 1);
    expect(actions.map((action) => action.id)).toContain('preview');
    expect(actions.map((action) => action.id)).toContain('flip');
    expect(actions.map((action) => action.id)).toContain('arrow');
    expect(actions.map((action) => action.id)).toContain('playFaceDown');
    const hidden = makeCard({ id: 12, zoneId: 6, hidden: true, definition: null });
    expect(cardTableBoardService.getCardActions(detail, hidden, detail.zones[5]!, 1)).toEqual([]);
  });

  it('прямое действие «В руку» ведёт в свою руку и не дублируется для карты из руки', () => {
    const detail = runningDetail();
    const field = detail.zones[3]!;
    const card = field.cards[0]!;
    const actions = cardTableBoardService.getCardActions(detail, card, field, 1).map((action) => action.id);
    expect(actions).toContain('toHand');
    expect(cardTableBoardService.getCardDestination(detail, card, field, 1, 'hand')?.id).toBe(2);

    const hand = detail.zones[0]!;
    hand.cards = [makeCard({ id: 13, zoneId: hand.id })];
    hand.count = 1;
    const handActions = cardTableBoardService
      .getCardActions(detail, hand.cards[0]!, hand, 1)
      .map((action) => action.id);
    expect(handActions).not.toContain('toHand');
  });

  it('связь карт даёт прямое действие разрыва с подписью направления', () => {
    const detail = runningDetail();
    const field = detail.zones[3]!;
    const wall = makeCard({ id: 30, zoneId: field.id, position: 1 });
    const hero = makeCard({ id: 31, zoneId: field.id, position: 2 });
    field.cards = [wall, hero];
    field.count = 2;
    detail.links = [{ id: 70, parentInstanceId: wall.id, childInstanceId: hero.id, kind: 'embed', position: 0 }];

    const heroActions = cardTableBoardService.getCardActions(detail, hero, field, 1);
    expect(heroActions.find((action) => action.id === 'unlink:70')?.label).toBe('Извлечь из-под «Тестовая карта»');
    const wallActions = cardTableBoardService.getCardActions(detail, wall, field, 1);
    expect(wallActions.find((action) => action.id === 'unlink:70')?.label).toBe('Извлечь «Тестовая карта»');
  });

  it('действия зоны: своя колода берёт и перемешивает, общая раздаёт, скрытая только просмотр', () => {
    const detail = runningDetail();
    const ownDeck = detail.zones[1]!;
    ownDeck.cards[0]!.controllerSeatId = 1;
    expect(cardTableBoardService.getZoneActions(detail, ownDeck, 1).map((action) => action.id)).toEqual([
      'view',
      'draw',
      'drawMany',
      'shuffle',
      'counters',
    ]);
    const sharedDeck = makeZone({
      id: 8,
      seatId: null,
      scope: 'table',
      kind: 'deck',
      title: 'Общая колода',
      ownerOnly: false,
      count: 2,
      position: 6,
    });
    const foreignHandVisible = makeZone({ id: 10, seatId: 2, kind: 'hand', title: 'Рука', hidden: false });
    const withShared = makeDetail({
      ...detail,
      zones: [...detail.zones, sharedDeck, foreignHandVisible],
      seats: [makeSeat({ id: 1 }), makeSeat({ id: 2, position: 2, userId: 2 })],
    });
    expect(cardTableBoardService.getZoneActions(withShared, sharedDeck, 1).map((action) => action.id)).toEqual([
      'view',
      'shuffle',
      'deal',
      'counters',
    ]);
    const hidden = makeZone({ id: 9, hidden: true, kind: 'graveyard', title: 'Скрытая', count: 3 });
    expect(cardTableBoardService.getZoneActions(withShared, hidden, 1).map((action) => action.id)).toEqual(['view']);
  });

  it('стек: допустимые цели снятия и кладбища', () => {
    const stack = makeZone({
      id: 5,
      seatId: null,
      scope: 'table',
      kind: 'stack',
      ownerOnly: false,
      cards: [makeCard({ id: 1, zoneId: 5 })],
    });
    const grave = makeZone({ id: 4, kind: 'graveyard', title: 'Кладбище' });
    const hand = makeZone({ id: 2, kind: 'hand' });
    const detail = makeDetail({
      seats: [makeSeat()],
      zones: [hand, grave, stack],
      table: { ...makeDetail().table, turnSeatId: 1 },
    });
    expect(cardTableBoardService.getValidPopTargets(detail, stack, 1).map((zone) => zone.id)).toEqual([2, 4]);
    expect(cardTableBoardService.getValidStackGraveyardTargets(detail, stack, 1).map((zone) => zone.id)).toEqual([4]);
  });

  it('зоны-цели фишки: только доступные battlefield', () => {
    const detail = runningDetail();
    expect(cardTableBoardService.getTokenTargetZones(detail, 1).map((zone) => zone.id)).toEqual([1]);
    const finished = makeDetail({ ...detail, table: { ...detail.table, status: 'finished' } });
    expect(cardTableBoardService.getTokenTargetZones(finished, 1)).toEqual([]);
  });

  it('спека героя: пункты «Создать фишку» из tokens-полей определения', () => {
    const dkiManifest = rulesetManifests.find((entry) => entry.code === 'dki')?.manifest;
    if (!dkiManifest) throw new Error('missing dki manifest');
    const hero = makeCard({
      id: 11,
      zoneId: 1,
      definitionId: 1,
      definition: {
        id: 1,
        setId: 1,
        ruleset: 'dki',
        form: 'typed',
        types: ['hero'],
        name: 'Некромант',
        fields: {
          tokens: [
            { definitionId: 2, count: 1, name: 'Скелет' },
            { definitionId: 2, count: 3, name: 'Дубль' },
            { definitionId: 4, count: 2, name: 'Призрак' },
          ],
        },
        imageId: null,
        active: true,
        createdAt: 0,
        updatedAt: 0,
      },
    });
    const field = makeZone({
      id: 1,
      seatId: 1,
      kind: 'battlefield',
      title: 'Поле',
      scope: 'seat',
      cards: [hero],
      count: 1,
    });
    const detail = makeDetail({ manifest: dkiManifest, seats: [makeSeat()], zones: [field] });
    const actions = cardTableBoardService.getCardActions(detail, hero, field, 1);
    const tokenActions = actions.filter((action) => action.id.startsWith('token:'));
    expect(tokenActions.map((action) => action.id)).toEqual(['token:2', 'token:4']);
    expect(tokenActions[0]?.label).toContain('Скелет');
    expect(tokenActions[1]?.label).toContain('Призрак');
  });
});
