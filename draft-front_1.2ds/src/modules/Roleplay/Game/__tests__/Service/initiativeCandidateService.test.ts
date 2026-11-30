import { describe, expect, it } from 'vitest';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import { InitiativeCandidateService } from '@/modules/Roleplay/Game/Service/InitiativeCandidateService';

const service = new InitiativeCandidateService();
const characters = [
  { characterId: 100, characterName: 'Орлет' },
] as unknown as GameCharacterMembership[];
const npcs = [
  { id: 20, name: 'Тестовичок' },
  { id: 21, name: 'Вторец' },
] as unknown as GameNpc[];

describe('InitiativeCandidateService', () => {
  it('создаёт кандидатов для персонажей и НПС из состава сцены', () => {
    const candidates = service.preselected(['character:100', 'npc:20'], characters, npcs);

    expect(candidates.map((candidate) => [candidate.entityKey, candidate.name])).toEqual([
      ['character:100', 'Орлет'],
      ['npc:20', 'Тестовичок'],
    ]);
  });

  it('пропускает неизвестные ключи и не повторяет кандидатов', () => {
    const candidates = service.preselected(
      ['npc:20', 'npc:20', 'npc:999', 'character:999'],
      characters,
      npcs,
    );

    expect(candidates.map((candidate) => candidate.entityKey)).toEqual(['npc:20']);
  });
});
