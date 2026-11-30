import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameParticipantCandidate } from '@/modules/Roleplay/Game/Dto/GameParticipantCandidate';

/**
 * Кандидаты для окна инициативы: предзаполненный состав сцены должен попасть
 * в список, даже если автокомплит показывает только персонажей.
 */
export class InitiativeCandidateService {
  /** Кандидаты по ключам состава сцены; неизвестные ключи пропускаются. */
  preselected(
    keys: readonly CombatEntityKey[],
    characters: readonly GameCharacterMembership[],
    npcs: readonly GameNpc[],
  ): GameParticipantCandidate[] {
    const candidates: GameParticipantCandidate[] = [];
    const seen = new Set<string>();
    for (const key of keys) {
      if (seen.has(key)) continue;
      const [kind, rawId] = key.split(':');
      const id = Number(rawId);
      if (!Number.isInteger(id)) continue;

      if (kind === 'character') {
        const membership = characters.find((item) => item.characterId === id);
        if (membership !== undefined) {
          candidates.push(this.characterCandidate(membership));
          seen.add(key);
        }
        continue;
      }

      if (kind === 'npc') {
        const npc = npcs.find((item) => item.id === id);
        if (npc !== undefined) {
          candidates.push({
            entityKey: key,
            kind: 'npc',
            id,
            name: npc.name,
            status: 'active',
            availability: 'admissible',
          });
          seen.add(key);
        }
      }
    }

    return candidates;
  }

  /** Кандидат-персонаж из членства игры. */
  private characterCandidate(membership: GameCharacterMembership): GameParticipantCandidate {
    return {
      entityKey: `character:${membership.characterId}` as CombatEntityKey,
      kind: 'character',
      id: membership.characterId,
      name: membership.characterName,
      status: 'active',
      availability: 'admissible',
    };
  }
}
