import { describe, expect, it } from 'vitest';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardLinkView } from '@/modules/Cards/CardTable/Dto/CardLinkView';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardTableZoneEntry } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneEntry';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';
import { cardTableGroupService } from '@/modules/Cards/CardTable/Service/Instance/cardTableGroupService';

function makeCard(id: number, patch: Partial<CardInstanceView> = {}): CardInstanceView {
  return {
    id,
    zoneId: 1,
    definitionId: 100,
    sourceInstanceId: null,
    ownerSeatId: 1,
    controllerSeatId: 1,
    faceUp: true,
    rotated: false,
    isToken: false,
    position: id,
    hidden: false,
    definition: null,
    counters: [],
    overrides: [],
    ...patch,
  };
}

function makeZone(cards: CardInstanceView[], kind: CardTableZone['kind'] = 'battlefield'): CardTableZone {
  return {
    id: 1,
    seatId: 1,
    code: 'battlefield',
    title: 'Поле боя',
    scope: 'seat',
    kind,
    visibility: 'public',
    ownerOnly: false,
    active: true,
    publicFace: true,
    position: 0,
    count: cards.length,
    hidden: false,
    counters: [],
    cards,
  };
}

function makeLink(
  id: number,
  parentInstanceId: number,
  childInstanceId: number,
  kind: CardLinkKind = 'embed',
  position = 0,
): CardLinkView {
  return { id, parentInstanceId, childInstanceId, kind, position };
}

function slotIds(entries: CardTableZoneEntry[]): string[] {
  return entries.map((entry) => `${entry.kind}:${entry.card.id}:${entry.members.map((member) => member.id).join(',')}`);
}

function token(id: number, patch: Partial<CardInstanceView> = {}): CardInstanceView {
  return makeCard(id, { isToken: true, definitionId: 200, ...patch });
}

describe('CardTableGroupService: группы по связям', () => {
  it('вне поля боя слоты одиночные и в порядке позиций', () => {
    const cards = [makeCard(2, { position: 1 }), makeCard(1, { position: 0 })];
    const entries = cardTableGroupService.getZoneEntries([makeLink(1, 1, 2)], makeZone(cards, 'hand'));
    expect(slotIds(entries)).toEqual(['card:1:', 'card:2:']);
    expect(entries.every((entry) => entry.members.length === 0)).toBe(true);
  });

  it('родитель и дети одной зоны дают одну группу в порядке связей', () => {
    const cards = [makeCard(1), makeCard(2), makeCard(3)];
    const links = [makeLink(2, 1, 3, 'embed', 1), makeLink(1, 1, 2, 'attach', 0)];
    const entries = cardTableGroupService.getZoneEntries(links, makeZone(cards));
    expect(slotIds(entries)).toEqual(['links:1:2,3']);
    expect(entries[0]?.linkKinds).toEqual(['attach', 'embed']);
  });

  it('связь между разными зонами не группирует', () => {
    const cards = [makeCard(1), makeCard(2)];
    const entries = cardTableGroupService.getZoneEntries([makeLink(1, 1, 99)], makeZone(cards));
    expect(slotIds(entries)).toEqual(['card:1:', 'card:2:']);
  });

  it('вложенность транзитивна: A → B → C собирается под A', () => {
    const cards = [makeCard(1), makeCard(2), makeCard(3)];
    const links = [makeLink(1, 1, 2), makeLink(2, 2, 3)];
    const entries = cardTableGroupService.getZoneEntries(links, makeZone(cards));
    expect(slotIds(entries)).toEqual(['links:1:2,3']);
  });

  it('ребёнок с двумя родителями остаётся отдельным слотом и собирает своих детей', () => {
    const cards = [makeCard(1), makeCard(2), makeCard(3), makeCard(4)];
    const links = [makeLink(1, 1, 3), makeLink(2, 2, 3), makeLink(3, 3, 4)];
    const entries = cardTableGroupService.getZoneEntries(links, makeZone(cards));
    expect(slotIds(entries)).toEqual(['card:1:', 'card:2:', 'links:3:4']);
  });

  it('цикл в повреждённых данных не зацикливает обход', () => {
    const cards = [makeCard(1), makeCard(2)];
    const links = [makeLink(1, 1, 2), makeLink(2, 2, 1)];
    expect(() => cardTableGroupService.getZoneEntries(links, makeZone(cards))).not.toThrow();
  });
});

