import type { ChatMessage } from '@/modules/Messages/Chat/Dto/ChatMessage';

/**
 * Решение, что показать всплывашкой по новым сообщениям журнала стола.
 * Не показывает историю и собственные сообщения, но всегда двигает отметку.
 */
export class CardTableJournalNoticeService {
  /**
   * Следующее уведомление по последнему сообщению журнала.
   *
   * @param messages Сообщения чата стола.
   * @param lastMessageId Уже учтённое сообщение или null.
   * @param currentUserId Текущий пользователь.
   *
   * @return Отметка и текст уведомления (null — показывать нечего) или null, если изменений нет.
   */
  getNext(
    messages: ChatMessage[],
    lastMessageId: number | null,
    currentUserId: number | null,
  ): { messageId: number; text: string | null } | null {
    const latest = messages[messages.length - 1];
    if (latest === undefined) return null;
    if (lastMessageId === null) return { messageId: latest.id, text: null };
    if (latest.id <= lastMessageId) return null;
    if (latest.userId === currentUserId) return { messageId: latest.id, text: null };

    return { messageId: latest.id, text: latest.content || 'Новое сообщение в журнале' };
  }
}
