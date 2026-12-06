import { describe, expect, it } from 'vitest';
import type { SpellUpgrade } from '@/modules/Roleplay/Rule/Dto/Ability/SpellUpgrade';
import { spellUpgradeNormalizer } from '@/modules/Roleplay/Rule/Service/Spec/SpellUpgradeNormalizer';

describe('SpellUpgradeNormalizer', () => {
  it('старая плоская форма приводится к effects и scope', () => {
    const legacy: SpellUpgrade = {
      action_point_delta: 1,
      check_advantage: 1,
      resistance_penetration_per_step: 2,
      any_path: true,
    };

    const upgrade = spellUpgradeNormalizer.normalize(legacy, null);

    expect(upgrade.activation).toBe('cast');
    expect(upgrade.scope).toEqual({ spell: 'any', path: 'any', keywords: [] });
    expect(upgrade.effects).toEqual([
      { type: 'action_points', value: 1 },
      { type: 'check_advantage', value: 1 },
      { type: 'resistance_penetration', value: 2, per_step: true },
    ]);
    expect(upgrade.steps).toEqual({ required_power_per_step: 1 });
  });

  it('старый any_spell отключает путь и родителя', () => {
    const upgrade = spellUpgradeNormalizer.normalize({ action_point_delta: 0, any_spell: true }, 'parent');

    expect(upgrade.scope.spell).toBe('any');
    expect(upgrade.scope.path).toBe('any');
  });

  it('пакет не меняется', () => {
    const upgrade = spellUpgradeNormalizer.normalize(
      {
        activation: 'cast',
        effects: [{ type: 'range', power_per_step: 1, control_base: 2 }],
        scope: { spell: 'parent', path: 'own', keywords: ['nolomancy'] },
      },
      'gaze',
    );

    expect(upgrade.scope.spell).toBe('parent');
    expect(upgrade.effects).toEqual([{ type: 'range', power_per_step: 1, control_base: 2 }]);
  });
});
