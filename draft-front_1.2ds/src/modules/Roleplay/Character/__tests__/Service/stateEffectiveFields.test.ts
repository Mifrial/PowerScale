import { describe, expect, it } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { FormulaContext } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import { stateEffectiveFieldsService } from '@/modules/Roleplay/Character/init';

const context: FormulaContext = { characteristicValues: new Map(), abilityLevels: new Map() };

function state(code: string, spec: Partial<StateSpec>): Rule {
  return {
    code,
    type: 'state',
    spec: { value_type: 'number', aggregation: 'sum', effects: [], ...spec } as StateSpec,
  } as unknown as Rule;
}

function version(states: CharacterVersion['states']): CharacterVersion {
  return { name: 'Test', states, abilities: [] } as unknown as CharacterVersion;
}

describe('StateEffectiveFieldsService set', () => {
  it('берёт последнее значение, а не сумму', () => {
    const fields = stateEffectiveFieldsService.build({
      version: version([
        { stateRuleCode: 'trance', value: 1, id: 1 },
        { stateRuleCode: 'trance', value: 3, id: 2 },
      ]),
      rules: [state('trance', { aggregation: 'set', value_min: 0, value_max: 3 })],
      context,
    });

    expect(fields.trance?.total).toBe(3);
    expect(fields.trance?.rows).toHaveLength(1);
    expect(fields.trance?.rows[0]?.value).toBe(3);
  });

  it('per_unit нулевого источника не трогает цель', () => {
    const fields = stateEffectiveFieldsService.build({
      version: version([
        { stateRuleCode: 'target', value: 2, id: 1 },
        { stateRuleCode: 'source', value: 0, id: 2 },
      ]),
      rules: [
        state('target', { aggregation: 'sum' }),
        state('source', {
          aggregation: 'set',
          effects: [
            {
              type: 'state_modify',
              target_state_code: 'target',
              target: 'value',
              operation: 'multiply',
              value: { type: 'fixed', value: 3 },
              per_unit: true,
            },
          ],
        }),
      ],
      context,
    });

    expect(fields.target?.total).toBe(2);
  });
});

describe('StateEffectiveFieldsService: эффекты выбранных кодов каталога', () => {
  const rules = [
    state('target', { aggregation: 'sum' }),
    state('lineage', {
      value_type: 'flag',
      aggregation: 'max',
      parameters: [{ code: 'codes', type: 'code', max_choices: 2 }],
      effects_by_code: {
        boost: [
          {
            type: 'state_modify',
            target_state_code: 'target',
            target: 'value',
            operation: 'add',
            value: { type: 'fixed', value: 2 },
          },
        ],
      },
    }),
  ];

  it('state_modify выбранного кода меняет цель, невыбранного — нет', () => {
    const selected = stateEffectiveFieldsService.build({
      version: version([
        { stateRuleCode: 'target', value: 1, id: 1 },
        { stateRuleCode: 'lineage', parameters: { codes: ['boost'] } },
      ]),
      rules,
      context,
    });
    expect(selected.target?.total).toBe(3);

    const idle = stateEffectiveFieldsService.build({
      version: version([
        { stateRuleCode: 'target', value: 1, id: 1 },
        { stateRuleCode: 'lineage', parameters: { codes: [] } },
      ]),
      rules,
      context,
    });
    expect(idle.target?.total).toBe(1);
  });
});
