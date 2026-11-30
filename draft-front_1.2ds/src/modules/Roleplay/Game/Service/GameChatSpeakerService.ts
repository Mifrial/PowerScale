import type { ChatSpeakerOption } from '@/modules/Messages/Chat/Dto/ChatSpeakerOption';
import type { SpeakerOptionsInput } from '@/modules/Roleplay/Game/Dto/ChatPanel/SpeakerOptionsInput';
import { gameMembershipEligibilityService } from '@/modules/Roleplay/Game/Service/Instance/gameMembershipEligibilityService';

/** Источники речи игрового чата: выбор «от лица кого» и действие открытия карточки. */
export class GameChatSpeakerService {
  /** Игрок — только свои approved-персонажи; ведущий — ещё роль ведущего и активные НПС. */
  buildOptions(input: SpeakerOptionsInput): ChatSpeakerOption[] {
    const user = input.user;
    if (user === null) return [];

    const ownCharacters = input.memberships
      .filter((membership) =>
        gameMembershipEligibilityService.canSpeakAsCharacter({
          membershipStatus: membership.membershipStatus,
          characterOwnerId: membership.characterOwnerId,
          currentUserId: user.id,
          approved: membership.approvedCharacterVersion,
          actual: input.moderationByCharacterId[membership.characterId]?.actualCharacterVersion ?? null,
        }),
      )
      .map<ChatSpeakerOption>((membership) => ({
        key: `character:${membership.characterId}`,
        label: membership.characterName,
        speaker: { kind: 'character', characterId: membership.characterId, characterName: membership.characterName },
      }));

    if (!input.canEdit) return ownCharacters;

    return [
      { key: 'gm', label: 'Ведущий', speaker: { kind: 'gm' } },
      ...ownCharacters,
      ...input.npcs
        .filter((npc) => npc.status === 'active')
        .map<ChatSpeakerOption>((npc) => ({
          key: `npc:${npc.id}`,
          label: npc.name,
          speaker: { kind: 'npc', npcId: npc.id, npcName: npc.name },
        })),
    ];
  }

  /** Принимает ключ хода, только если источник речи доступен; иначе сохраняется текущий выбор. */
  resolveActiveKey(lastTurnId: string | null, options: ChatSpeakerOption[]): string | null {
    if (lastTurnId === null) return null;

    return options.some((option) => option.key === lastTurnId) ? lastTurnId : null;
  }

  canSpeakAsEntity(entityKey: string, options: ChatSpeakerOption[]): boolean {
    return options.some((option) => option.key === entityKey);
  }

  buildAction(
    activeSpeakerKey: string | null,
    openCard: (key: string) => void,
  ): { icon: string; title: string; onClick: () => void } | null {
    if (activeSpeakerKey === null || activeSpeakerKey === 'gm') return null;
    const key = activeSpeakerKey;

    return {
      icon: 'mdi-card-account-details-outline',
      title: 'Открыть карточку',
      onClick: () => openCard(key),
    };
  }
}
