import { describe, expect, it } from 'vitest';
import { stateRuntimeEffectsService } from '@/modules/Roleplay/Character/init';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { StateFields } from '@/modules/Roleplay/Character/Dto/State/StateFields';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';

function characteristic(code: string, formula?: string): Rule {
  return {
    mechanics: [],
    id: null,
    code,
    type: 'characteristic',
    name: code,
    description: '',
    spaceId: 1,
    spec: formula ? { type: 'characteristic', formula } : { type: 'characteristic' },
    createdAt: 0,
  };
}

function state(code: string, effects: StateSpec['effects']): Rule {
  return {
    mechanics: [],
    id: null,
    code,
    type: 'state',
    name: code,
    description: '',
    spaceId: 1,
    spec: { value_type: 'number', aggregation: 'sum', effects },
    createdAt: 0,
  };
}

function check(code: string, keywordIds: number[] = []): Rule {
  return {
    mechanics: [],
    id: null,
    code,
    type: 'check',
    name: code,
    description: '',
    spaceId: 1,
    spec: { type: 'check', difficulty_input: { kind: 'ask' }, allowed_modes: 'both' },
    keywordIds,
    createdAt: 0,
  };
}

function versionOf(states: CharacterVersion['states'], stateFields?: StateFields): CharacterVersion {
  return { states, ...(stateFields ? { stateFields } : {}) } as CharacterVersion;
}

describe('stateRuntimeEffectsService.characteristicDependsOn', () => {
  it('видит производную min/max', () => {
    const derived: Rule[] = [
      characteristic('strength'),
      characteristic('dexterity'),
      characteristic('might', 'min(strength, dexterity)'),
    ];

    expect(stateRuntimeEffectsService.characteristicDependsOn('might', 'strength', derived)).toBe(true);
    expect(stateRuntimeEffectsService.characteristicDependsOn('might', 'willpower', derived)).toBe(false);
  });
});

describe('stateRuntimeEffectsService scoped check effects', () => {
  it('без кодов действует на все проверки, включая попадание', () => {
    const rules = [state('grace', [{ type: 'check_advantage', amount: 1 }])];
    const version = versionOf([{ stateRuleCode: 'grace', value: 1 }]);

    expect(stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, { kind: 'hit' })).toBe(1);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, { kind: 'check', code: 'deception' }),
    ).toBe(1);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, {
        kind: 'characteristic',
        code: 'willpower',
      }),
    ).toBe(1);
  });

  it('check_codes и characteristic_codes объединяются по OR', () => {
    const rules = [
      characteristic('willpower'),
      state('fear', [
        {
          type: 'check_advantage',
          amount: -1,
          check_codes: ['intimidation'],
          characteristic_codes: ['willpower'],
        },
      ]),
    ];
    const version = versionOf([{ stateRuleCode: 'fear', value: 1 }]);

    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, { kind: 'check', code: 'intimidation' }),
    ).toBe(-1);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, {
        kind: 'check',
        code: 'deception',
        characteristicCode: 'willpower',
      }),
    ).toBe(-1);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, {
        kind: 'characteristic',
        code: 'strength',
        checkCode: 'intimidation',
      }),
    ).toBe(-1);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, { kind: 'check', code: 'deception' }),
    ).toBe(0);
    expect(stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, { kind: 'hit' })).toBe(0);
  });

  it('includes_hit расширяет только эффект с кодами', () => {
    const rules = [
      state('unstable', [{ type: 'check_advantage', amount: -1, check_codes: ['unstable'], includes_hit: true }]),
    ];
    const version = versionOf([{ stateRuleCode: 'unstable', value: 1 }]);

    expect(stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, { kind: 'hit' })).toBe(-1);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, { kind: 'check', code: 'unstable' }),
    ).toBe(-1);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, { kind: 'check', code: 'deception' }),
    ).toBe(0);
  });

  it('читает stateFields: производная даёт эффект, подавленная — нет', () => {
    const rules = [state('attractiveness', [{ type: 'check_advantage', amount: 1, source_code: 'appearance' }])];
    const derived = versionOf([{ stateRuleCode: 'attractiveness', value: 1 }], {
      attractiveness: {
        total: 1,
        rows: [{ stateRuleCode: 'attractiveness', value: 1, derived: true, parameters: {} }],
      },
    });
    const suppressed = versionOf([{ stateRuleCode: 'attractiveness', value: 1 }], {
      attractiveness: {
        total: 1,
        rows: [{ stateRuleCode: 'attractiveness', value: 1, suppressed: true, parameters: {} }],
      },
    });

    expect(
      stateRuntimeEffectsService.checkAdvantageModifiers(derived, rules, { kind: 'check', code: 'seduction' }),
    ).toEqual([{ source_code: 'appearance', source_label: 'внешность', delta: 1 }]);
    expect(
      stateRuntimeEffectsService.checkAdvantageFromStates(suppressed, rules, { kind: 'check', code: 'seduction' }),
    ).toBe(0);
  });

  it('рабочая проекция тика перекрывает сохранённую', () => {
    const rules = [state('fear', [{ type: 'check_advantage', amount: -2 }])];
    const version = versionOf([], {
      fear: { total: 0, rows: [] },
    });
    const working: StateFields = {
      fear: { total: 1, rows: [{ stateRuleCode: 'fear', value: 1, parameters: {} }] },
    };

    expect(stateRuntimeEffectsService.checkAdvantageFromStates(version, rules, { kind: 'hit' })).toBe(0);
    expect(stateRuntimeEffectsService.checkAdvantageModifiers(version, rules, { kind: 'hit' }, working)[0]?.delta).toBe(
      -2,
    );
  });

  it('scoped characteristic_modify не входит в плоские дельты', () => {
    const rules = [
      state('poisoned', [
        {
          type: 'characteristic_modify',
          characteristic_code: 'endurance',
          amount: -1,
          damage_type_groups: ['poison'],
        },
      ]),
      state('weakened', [{ type: 'characteristic_modify', characteristic_code: 'endurance', amount: -2 }]),
    ];
    const version = versionOf([]);
    const effects = stateRuntimeEffectsService.accumulateStateEffects(
      [
        { stateRuleCode: 'poisoned', value: 1 },
        { stateRuleCode: 'weakened', value: 1 },
      ],
      rules,
      version,
    );

    expect(effects.characteristicDeltas.get('endurance')).toBe(-2);
  });
});

