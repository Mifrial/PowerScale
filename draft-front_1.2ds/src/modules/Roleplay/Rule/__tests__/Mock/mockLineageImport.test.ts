import { describe, it, expect } from 'vitest';
import { ruleCatalog } from '@/modules/Roleplay/Rule/Mock/mockRules';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { SpeciesSpec } from '@/modules/Roleplay/Rule/Dto/Race/SpeciesSpec';

const stateSpec = (code: string): StateSpec => {
  const rule = ruleCatalog.find((entry) => entry.code === code && entry.type === 'state');
  expect(rule, code).toBeDefined();

  return rule!.spec as StateSpec;
};

describe('mockLineageImport (G3, Даргран Блют)', () => {
  it('каталог lineage содержит семь кодов и параметр codes с max_choices', () => {
    const spec = stateSpec('lineage');

    expect(Object.keys(spec.effects_by_code ?? {}).sort()).toEqual([
      'lineage-defense',
      'lineage-dexterity',
      'lineage-endurance',
      'lineage-magic',
      'lineage-perception',
      'lineage-resistance',
      'lineage-strength',
    ]);
    expect(spec.parameters).toEqual(
      expect.arrayContaining([
        expect.objectContaining({ code: 'codes', type: 'code', max_choices: 3 }),
        expect.objectContaining({ code: 'duration', type: 'duration' }),
      ]),
    );
    expect(spec.effects_by_code?.['lineage-resistance']?.[0]).toMatchObject({
      type: 'resistance',
      damage_type_code: 'magic-damage',
      source_code: 'lineage',
    });
    expect(spec.effects_by_code?.['lineage-defense']?.[0]).toMatchObject({
      type: 'defense_slot',
      target_item_code: 'skin',
      source_code: 'strengthening',
      durability: 10,
    });
    expect(spec.ticks_by_code?.['lineage-energy']).toEqual([
      {
        type: 'state_remove',
        target_state_code: 'exhaustion',
        amount: { type: 'fixed', value: 1 },
        per_unit: false,
      },
    ]);
  });

  it('dragon-blood — сопутствующее действие с картами параметров и откатом', () => {
    const rule = ruleCatalog.find((entry) => entry.code === 'dragon-blood');
    expect(rule?.type).toBe('ability');
    const spec = rule!.spec as Extract<AbilitySpec, { type: 'action' }>;

    expect(spec.type).toBe('action');
    expect(spec.concomitant).toBe(true);
    expect(spec.requirements).toEqual([
      { level: 1, requirements: [{ type: 'state_absent', state_code: 'lineage-cooldown' }] },
    ]);
    expect(spec.action_effects).toEqual([
      {
        type: 'apply_state',
        state_code: 'lineage',
        parameter_map: { duration: 'n' },
        choices: { codes: 'x' },
      },
      { type: 'apply_state', state_code: 'lineage-cooldown', parameter_map: { duration: 't' } },
    ]);
    expect(spec.parameters?.map((parameter) => parameter.code)).toEqual(['x', 'n', 't']);
    expect(spec.grants?.[0]?.grants).toContainEqual(
      expect.objectContaining({
        type: 'lineage_access',
        codes: [
          'lineage-resistance',
          'lineage-defense',
          'lineage-dexterity',
          'lineage-perception',
          'lineage-strength',
          'lineage-endurance',
          'lineage-magic',
        ],
      }),
    );
  });

  it('вид draconids даёт dragon-blood автоматически', () => {
    const rule = ruleCatalog.find((entry) => entry.code === 'draconids' && entry.type === 'species');
    expect(rule).toBeDefined();
    const spec = rule!.spec as SpeciesSpec;

    expect(spec.abilities).toContainEqual(expect.objectContaining({ ability_code: 'dragon-blood', automatic: true }));
  });
});
