import { describe, expect, it } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { FormulaContext } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { formulaEvaluationService, stateEffectiveFieldsService } from '@/modules/Roleplay/Character/init';
import { StateTickMathService } from '@/modules/Roleplay/Game/Service/StateTickMathService';
import { stateTickGraphService } from '@/modules/Roleplay/Rule/init';

const engine = new StateTickMathService(stateEffectiveFieldsService, formulaEvaluationService, stateTickGraphService);
const context: FormulaContext = { characteristicValues: new Map(), abilityLevels: new Map() };

function stateRule(code: string, spec: Record<string, unknown>): Rule {
  return { code, type: 'state', spec: { effects: [], ...spec } } as unknown as Rule;
}

function version(states: CharacterVersion['states']): CharacterVersion {
  return { name: 'Test', states, abilities: [] } as unknown as CharacterVersion;
}

describe('StateTickMathService', () => {
  it('damage_over_time стреляет из value и снимает период', () => {
    const rules = [
      stateRule('burning', {
        value_type: 'number',
        aggregation: 'sum',
        ticks: [
          {
            type: 'damage_over_time',
            damage: { kind: 'value' },
            damage_type_code: 'fire',
            periodicity: { kind: 'literal', value: 1, step: 'turn' },
          },
        ],
      }),
    ];
    const plan = engine.plan({ version: version([{ stateRuleCode: 'burning', value: 3, id: 1 }]), rules, context });

    expect(plan.damage).toHaveLength(1);
    expect(plan.damage[0]?.amount).toEqual({ base: 3, size: 0 });
    expect(plan.damage[0]?.damageTypeCode).toBe('fire');
  });

  it('яд: period 2 ждёт ход, затем бьёт и затухает по параметру силы', () => {
    const rules = [
      stateRule('poisoning', {
        value_type: 'flag',
        aggregation: 'independent',
        ticks: [
          {
            type: 'damage_over_time',
            damage: { kind: 'parameter', parameter: 'strength' },
            damage_type_code: 'poison-1',
            periodicity: { kind: 'literal', value: 2, step: 'turn' },
          },
        ],
      }),
    ];
    const initial = version([
      {
        stateRuleCode: 'poisoning',
        id: 1,
        parameters: { strength: { base: 3, size: 1 }, decay: { kind: 'fixed', value: 1 } },
      },
    ]);
    const first = engine.plan({ version: initial, rules, context });
    expect(first.damage).toEqual([]);

    const second = engine.plan({ version: first.version, rules, context });
    expect(second.damage).toHaveLength(1);
    expect(second.damage[0]?.amount).toEqual({ base: 3, size: 1 });
    expect(second.version.states[0]?.parameters?.strength).toEqual({ base: 5, size: 0 });
  });

  it('state_add переносит урон из раны в кровь, state_raise поднимает истощение', () => {
    const rules = [
      stateRule('wound', {
        value_type: 'number',
        aggregation: 'independent',
        parameters: [{ code: 'bandage', type: 'int', default: 0 }],
        ticks: [
          {
            type: 'state_add',
            target_state_code: 'blood',
            amount: {
              type: 'subtract',
              items: [
                { type: 'state_field', field: 'value' },
                { type: 'state_field', field: 'parameters.bandage' },
              ],
            },
          },
        ],
      }),
      stateRule('blood', {
        value_type: 'number',
        aggregation: 'sum',
        ticks: [{ type: 'state_raise', target_state_code: 'exhaustion', every: 10, offset: 0 }],
      }),
      stateRule('exhaustion', { value_type: 'number', aggregation: 'sum', increase_check_code: 'check-exhaustion' }),
    ];
    const plan = engine.plan({
      version: version([{ stateRuleCode: 'wound', value: 14, id: 1, parameters: { bandage: 2 } }]),
      rules,
      context,
    });
    const blood = plan.version.states.find((state) => state.stateRuleCode === 'blood');
    expect(blood?.value).toBe(12);
    const fields = stateEffectiveFieldsService.build({ rules, version: plan.version, context });
    expect(fields.exhaustion?.total).toBe(1);
    expect(plan.increase.some((entry) => entry.code === 'exhaustion')).toBe(true);
  });

  it('state_raise добавляет вклад источника поверх истощения другого происхождения', () => {
    const rules = [
      stateRule('wound', {
        value_type: 'number',
        aggregation: 'sum',
        ticks: [
          {
            type: 'state_add',
            target_state_code: 'blood',
            amount: { type: 'fixed', value: 8 },
          },
        ],
      }),
      stateRule('blood', {
        value_type: 'number',
        aggregation: 'sum',
        ticks: [{ type: 'state_raise', target_state_code: 'exhaustion', every: 10, offset: 0 }],
      }),
      stateRule('exhaustion', { value_type: 'number', aggregation: 'sum' }),
    ];
    const plan = engine.plan({
      version: version([
        { stateRuleCode: 'wound', value: 1, id: 1 },
        { stateRuleCode: 'blood', value: 4, id: 2 },
        { stateRuleCode: 'exhaustion', value: 2, id: 3 },
      ]),
      rules,
      context,
    });

    const fields = stateEffectiveFieldsService.build({ rules, version: plan.version, context });
    expect(plan.version.states.find((state) => state.stateRuleCode === 'blood')?.value).toBe(12);
    expect(fields.exhaustion?.total).toBe(3);
    expect(fields.exhaustion?.rows.some((row) => row.derived === true && row.sourceRuleCode === 'blood')).toBe(true);
  });

  it('state_value_step уменьшает значение и снимает строку на нуле', () => {
    const rules = [
      stateRule('deviation', {
        value_type: 'number',
        aggregation: 'independent',
        ticks: [
          {
            type: 'state_value_step',
            field: 'value',
            amount: { type: 'fixed', value: -1 },
            remove_at_zero: true,
          },
        ],
      }),
    ];
    const plan = engine.plan({ version: version([{ stateRuleCode: 'deviation', value: 1, id: 1 }]), rules, context });

    expect(plan.version.states).toEqual([]);
  });

  it('parameter_check по успеху поднимает параметр до потолка value', () => {
    const rules = [
      stateRule('wound', {
        value_type: 'number',
        aggregation: 'independent',
        parameters: [{ code: 'clotting', type: 'int', default: 0 }],
        ticks: [
          {
            type: 'parameter_check',
            check_code: 'check-blood-clotting',
            parameter: 'clotting',
            on_success: 'add_rating',
            clamp_max: 'value',
          },
        ],
      }),
    ];
    const plan = engine.plan({
      version: version([{ stateRuleCode: 'wound', value: 3, id: 1, parameters: { clotting: 1 } }]),
      rules,
      context,
      resolveCheck: () => ({ rating: 2, success: true, label: 'Свёртывание', difficulty: 0 }),
    });

    expect(plan.version.states[0]?.parameters?.clotting).toBe(3);
  });

  it('state_check пишет увечье только на провале и только при приросте', () => {
    const rules = [
      stateRule('blood', {
        value_type: 'number',
        aggregation: 'sum',
        ticks: [
          {
            type: 'state_check',
            check_code: 'check-injury',
            target_state_code: 'maim',
            at_least: 10,
            step: 10,
            difficulty: { kind: 'exponential', base: 2 },
            write: 'failure',
            when: 'always',
          },
        ],
      }),
      stateRule('maim', { value_type: 'number', aggregation: 'sum', maim: true }),
    ];
    const unresolved = engine.plan({
      version: version([{ stateRuleCode: 'blood', value: 20, id: 1 }]),
      rules,
      context,
      resolveCheck: () => ({ rating: 0, success: true, label: 'Увечье', difficulty: 0 }),
    });
    expect(unresolved.version.states.some((state) => state.stateRuleCode === 'maim')).toBe(false);

    const failed = engine.plan({
      version: version([{ stateRuleCode: 'blood', value: 20, id: 1 }]),
      rules,
      context,
      resolveCheck: () => ({ rating: -3, success: false, label: 'Увечье', difficulty: 0 }),
      maimSidecar: (strength) => ({ permanent: false, healTotal: strength, healUnit: 'days' }),
    });
    expect(failed.version.states.find((state) => state.stateRuleCode === 'maim')?.value).toBe(3);
  });
});
