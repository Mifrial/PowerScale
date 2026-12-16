import { defineAsyncComponent } from 'vue';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { registerMenuItem } from '@/modules/Core/UI/init';
import {
  getAttachmentProcessor,
  getChatTypes,
  getContentRendererEntry,
  registerAttachmentProcessor,
  registerChatType,
  registerContentRenderer,
} from '@/modules/Messages/Chat/init';
import type { ICardTableApi } from '@/modules/Cards/CardTable/Interface/ICardTableApi';
import type { ICardTableRealtimePort } from '@/modules/Cards/CardTable/Interface/ICardTableRealtimePort';
import type { CardTableChatAttachment } from '@/modules/Cards/CardTable/Dto/Chat/CardTableChatAttachment';
import { CARD_TABLES_MENU_ITEM } from '@/modules/Cards/CardTable/Constant/Navigation/CARD_TABLES_MENU_ITEM';
import { CARD_TABLE_ATTACHMENT_TYPE } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_ATTACHMENT_TYPE';
import { CARD_TABLE_CHAT_TYPE } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_TYPE';
import { cardTableChatNavigationService } from '@/modules/Cards/CardTable/Service/Instance/cardTableChatNavigationService';
import { useCardTableCrumbStore } from '@/modules/Cards/CardTable/Store/crumbs';

export const CardTablesPage = defineAsyncComponent(() => import('@/modules/Cards/CardTable/Page/CardTablesPage.vue'));
export const CardTablePage = defineAsyncComponent(() => import('@/modules/Cards/CardTable/Page/CardTablePage.vue'));
const CardTableChatAttachmentComponent = defineAsyncComponent(
  () => import('@/modules/Cards/CardTable/Component/Chat/CardTableChatAttachment.vue'),
);

/** Запоминает название стола для хлебных крошек. */
export function setCardTableTitle(tableId: string | number, title: string): void {
  useCardTableCrumbStore().setTableTitle(tableId, title);
}

/** Возвращает сохранённое название стола для крошек. */
export function getCardTableTitle(tableId: string | number): string | null {
  return useCardTableCrumbStore().getTableTitle(tableId);
}

/** Регистрирует транспорт столов. */
export function registerCardTableApi(api: ICardTableApi): void {
  serviceLocator.set('Cards.CardTable.Service.CardTableApi', api);
}

/** Возвращает транспорт столов. */
export function getCardTableApi(): ICardTableApi {
  return serviceLocator.get('Cards.CardTable.Service.CardTableApi');
}

/** Регистрирует транспорт живого потока стола. */
export function registerCardTableRealtimePort(port: ICardTableRealtimePort): void {
  serviceLocator.set('Cards.CardTable.Service.CardTableRealtimePort', port);
}

/** Возвращает транспорт живого потока стола. */
export function getCardTableRealtimePort(): ICardTableRealtimePort {
  return serviceLocator.get('Cards.CardTable.Service.CardTableRealtimePort');
}

/** Регистрирует пункт меню столов, тип чата и обработчик вложений журнала. */
export function registerCardTableModule(): void {
  registerMenuItem(CARD_TABLES_MENU_ITEM);
  if (!getChatTypes().some((chatType) => chatType.type === CARD_TABLE_CHAT_TYPE)) {
    registerChatType({
      type: CARD_TABLE_CHAT_TYPE,
      icon: 'mdi-table',
      color: 'primary',
      supportsVisibility: false,
    });
  }
  if (!getAttachmentProcessor(CARD_TABLE_ATTACHMENT_TYPE)) {
    registerAttachmentProcessor<CardTableChatAttachment>({
      type: CARD_TABLE_ATTACHMENT_TYPE,
      process: (payload) => Promise.resolve(payload),
      describe: (payload) => cardTableChatNavigationService.describe(payload),
    });
  }
  if (!getContentRendererEntry(CARD_TABLE_ATTACHMENT_TYPE)) {
    registerContentRenderer({
      type: CARD_TABLE_ATTACHMENT_TYPE,
      component: CardTableChatAttachmentComponent,
      layout: 'meta',
    });
  }
}

export { cardTableChatNavigationService } from '@/modules/Cards/CardTable/Service/Instance/cardTableChatNavigationService';
