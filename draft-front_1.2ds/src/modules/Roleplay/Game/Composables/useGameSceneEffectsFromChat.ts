import { toValue, watch, type MaybeRefOrGetter } from 'vue';
import { useChatStore } from '@/modules/Messages/Chat/init';
import { useCurrentUser } from '@/modules/Core/User/init';
import type { ChatAttachment } from '@/modules/Messages/Chat/Dto/ChatAttachment';
import type { ChatMessage } from '@/modules/Messages/Chat/Dto/ChatMessage';
import { SCENE_FX_ATTACHMENT_TYPE } from '@/modules/Roleplay/Game/Constant/Scene/SCENE_FX_ATTACHMENT_TYPE';
import { sceneEffectRequestOfPayload } from '@/modules/Roleplay/Game/Service/GameSceneEffectPayload';
import { gameSceneEffectBus } from '@/modules/Roleplay/Game/Service/Instance/gameSceneEffectBus';

/** Вложение каста с эффектами сцены; null — сообщение обычное. */
function fxAttachmentOf(message: ChatMessage): ChatAttachment | null {
  return message.attachments.find((attachment) => attachment.type === SCENE_FX_ATTACHMENT_TYPE) ?? null;
}

/**
 * Играет эффекты сцены, пришедшие в чат.
 *
 * Эффект каста сервер кладёт в итоговое сообщение, поэтому его видят все
 * участники. Каст, который ведёт эта вкладка, пропускаем: она играет его по
 * ответу сервера и не должна увидеть дважды. Повторная доставка того же
 * события гасится очередью по ключу.
 *
 * @param chatId Чат игры.
 */
export function useGameSceneEffectsFromChat(chatId: MaybeRefOrGetter<number | null>): void {
  const chatStore = useChatStore();
  const { currentUser } = useCurrentUser();
  const seen = new Set<number>();

  const messagesOf = (): ChatMessage[] => {
    const id = toValue(chatId);

    return id === null ? [] : chatStore.messagesOf(id);
  };

  // История на момент подписки — не повод повторять старые удары.
  const initial = messagesOf();
  for (const message of initial) {
    seen.add(message.id);
  }
  // Чат мог ещё не загрузиться: тогда первую порцию тоже считаем историей.
  let baselined = initial.length > 0;

  watch(messagesOf, (messages) => {
    if (!baselined) {
      for (const message of messages) {
        seen.add(message.id);
      }
      baselined = true;

      return;
    }

    for (const message of messages) {
      if (seen.has(message.id)) {
        continue;
      }
      seen.add(message.id);

      const attachment = fxAttachmentOf(message);
      const request = attachment === null ? null : sceneEffectRequestOfPayload(attachment.payload);
      if (request === null) {
        continue;
      }
      // Своя вкладка ведёт этот каст: эффект она играет по ответу сервера.
      // Другая вкладка того же пользователя каста не ведёт и сыграет — как
      // любой наблюдатель.
      if (
        request.castKey !== undefined &&
        (gameSceneEffectBus.isOwned(request.castKey) || gameSceneEffectBus.wasPlayed(request.castKey))
      ) {
        continue;
      }
      // Старый сервер ключа не присылает: тогда хотя бы не дублируем своё.
      if (request.castKey === undefined && message.userId === currentUser.value?.id) {
        continue;
      }

      gameSceneEffectBus.play(request);
    }
  });
}
