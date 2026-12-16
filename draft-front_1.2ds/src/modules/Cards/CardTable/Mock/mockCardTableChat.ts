import { getCurrentUserId } from '@/modules/Core/Auth/Mock/mockAuth';
import type { CardTableInfo } from '@/modules/Cards/CardTable/Dto/CardTableInfo';
import type { CardTableSeatRecord } from '@/modules/Cards/CardTable/Dto/CardTableSeatRecord';
import { CARD_TABLE_ATTACHMENT_TYPE } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_ATTACHMENT_TYPE';
import { CARD_TABLE_CHAT_TYPE } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_TYPE';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import {
  mockCreateTypedChat,
  mockDeleteChat,
  mockPushMessage,
  mockSetChatMembers,
} from '@/modules/Messages/Chat/Mock/mockChat';

const createdChatIds = new Set<number>();

cardTableStore.registerResetHook(() => {
  for (const chatId of createdChatIds) mockDeleteChat(chatId);
  createdChatIds.clear();
});

/**
 * Синхронизирует состав мок-чата через mockSetChatMembers({userId, role}[]).
 *
 * @param chatId Чат.
 * @param userIds Участники.
 */
export function syncMockChatMembers(chatId: number, userIds: number[]): void {
  const unique = [...new Set(userIds)];

  mockSetChatMembers(
    chatId,
    unique.map((userId) => ({ userId, role: 'member' })),
  );
}

/**
 * Лениво создаёт чат стола и синхронизирует членство: хост всегда участник.
 *
 * @param table Стол.
 * @param seats Стулья.
 */
export function ensureMockTableChat(table: CardTableInfo, seats: CardTableSeatRecord[]): number {
  const userIds = desiredMemberIds(table, seats);
  let chatId = table.chatId;
  if (chatId === null) {
    chatId = mockCreateTypedChat(CARD_TABLE_CHAT_TYPE, table.name, userIds);
    createdChatIds.add(chatId);
    table.chatId = chatId;
  }
  syncMockChatMembers(chatId, userIds);

  return chatId;
}

/**
 * Пишет минимальную запись мок-журнала без задержки и без имён скрытых карт.
 *
 * @param chatId Чат.
 * @param tableId Стол.
 * @param content Текст.
 * @param cardId Публичный id карты, если есть.
 */
export function appendMockTableLog(chatId: number, tableId: number, content: string, cardId?: number): void {
  const payload = cardId === undefined ? { tableId } : { tableId, cardId };

  mockPushMessage(chatId, getCurrentUserId(), content, [{ type: CARD_TABLE_ATTACHMENT_TYPE, payload }]);
}

/**
 * Снимает всех участников мок-чата вне keep (хост остаётся).
 *
 * @param chatId Чат.
 * @param keepUserIds Сохраняемые участники.
 */
export function pruneMockTableChat(chatId: number, keepUserIds: number[]): void {
  syncMockChatMembers(chatId, keepUserIds);
}

/**
 * Хост и занятые стулья без резервов и повторов.
 *
 * @param table Стол.
 * @param seats Стулья.
 */
function desiredMemberIds(table: CardTableInfo, seats: CardTableSeatRecord[]): number[] {
  const ids = [table.hostId];
  for (const seat of seats) {
    if (seat.userId !== null) ids.push(seat.userId);
  }

  return [...new Set(ids)];
}
