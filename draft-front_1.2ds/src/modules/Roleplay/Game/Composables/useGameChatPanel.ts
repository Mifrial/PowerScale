import { computed, ref, watch } from 'vue';
import { useChatStore, chatInlineRendererContext } from '@/modules/Messages/Chat/init';
import { useCurrentUser } from '@/modules/Core/User/init';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';
import { gameChatRulesContextService } from '@/modules/Roleplay/Game/Service/Instance/gameChatRulesContextService';
import { gameMembershipEligibilityService } from '@/modules/Roleplay/Game/Service/Instance/gameMembershipEligibilityService';
import { combatChatFoldService } from '@/modules/Roleplay/Game/Service/Instance/combatChatFoldService';
import { gameChatSpeakerService } from '@/modules/Roleplay/Game/Service/Instance/gameChatSpeakerService';
import { useCombatChatThread } from '@/modules/Roleplay/Game/Composables/useCombatChatThread';
import { useGameSceneEffectsFromChat } from '@/modules/Roleplay/Game/Composables/useGameSceneEffectsFromChat';
import type { ITokenSource } from '@/modules/Messages/Chat/Interface/ITokenSource';
import type { ChatAttachment } from '@/modules/Messages/Chat/Dto/ChatAttachment';
import type { ChatFoldChild } from '@/modules/Messages/Chat/Dto/ChatFoldChild';
import type { ChatMessage } from '@/modules/Messages/Chat/Dto/ChatMessage';
import type { GameChatPanelInput } from '@/modules/Roleplay/Game/Dto/ChatPanel/GameChatPanelInput';
import type { GameChatPanelModel } from '@/modules/Roleplay/Game/Dto/ChatPanel/GameChatPanelModel';
import type { GameChatPanelActions } from '@/modules/Roleplay/Game/Dto/ChatPanel/GameChatPanelActions';

/** Чатовая логика вкладки: тред сообщений, контекст правил, токены и выбор говорящего. */
export function useGameChatPanel(props: GameChatPanelInput) {
  const { currentUser } = useCurrentUser();
  const chatStore = useChatStore();

  const chatId = computed(() => props.detail.gameChatId);
  const gameId = computed(() => props.detail.game.id);
  const combatThread = useCombatChatThread(gameId);
  const messageThread = computed(() => combatThread.stamp());
  const liveFoldIds = combatThread.liveIds;

  // Эффекты каста приходят вложением в сообщение: так их видят все участники.
  useGameSceneEffectsFromChat(chatId);

  watch(
    () => ({
      messages: chatId.value === null ? [] : chatStore.messagesOf(chatId.value),
      sessionRunning: props.detail.game.sessionRunning,
      battleId: gamePhpBattleContext.battleId,
    }),
    ({ messages, sessionRunning, battleId }) => {
      combatThread.adoptLive(messages, sessionRunning, battleId);
    },
  );

  const buildFolds = (messages: ChatMessage[]): ChatFoldChild[] => combatChatFoldService.buildCombatChatFolds(messages);

  const rulesContext = computed(() =>
    gameChatRulesContextService.buildChatRulesContext(
      props.combat.revisionRules,
      props.combat.mechanics,
      props.detail.game.spaceId,
      props.detail.game.rulesRevision,
      props.detail.game.spaceCode,
    ),
  );

  const tokenSources = computed<ITokenSource[]>(() => [
    ...rulesContext.value.tokenSources,
    {
      type: 'character',
      label: 'Персонаж',
      icon: 'mdi-account',
      search: async (query) => {
        const normalized = query.toLowerCase();

        return props.combat.memberships
          .filter(
            (membership) =>
              membership.membershipStatus === 'active' &&
              !gameMembershipEligibilityService.sheetNeedsModeration(
                membership.approvedCharacterVersion,
                props.combat.moderationByCharacterId[membership.characterId]?.actualCharacterVersion ?? null,
              ),
          )
          .filter((membership) => !normalized || membership.characterName.toLowerCase().includes(normalized))
          .map((membership) => ({
            value: `${membership.characterId},${membership.characterName}`,
            label: membership.characterName,
          }));
      },
    },
    {
      type: 'npc',
      label: 'НПС',
      icon: 'mdi-account-cowboy-hat',
      search: async (query) => {
        const result = await getGameApi().getNpcList({
          gameId: gameId.value,
          query,
          status: 'active',
          limit: 50,
        });

        return result.items.map((npc) => ({ value: `${npc.id},${npc.name}`, label: npc.name }));
      },
    },
  ]);

  const rendererContext = computed(() => chatInlineRendererContext(rulesContext.value));
  const processAttachments = (attachments: ChatAttachment[]): ChatAttachment[] =>
    rulesContext.value.processAttachments(attachments);

  const speakerOptions = computed(() =>
    gameChatSpeakerService.buildOptions({
      user: currentUser.value,
      memberships: props.combat.memberships,
      moderationByCharacterId: props.combat.moderationByCharacterId,
      npcs: props.combat.npcs,
      canEdit: props.canEdit,
    }),
  );

  const activeSpeakerKey = computed(() => props.combat.activeSpeakerKey);
  const lastTurnId = ref<string | null>(null);

  function applySpeakerKey(): void {
    const next = gameChatSpeakerService.resolveActiveKey(lastTurnId.value, speakerOptions.value);
    if (next !== null) props.combat.setActiveSpeakerKey(next);
  }

  function onSpeakerKeyChange(key: string | null): void {
    props.combat.setActiveSpeakerKey(key);
  }

  function onTurn(participantId: string | null): void {
    lastTurnId.value = participantId;
    applySpeakerKey();
  }

  const speakerAction = computed(() =>
    gameChatSpeakerService.buildAction(activeSpeakerKey.value, (key) => {
      void props.combat.openEntity(key);
    }),
  );

  watch(speakerOptions, () => applySpeakerKey());

  const reactiveModel = computed<GameChatPanelModel>(
    () =>
      ({
        chatId: chatId.value,
        speakers: speakerOptions.value,
        activeSpeakerKey: activeSpeakerKey.value,
        speakerAction: speakerAction.value,
        rendererContext: rendererContext.value,
        tokenSources: tokenSources.value,
        processAttachments,
        messageThread: messageThread.value,
        buildFolds,
        liveFoldIds: liveFoldIds.value,
        notice: props.combat.statusNotice,
        loadError: props.combat.loadError,
        processNotice: props.combat.processNotice,
      }) as GameChatPanelModel,
  );

  const actions: GameChatPanelActions = {
    onSpeakerKeyChange,
    openEntity: (entityKey) => props.combat.openEntity(entityKey),
    retry: () => props.combat.reload(),
    clearProcessNotice: () => props.combat.clearProcessNotice(),
    continueProcess: () => props.combat.continueProcess(),
  };

  return { model: reactiveModel, actions, onTurn };
}
