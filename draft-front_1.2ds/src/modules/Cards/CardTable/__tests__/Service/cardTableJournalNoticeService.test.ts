import { describe, expect, it } from 'vitest';
import type { ChatMessage } from '@/modules/Messages/Chat/Dto/ChatMessage';
import { cardTableJournalNoticeService } from '@/modules/Cards/CardTable/Service/Instance/cardTableJournalNoticeService';

function message(id: number, patch: Partial<ChatMessage> = {}): ChatMessage {
  return {
    id,
    chatId: 1,
    userId: 2,
    username: 'Игрок',
    content: `Сообщение ${id}`,
    attachments: [],
    createdAt: id,
    updatedAt: id,
    ...patch,
  };
}

describe('CardTableJournalNoticeService', () => {
  it('пустой журнал ничего не показывает', () => {
    expect(cardTableJournalNoticeService.getNext([], null, 1)).toBeNull();
  });

  it('первое наблюдение только запоминает последнее сообщение', () => {
    expect(cardTableJournalNoticeService.getNext([message(5)], null, 1)).toEqual({ messageId: 5, text: null });
  });

  it('новое чужое сообщение показывается, своё — только двигает отметку', () => {
    expect(cardTableJournalNoticeService.getNext([message(5), message(6)], 5, 1)).toEqual({
      messageId: 6,
      text: 'Сообщение 6',
    });
    expect(cardTableJournalNoticeService.getNext([message(5), message(6, { userId: 1 })], 5, 1)).toEqual({
      messageId: 6,
      text: null,
    });
  });

  it('пустой текст заменяется понятным уведомлением', () => {
    expect(cardTableJournalNoticeService.getNext([message(6, { content: '' })], 5, 1)).toEqual({
      messageId: 6,
      text: 'Новое сообщение в журнале',
    });
  });

  it('старое или уже учтённое сообщение не повторяется', () => {
    expect(cardTableJournalNoticeService.getNext([message(5)], 5, 1)).toBeNull();
    expect(cardTableJournalNoticeService.getNext([message(4), message(5)], 5, 1)).toBeNull();
  });
});
