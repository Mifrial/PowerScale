import { beforeEach, describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { resetPermissionRegistries } from '@/modules/Core/User/init';
import { assertMenuTree, getMenuTree, resetMenuRegistry } from '@/modules/Core/UI/init';
import { registerCardModule } from '@/modules/Cards/Card/init';
import { registerCardSetModule, CardPreview, getManifestLookupService } from '@/modules/Cards/CardSet/init';
import { registerCardDeckModule } from '@/modules/Cards/CardDeck/init';
import {
  registerCardTableModule,
  CardTablePage,
  CardTablesPage,
  getCardTableTitle,
  setCardTableTitle,
  getCardTableApi,
  registerCardTableApi,
} from '@/modules/Cards/CardTable/init';
import { mockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import { getAttachmentProcessor, getChatTypes, getContentRendererEntry } from '@/modules/Messages/Chat/init';
import { CARD_TABLE_CHAT_TYPE } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_TYPE';
import { CARD_TABLE_ATTACHMENT_TYPE } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_ATTACHMENT_TYPE';
import { CARD_TABLE_CHAT_LABELS } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_LABELS';

beforeEach(() => {
  resetMenuRegistry();
  resetPermissionRegistries();
  setActivePinia(createPinia());
});

describe('CardTable модуль: меню, маршруты, крошки и экспорты', () => {
  it('cardTables order 10 появляется только после registerCardTableModule и идёт перед cardDecks/cardSets', () => {
    registerCardModule();
    expect(getMenuTree().some((node) => node.id === 'cards')).toBe(false);
    registerCardSetModule();
    registerCardDeckModule();
    let section = getMenuTree().find((node) => node.id === 'cards');
    if (section?.kind === 'menuSection') {
      expect(section.children.map((node) => node.id)).toEqual(['cardDecks', 'cardSets']);
    }
    registerCardTableModule();
    section = getMenuTree().find((node) => node.id === 'cards');
    expect(section?.kind).toBe('menuSection');
    if (section?.kind === 'menuSection') {
      expect(section.children.map((node) => node.id)).toEqual(['cardTables', 'cardDecks', 'cardSets']);
      const item = section.children.find((node) => node.id === 'cardTables');
      expect(item?.kind).toBe('menuItem');
      if (item?.kind === 'menuItem') {
        expect(item.to).toBe('/cards/tables');
        expect(item.order).toBe(10);
        expect(item.title).toBe('Столы');
      }
    }
    expect(() => assertMenuTree()).not.toThrow();
  });

  it('crumb store и публичные фасады CardTable', () => {
    setCardTableTitle(5, 'Мой стол');
    expect(getCardTableTitle(5)).toBe('Мой стол');
    registerCardTableApi(mockCardTableApi);
    expect(getCardTableApi()).toBe(mockCardTableApi);
    expect(CardTablesPage).toBeDefined();
    expect(CardTablePage).toBeDefined();
    expect(CardPreview).toBeDefined();
    expect(typeof getManifestLookupService().getRecord).toBe('function');
  });

  it('registerCardTableModule идемпотентно регистрирует тип card_table, processor и renderer без label в IChatType', async () => {
    registerCardTableModule();
    resetMenuRegistry();
    registerCardTableModule();
    const types = getChatTypes().filter((chatType) => chatType.type === CARD_TABLE_CHAT_TYPE);
    expect(types).toHaveLength(1);
    expect(types[0]).toMatchObject({
      type: 'card_table',
      icon: 'mdi-table',
      color: 'primary',
      supportsVisibility: false,
    });
    expect(types[0] && 'label' in types[0]).toBe(false);
    const processor = getAttachmentProcessor(CARD_TABLE_ATTACHMENT_TYPE);
    expect(processor?.describe?.({ tableId: 5 })).toBe(CARD_TABLE_CHAT_LABELS.attachmentTable);
    expect(processor?.describe?.({ tableId: 5, cardId: 7 })).toBe(CARD_TABLE_CHAT_LABELS.attachmentCard);
    await expect(processor?.process({ tableId: 5, cardId: 7 })).resolves.toEqual({ tableId: 5, cardId: 7 });
    const renderer = getContentRendererEntry(CARD_TABLE_ATTACHMENT_TYPE);
    expect(renderer?.layout).toBe('meta');
    expect(renderer?.component).toBeDefined();
  });
});
