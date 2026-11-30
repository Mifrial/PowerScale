import type { ChatSpeakerOption } from '@/modules/Messages/Chat/Dto/ChatSpeakerOption';
import type { ChatInlineRendererContext } from '@/modules/Messages/Chat/Dto/ChatInlineRendererContext';
import type { ITokenSource } from '@/modules/Messages/Chat/Interface/ITokenSource';
import type { ChatAttachment } from '@/modules/Messages/Chat/Dto/ChatAttachment';
import type { ChatMessage } from '@/modules/Messages/Chat/Dto/ChatMessage';
import type { ChatFoldChild } from '@/modules/Messages/Chat/Dto/ChatFoldChild';
import type { ChatThreadRef } from '@/modules/Messages/Chat/Dto/ChatThreadRef';
import type { ProcessNotice } from '@/modules/Roleplay/Game/Dto/ProcessNotice';

/** Готовые данные панели чата: лента, выбор говорящего, уведомления и ошибка загрузки. */
export interface GameChatPanelModel {
  chatId: number | null;
  speakers: ChatSpeakerOption[];
  activeSpeakerKey: string | null;
  speakerAction: { icon: string; title: string; onClick: () => void } | null;
  rendererContext: ChatInlineRendererContext;
  tokenSources: ITokenSource[];
  processAttachments: (attachments: ChatAttachment[]) => ChatAttachment[];
  messageThread: ChatThreadRef;
  buildFolds: (messages: ChatMessage[]) => ChatFoldChild[];
  liveFoldIds: string[];
  notice: string | null;
  loadError: string | null;
  processNotice: ProcessNotice | null;
}
