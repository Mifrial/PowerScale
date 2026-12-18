import { describe, expect, it } from 'vitest';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import { cardTableChatNavigationService } from '@/modules/Cards/CardTable/Service/Instance/cardTableChatNavigationService';
import { CARD_TABLE_CHAT_LABELS } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_LABELS';
import { registerCardTableModule } from '@/modules/Cards/CardTable/init';
import { getAttachmentProcessor } from '@/modules/Messages/Chat/init';
import { CARD_TABLE_ATTACHMENT_TYPE } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_ATTACHMENT_TYPE';

function card(id: number, hidden: boolean): CardInstanceView {
  return {
    id,
    zoneId: 1,
    position: 0,
    faceUp: !hidden,
    rotated: false,
    isToken: false,
    ownerSeatId: null,
    controllerSeatId: null,
    hidden,
    sourceInstanceId: null,
    definitionId: hidden ? null : 10,
    definition: null,
    counters: [],
    overrides: [],
  };
}

function zone(id: number, hidden: boolean, cards: CardInstanceView[]): CardTableZone {
  return {
    id,
    seatId: hidden ? 2 : null,
    code: 'zone',
    title: 'Зона',
    scope: hidden ? 'seat' : 'table',
    kind: 'storage',
    visibility: hidden ? 'private' : 'public',
    ownerOnly: hidden,
    active: true,
    publicFace: false,
    position: 0,
    count: cards.length,
    hidden,
    counters: [],
    cards,
  };
}

function detail(zones: CardTableZone[]): CardTableDetail {
  return {
    table: {
      id: 5,
      hostId: 1,
      ruleset: 'dki',
      mode: 'commander',
      hotSeat: false,
      name: 'Стол',
      status: 'running',
      version: 1,
      chatId: 9,
      turnSeatId: null,
      round: 0,
      phase: '',
      createdAt: 1,
      updatedAt: 1,
      counters: [],
    },
    manifest: { code: 'dki', title: 'DKI', modes: [], types: [], tokenTypes: [] },
    seats: [],
    setup: null,
    mySeatId: 1,
    access: 'host',
    zones,
    links: [],
  };
}

describe('CardTableChat навигация и вложение', () => {
  it('строит и разбирает ключ openEntity только для корректных id', () => {
    expect(cardTableChatNavigationService.buildEntityRef({ tableId: 5 })).toBe('cardTable:5');
    expect(cardTableChatNavigationService.buildEntityRef({ tableId: 5, cardId: 7 })).toBe('cardTable:5:7');
    expect(cardTableChatNavigationService.parseEntityRef('cardTable:5')).toEqual({ tableId: 5 });
    expect(cardTableChatNavigationService.parseEntityRef('cardTable:5:7')).toEqual({ tableId: 5, cardId: 7 });
    expect(cardTableChatNavigationService.parseEntityRef('character:5')).toBeNull();
    expect(cardTableChatNavigationService.parseEntityRef('cardTable:0')).toBeNull();
    expect(cardTableChatNavigationService.parseEntityRef('cardTable:5:0')).toBeNull();
    expect(cardTableChatNavigationService.parseEntityRef('cardTable:5:7:9')).toBeNull();
    expect(cardTableChatNavigationService.parseEntityRef('cardTable:x')).toBeNull();
  });

  it('находит карту только среди видимых зон и не скрытых карт', () => {
    const view = detail([zone(1, true, [card(7, false)]), zone(2, false, [card(8, true), card(9, false)])]);
    expect(cardTableChatNavigationService.findVisibleCard(view, 7)).toBeNull();
    expect(cardTableChatNavigationService.findVisibleCard(view, 8)).toBeNull();
    expect(cardTableChatNavigationService.findVisibleCard(view, 9)?.id).toBe(9);
    expect(cardTableChatNavigationService.findVisibleCard(view, 999)).toBeNull();
  });

  it('describe процессора не содержит имени карты; process — passthrough', async () => {
    registerCardTableModule();
    const processor = getAttachmentProcessor(CARD_TABLE_ATTACHMENT_TYPE);
    expect(processor?.describe?.({ tableId: 5, cardId: 7 })).toBe(CARD_TABLE_CHAT_LABELS.attachmentCard);
    expect(processor?.describe?.({ tableId: 5, cardId: 7 })).not.toContain('Меч');
    await expect(processor?.process({ tableId: 5 })).resolves.toEqual({ tableId: 5 });
  });
});