describe('stateRuntimeEffectsService scoped characteristic_modify', () => {
  it('собирает дельты только для своей проверки и адресует операнд формулы', () => {
    const rules = [
      characteristic('will'),
      characteristic('fortitude'),
      characteristic('willpower', 'min(will, fortitude)'),
      state('focus', [
        {
          type: 'characteristic_modify',
          characteristic_code: 'will',
          amount: 2,
          check_codes: ['willpower-check'],
        },
      ]),
    ];
    const version = versionOf([{ stateRuleCode: 'focus', value: 1 }]);

    expect(
      stateRuntimeEffectsService.checkCharacteristicModifiersFromStates(version, rules, 'willpower-check', 'willpower'),
    ).toEqual([
      {
        source_code: 'focus',
        source_label: 'Состояние (focus)',
        delta: 2,
        target_code: 'will',
      },
    ]);
    expect(
      stateRuntimeEffectsService.checkCharacteristicModifiersFromStates(version, rules, 'other-check', 'willpower'),
    ).toEqual([]);
  });

  it('check_keywords матчит проверку по признакам', () => {
    const pain: Keyword = { id: 235, code: 'pain', name: 'Боль', description: '', active: true };
    const emotion: Keyword = { id: 236, code: 'emotion', name: 'Эмоции', description: '', active: true };
    const rules = [
      characteristic('willpower'),
      state('trance', [
        {
          type: 'characteristic_modify',
          characteristic_code: 'willpower',
          amount: 3,
          per_unit: true,
          check_keywords: ['pain'],
        },
      ]),
      check('check-pain', [235]),
      check('check-fear', [236]),
    ];
    const version = versionOf([{ stateRuleCode: 'trance', value: 2 }]);

    expect(
      stateRuntimeEffectsService.checkCharacteristicModifiersFromStates(version, rules, 'check-pain', 'willpower', [
        pain,
        emotion,
      ]),
    ).toEqual([
      {
        source_code: 'trance',
        source_label: 'Состояние (trance)',
        delta: 6,
        target_code: 'willpower',
      },
    ]);
    expect(
      stateRuntimeEffectsService.checkCharacteristicModifiersFromStates(version, rules, 'check-fear', 'willpower', [
        pain,
        emotion,
      ]),
    ).toEqual([]);
  });

  it('применяет дельты к операндам и пересчитывает производную', () => {
    const rules = [
      characteristic('will'),
      characteristic('fortitude'),
      characteristic('willpower', 'min(will, fortitude)'),
    ];
    const values = new Map([
      ['will', { base: 3, size: 0 }],
      ['fortitude', { base: 4, size: 0 }],
      ['willpower', { base: 3, size: 0 }],
    ]);

    expect(
      stateRuntimeEffectsService.scopedCharacteristicValue('willpower', values, rules, [
        { source_code: 'focus', source_label: null, delta: 1, target_code: 'will' },
      ]),
    ).toEqual({ base: 4, size: 0 });
  });
});

describe('stateRuntimeEffectsService: эффекты выбранных кодов каталога', () => {
  function lineage(): Rule {
    return {
      mechanics: [],
      id: null,
      code: 'lineage',
      type: 'state',
      name: 'lineage',
      description: '',
      spaceId: 1,
      createdAt: 0,
      spec: {
        value_type: 'flag',
        aggregation: 'max',
        parameters: [{ code: 'codes', type: 'code', max_choices: 2 }],
        effects_by_code: {
          grace: [{ type: 'check_advantage', amount: 1 }],
          curse: [{ type: 'check_advantage', amount: -2 }],
        },
      },
    };
  }

  it('выбранный код даёт check_advantage, невыбранный — нет', () => {
    const rules = [lineage()];
    const selected = versionOf([{ stateRuleCode: 'lineage', parameters: { codes: ['grace'] } }]);
    const idle = versionOf([{ stateRuleCode: 'lineage', parameters: { codes: [] } }]);

    expect(stateRuntimeEffectsService.checkAdvantageFromStates(selected, rules, { kind: 'hit' })).toBe(1);
    expect(stateRuntimeEffectsService.checkAdvantageFromStates(idle, rules, { kind: 'hit' })).toBe(0);
  });

  it('выбирается только указанный код', () => {
    const rules = [lineage()];
    const curse = versionOf([{ stateRuleCode: 'lineage', parameters: { codes: ['curse'] } }]);

    expect(stateRuntimeEffectsService.checkAdvantageFromStates(curse, rules, { kind: 'hit' })).toBe(-2);
  });
});
