import { describe, expect, it } from 'vitest';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameSceneActorMenuContext } from '@/modules/Roleplay/Game/Service/GameSceneActorMenuService';
import { GameSceneActorMenuService } from '@/modules/Roleplay/Game/Service/GameSceneActorMenuService';

const service = new GameSceneActorMenuService();
const ACTOR = 'character:1' as CombatEntityKey;
const TARGET = 'npc:8' as CombatEntityKey;

function context(patch: Partial<GameSceneActorMenuContext> = {}): GameSceneActorMenuContext {
  return {
    canSelect: false,
    canOpenCard: false,
    actingKey: ACTOR,
    targetKey: TARGET,
    canPairwiseCheck: false,
    canSoloCheck: false,
    canCastSpell: false,
    canTurn: false,
    ...patch,
  };
}

const codes = (patch: Partial<GameSceneActorMenuContext> = {}): string[] =>
  service.items(context(patch)).map((item) => item.code);

describe('GameSceneActorMenuService', () => {
  it('ведущему по чужой фигуре даёт выбор, карточку, атаку и проверку', () => {
    expect(codes({ canSelect: true, canOpenCard: true, canPairwiseCheck: true })).toEqual([
      'select',
      'card',
      'attack',
      'check',
    ]);
  });

  it('без доступа к выбору и карточке оставляет только боевые пункты', () => {
    expect(codes({ canPairwiseCheck: true })).toEqual(['attack', 'check']);
  });

  it('уже выбранной фигуре не предлагает «Выбрать»', () => {
    expect(codes({ canSelect: false })).not.toContain('select');
  });

  it('предлагает поворот, когда фигура может повернуться на месте', () => {
    expect(codes({ canTurn: true })).toContain('turn');
    expect(codes({ canTurn: false })).not.toContain('turn');
  });

  it('объекту без адреса боя не предлагает карточку и действия', () => {
    expect(codes({ targetKey: null, canOpenCard: true, canPairwiseCheck: true })).toEqual([]);
  });

  it('по себе предлагает проверку только при одиночном режиме', () => {
    expect(codes({ targetKey: ACTOR, canSoloCheck: false, canPairwiseCheck: true })).toEqual([]);
    expect(codes({ targetKey: ACTOR, canSoloCheck: true, canPairwiseCheck: false })).toEqual(['check']);
  });

  it('заклинание появляется только при подходящем заклинании у действующего лица', () => {
    expect(codes({ canCastSpell: true })).toContain('spell');
    expect(codes({ canCastSpell: false })).not.toContain('spell');
  });

  it('без действующего лица не предлагает атаку, заклинание и проверку', () => {
    expect(codes({ actingKey: null, canCastSpell: true, canPairwiseCheck: true })).toEqual([]);
  });
});
