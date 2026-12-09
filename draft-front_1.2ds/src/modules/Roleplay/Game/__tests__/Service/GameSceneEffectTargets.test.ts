import { describe, expect, it } from 'vitest';
import type { GamePhpSpellCastResult } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastResult';
import { sceneEffectTargetKeys } from '@/modules/Roleplay/Game/Service/GameSceneEffectTargets';

function castResult(overrides: Partial<GamePhpSpellCastResult>): GamePhpSpellCastResult {
  return {
    cast: { difficulty: { base: 0, size: 0 }, needsCheck: false, roll: null },
    spent: 0,
    caster: { type: 'npc', id: 9, sheetVersion: 1 },
    target: null,
    targets: [],
    autoFail: false,
    spellSr: null,
    spellDamage: null,
    injury: null,
    consequence: {},
    ...overrides,
  };
}

describe('sceneEffectTargetKeys', () => {
  it('берёт одиночную цель, когда список целей пуст', () => {
    const keys = sceneEffectTargetKeys(
      castResult({ target: { type: 'npc', id: 6, sheetVersion: 2 }, targets: [] }),
    );

    expect(keys).toEqual(['npc:6']);
  });

  it('берёт список целей площадного каста', () => {
    const keys = sceneEffectTargetKeys(
      castResult({
        target: null,
        targets: [
          { type: 'npc', id: 6, sheetVersion: 2 },
          { type: 'character', id: 3, sheetVersion: 5 },
        ],
      }),
    );

    expect(keys).toEqual(['npc:6', 'character:3']);
  });

  it('без цели и без списка отдаёт пусто', () => {
    expect(sceneEffectTargetKeys(castResult({ target: null, targets: null }))).toEqual([]);
    expect(sceneEffectTargetKeys(castResult({ target: null }))).toEqual([]);
  });
});