describe('CardTableGroupService: стопки одинаковых токенов', () => {
  it('полностью одинаковые токены сворачиваются в одну плитку', () => {
    const entries = cardTableGroupService.getZoneEntries([], makeZone([token(1), token(2), token(3)]));
    expect(slotIds(entries)).toEqual(['tokens:1:2,3']);
  });

  it('поворот, лицо, контроллер, определение, счётчик или оверрайд разделяют стопки', () => {
    const variants = [
      token(1),
      token(2, { rotated: true }),
      token(3, { faceUp: false }),
      token(4, { controllerSeatId: 2 }),
      token(5, { definitionId: 201 }),
      token(6, { counters: [{ type: 'hp', count: 1 }] }),
      token(7, { overrides: [{ field: 'attack', value: 2, until: 'turn' }] }),
    ];
    const entries = cardTableGroupService.getZoneEntries([], makeZone(variants));
    expect(slotIds(entries)).toEqual(variants.map((card) => `card:${card.id}:`));
  });

  it('одинаковые оверрайды и счётчики в разном порядке не мешают стопке', () => {
    const first = token(1, {
      counters: [
        { type: 'hp', count: 1 },
        { type: 'shield', count: 2 },
      ],
      overrides: [
        { field: 'attack', value: 2, until: 'turn' },
        { field: 'defense', value: 1, until: 'round' },
      ],
    });
    const second = token(2, {
      counters: [
        { type: 'shield', count: 2 },
        { type: 'hp', count: 1 },
      ],
      overrides: [
        { field: 'defense', value: 1, until: 'round' },
        { field: 'attack', value: 2, until: 'turn' },
      ],
    });
    const entries = cardTableGroupService.getZoneEntries([], makeZone([first, second]));
    expect(slotIds(entries)).toEqual(['tokens:1:2']);
  });

  it('обычные карты не стопятся, даже если совпадают поля', () => {
    const entries = cardTableGroupService.getZoneEntries([], makeZone([makeCard(1), makeCard(2)]));
    expect(slotIds(entries)).toEqual(['card:1:', 'card:2:']);
  });

  it('группа связей имеет приоритет над стопкой токенов', () => {
    const cards = [token(1), token(2), token(3)];
    const entries = cardTableGroupService.getZoneEntries([makeLink(1, 1, 2)], makeZone(cards));
    expect(slotIds(entries)).toEqual(['links:1:2', 'card:3:']);
  });
});

describe('CardTableGroupService: разворот и сброс', () => {
  it('развёрнутая группа отдаёт участников отдельными слотами с якорем', () => {
    const cards = [makeCard(1), makeCard(2), makeCard(3)];
    const links = [makeLink(1, 1, 2), makeLink(2, 1, 3)];
    const zone = makeZone(cards);
    const expanded = cardTableGroupService.getVisibleEntries(links, zone, new Set([1]));
    expect(slotIds(expanded)).toEqual(['links:1:2,3', 'links:2:', 'links:3:']);
    expect(expanded.map((entry) => entry.groupOwnerId)).toEqual([null, 1, 1]);
    const collapsed = cardTableGroupService.getVisibleEntries(links, zone, new Set());
    expect(slotIds(collapsed)).toEqual(['links:1:2,3']);
  });

  it('блоки зоны объединяют развёрнутую группу и хранят её позицию в плоском списке', () => {
    const cards = [makeCard(1), makeCard(2), makeCard(3)];
    const links = [makeLink(1, 2, 3)];
    const zone = makeZone(cards);
    const entries = cardTableGroupService.getVisibleEntries(links, zone, new Set([2]));
    expect(entries.map((entry) => entry.card.id)).toEqual([1, 2, 3]);
    const blocks = cardTableGroupService.getZoneBlocks(entries);
    expect(blocks).toHaveLength(2);
    expect(blocks[0]!.anchor.card.id).toBe(1);
    expect(blocks[0]!.members).toHaveLength(0);
    expect(blocks[1]!.anchor.card.id).toBe(2);
    expect(blocks[1]!.members.map((entry) => entry.card.id)).toEqual([3]);
    expect(blocks[1]!.startIndex).toBe(1);
  });

  it('индекс сброса по видимым слотам переводится в полный порядок карт', () => {
    const cards = [makeCard(1), makeCard(2), makeCard(3)];
    const zone = makeZone(cards);
    const collapsed = cardTableGroupService.getVisibleEntries([makeLink(1, 1, 2)], zone, new Set());
    expect(collapsed.map((entry) => entry.card.id)).toEqual([1, 3]);
    expect(cardTableGroupService.resolveVisibleDropIndex(zone, collapsed, 0)).toBe(0);
    expect(cardTableGroupService.resolveVisibleDropIndex(zone, collapsed, 1)).toBe(2);
    expect(cardTableGroupService.resolveVisibleDropIndex(zone, collapsed, 2)).toBe(3);
    expect(cardTableGroupService.resolveVisibleDropIndex(zone, collapsed, -1)).toBe(3);
    const expanded = cardTableGroupService.getVisibleEntries([makeLink(1, 1, 2)], zone, new Set([1]));
    expect(expanded.map((entry) => entry.card.id)).toEqual([1, 2, 3]);
    expect(cardTableGroupService.resolveVisibleDropIndex(zone, expanded, 2)).toBe(2);
  });
});
