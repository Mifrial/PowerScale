import { describe, expect, it } from 'vitest';
import { ruleCatalog } from '@/modules/Roleplay/Rule/Mock/mockRules';
import { mockRaceImport } from '@/modules/Roleplay/Rule/Mock/mockRaceImport';
import { stateEffectiveFieldsService } from '@/modules/Roleplay/Character/init';
import type { AbilitySpecBase } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpecBase';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { FormulaContext } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { RaceSpec } from '@/modules/Roleplay/Rule/Dto/Race/RaceSpec';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

const byCode = new Map(ruleCatalog.map((rule) => [rule.code, rule]));
const woodyFlesh = byCode.get('woody-flesh')?.spec as AbilitySpecBase | undefined;
const context: FormulaContext = { characteristicValues: new Map(), abilityLevels: new Map() };

describe('Древесная плоть', () => {
  it('карточка за 2 ОС с тремя грантами', () => {
    expect(byCode.get('woody-flesh')?.type).toBe('ability');
    expect(woodyFlesh?.zones).toEqual({ os: { kind: 'array', levels_cost: [2] } });

    const grants = woodyFlesh?.grants?.[0]?.grants ?? [];
    expect(grants).toContainEqual({
      type: 'characteristic_modify',
      characteristic_code: 'endurance',
      amount: { type: 'fixed', value: 1 },
      source_code: 'perfection',
      permanent: true,
    });
    expect(grants).toContainEqual({
      type: 'characteristic_modify',
      characteristic_code: 'endurance',
      amount: { type: 'fixed', value: -3 },
      source_code: 'innate',
      damage_type_codes: ['fire'],
      permanent: true,
    });
    expect(grants).toContainEqual({
      type: 'state_modify',
      target_state_code: 'blood-loss',
      target: 'damage',
      operation: 'divide',
      value: { type: 'fixed', value: 2 },
      permanent: true,
    });
  });

  it('доступна Фэадору без automatic и наследуется Тероном', () => {
    const feador = mockRaceImport.find((rule) => rule.code === 'feador')?.spec as RaceSpec | undefined;

    expect(feador?.abilities).toContainEqual({ ability_code: 'woody-flesh', automatic: false });
    expect(mockRaceImport.find((rule) => rule.code === 'teron')?.spec).toMatchObject({
      parent_race_code: 'feador',
    });
  });

  it('грант делит прирост кровопотери от раны', () => {
    const rules: Rule[] = [
      {
        code: 'blood-loss',
        type: 'state',
        spec: { value_type: 'number', aggregation: 'sum', effects: [] },
      } as unknown as Rule,
      {
        code: 'wound',
        type: 'state',
        spec: {
          value_type: 'number',
          aggregation: 'sum',
          effects: [],
          ticks: [
            {
              type: 'state_add',
              target_state_code: 'blood-loss',
              amount: { type: 'fixed', value: 9 },
            },
          ],
        },
      } as unknown as Rule,
      {
        code: 'woody-flesh',
        type: 'ability',
        spec: {
          type: 'trait',
          zones: {},
          requirements: [],
          parent_ability_code: null,
          grants: [
            {
              level: 1,
              grants: [
                {
                  type: 'state_modify',
                  target_state_code: 'blood-loss',
                  target: 'damage',
                  operation: 'divide',
                  value: { type: 'fixed', value: 2 },
                  permanent: true,
                },
              ],
            },
          ],
        },
      } as unknown as Rule,
    ];
    const version = {
      name: 'Test',
      states: [{ stateRuleCode: 'wound', value: 1, id: 1 }],
      abilities: [{ ruleCode: 'woody-flesh', level: 1 }],
    } as unknown as CharacterVersion;

    const captured = stateEffectiveFieldsService.capture({ version, rules, context });

    expect(captured.plan.damageChains.get('blood-loss')).toEqual([{ operation: 'divide', value: 2 }]);
  });
});
