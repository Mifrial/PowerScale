import { describe, it, expect } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CharacterSenseValue } from '@/modules/Roleplay/Character/Dto/CharacterSenseValue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import { CharacterMigrationService } from '@/modules/Roleplay/Character/Service/CharacterMigrationService';
import { characterEditorService } from '@/modules/Roleplay/Character/Service/Instance/characterEditorService';
import { characterBuildService } from '@/modules/Roleplay/Character/Service/Instance/characterBuildService';
import { versions } from '@/modules/Roleplay/Character/Mock/mockCharacters';
import { fetchRevision } from '@/modules/Roleplay/RuleSpace/Mock/mockSpaces';

const dim = (base: number, size = 0) => ({ base, size });

const base = (id: number | null, code: string, type: Rule['type'], name: string, spec?: Rule['spec']): Rule => ({
  id,
  code,
  type,
  name,
  description: `Описание ${name}`,
  spaceId: 1,
  keywordIds: [],
  mechanics: [],
  createdAt: 1767225600,
  spec,
});

/** Минимальный валидный набор правил: раса + характеристики + способность + предмет. */
function makeRules(): Rule[] {
  return [
    base(1, 'strength', 'characteristic', 'Сила', { type: 'characteristic', group: 'primary' }),
    base(2, 'dexterity', 'characteristic', 'Ловкость', { type: 'characteristic', group: 'primary' }),
    base(3, 'human', 'race', 'Человек', {
      parent_race_code: null,
      cost_os: 0,
      characteristics: [
        { characteristic_code: 'strength', mode: 'purchased', base: dim(3), purchase: [{ cost: 1, value: dim(4) }] },
        { characteristic_code: 'dexterity', mode: 'fixed', base: dim(4) },
      ],
      abilities: [],
    }),
    base(4, 'toughness', 'ability', 'Стойкость', {
      type: 'trait',
      zones: { os: { kind: 'array', levels_cost: [2] } },
      requirements: [
        { level: 1, requirements: [{ type: 'characteristic_value', characteristic_code: 'strength', min: dim(3) }] },
      ],
      grants: [],
      parent_ability_code: null,
    }),
    base(5, 'focus', 'ability', 'Сосредоточенность', {
      type: 'trait',
      zones: { os: { kind: 'array', levels_cost: [3] } },
      requirements: [{ level: 1, requirements: [{ type: 'has_ability', ability_code: 'toughness', min_level: 1 }] }],
      grants: [],
      parent_ability_code: null,
    }),
    base(6, 'sword', 'item', 'Меч', {
      category: 'other',
      cost_gm: 10,
      weight: null,
      special_rule_codes: [],
    }),
    base(7, 'vision', 'sense', 'Зрение', {
      type: 'sense',
      status: 'precise',
      radius: dim(30),
      auto_add: true,
    }),
  ];
}

/** Правила с магическим ядром: способность выдаёт предмет, предмет даёт `magic-power`. */
function makeCoreRules(): Rule[] {
  return [
    ...makeRules(),
    base(20, 'magic-power', 'characteristic', 'Магическая мощь', { type: 'characteristic', group: 'magic' }),
    base(21, 'magic-core-capacity', 'ability', 'Врождённое ядро', {
      type: 'trait',
      zones: { os: { kind: 'array', levels_cost: [2] } },
      requirements: [],
      parameters: [
        {
          code: 'x',
          label: 'X',
          resolution: 'purchase',
          kind: 'dimensional',
          default: dim(3),
          min: dim(3, -1),
          max: dim(5, 1),
        },
      ],
      grants: [
        {
          level: 1,
          grants: [{ type: 'item', item_code: 'magic-core', quantity: 1, parameters: { power: 'x' } }],
        },
      ],
      parent_ability_code: null,
    }),
    base(22, 'magic-core', 'item', 'Магическое ядро', {
      category: 'equipment',
      cost_gm: null,
      weight: null,
      innate: true,
      special_rule_codes: [],
      grants: [
        {
          type: 'characteristic_parameter',
          characteristic_code: 'magic-power',
          parameter_code: 'power',
          per_unit: 1,
          permanent: true,
        },
      ],
    }),
  ];
}

/** Старая ревизия: ядро есть, но мощь ещё не привязана к экземпляру. */
function makeLegacyCoreRules(): Rule[] {
  return [
    ...makeRules(),
    base(20, 'magic-power', 'characteristic', 'Магическая мощь', { type: 'characteristic', group: 'magic' }),
    base(21, 'magic-core-capacity', 'ability', 'Врождённое ядро', {
      type: 'trait',
      zones: { os: { kind: 'array', levels_cost: [2] } },
      requirements: [],
      parameters: [
        {
          code: 'x',
          label: 'X',
          resolution: 'purchase',
          kind: 'dimensional',
          default: dim(3),
          min: dim(3, -1),
          max: dim(5, 1),
        },
      ],
      grants: [{ level: 1, grants: [{ type: 'item', item_code: 'magic-core', quantity: 1 }] }],
      parent_ability_code: null,
    }),
    base(22, 'magic-core', 'item', 'Магическое ядро', {
      category: 'equipment',
      cost_gm: null,
      weight: null,
      innate: true,
      special_rule_codes: [],
    }),
  ];
}

function makeVersion(senses: CharacterVersion['senses'] = []): CharacterVersion {
  return {
    name: 'Тест',
    shortDescription: null,
    fullDescription: null,
    spaceCode: 'space',
    rulesRevision: 1,
    raceRuleCode: 'human',
    characteristics: [
      { ruleCode: 'strength', base: dim(3), modifiers: [] },
      { ruleCode: 'dexterity', base: dim(4), modifiers: [] },
    ],
    resources: [],
    abilities: [{ ruleCode: 'toughness', level: 1 }],
    points: { osSpent: 2, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: 25 },
    money: 10,
    ageYears: null,
    inventory: [{ id: 1, ruleCode: 'sword', quantity: 1, equipped: false }],
    states: [],
    senses,
    budgets: { osTotal: 10, moneyBudget: 100 },
  };
}

const service = new CharacterMigrationService();

function migrate(version: CharacterVersion, oldRules: Rule[], newRules: Rule[]) {
  return service.migrate({
    version,
    oldRules,
    oldSpaceId: 1,
    newRules,
    newSpaceId: 2,
    newSpaceCode: 'new-space',
    newRevision: 2,
    effectiveLimits: {
      osTotal: version.budgets?.osTotal ?? null,
      orTotal: version.points.orTotal,
      moneyBudget: version.budgets?.moneyBudget ?? null,
    },
  });
}

describe('CharacterMigrationService', () => {
  it('добавляет поля статуса и дальности старому экземпляру чувства', () => {
    const legacySense = { ruleCode: 'vision', value: 0, modifiers: [] } as unknown as CharacterSenseValue;
    const result = migrate(makeVersion([legacySense]), makeRules(), makeRules());

    expect(result.version.senses[0]).toMatchObject({
      status: 'precise',
      radius: { base: 30, size: 0 },
    });
  });

  it('чистый ремап по code: id правила сменился, версия ссылается на новый id (kind ok)', () => {
    const oldRules = makeRules();
    const newRules = makeRules().map((rule) => (rule.code === 'toughness' ? { ...rule, id: null } : rule));
    const result = migrate(makeVersion(), oldRules, newRules);
    expect(result.kind).toBe('ok');
    expect(result.version.rulesRevision).toBe(2);
    expect(result.version.spaceCode).toBe('new-space');
    expect(result.version.abilities[0].ruleCode).toBe('toughness');
    expect(result.problems).toHaveLength(0);
  });

  it('удалённое правило способности → конфликт, способность сброшена', () => {
    const oldRules = makeRules();
    const newRules = makeRules().filter((rule) => rule.code !== 'toughness');
    const result = migrate(makeVersion(), oldRules, newRules);
    expect(result.kind).toBe('conflicts');
    expect(result.problems.some((problem) => problem.kind === 'removedRule')).toBe(true);
    expect(result.version.abilities).toHaveLength(0);
  });

  it('удалённая раса → конфликт, раса сброшена', () => {
    const oldRules = makeRules();
    const newRules = makeRules().filter((rule) => rule.code !== 'human');
    const result = migrate(makeVersion(), oldRules, newRules);
    expect(result.kind).toBe('conflicts');
    expect(result.problems.some((problem) => problem.kind === 'raceRemoved')).toBe(true);
    expect(result.version.raceRuleCode).toBeNull();
  });

  it('предмет с удалённым правилом → кастомный «предмет мастера» (не конфликт)', () => {
    const oldRules = makeRules();
    const newRules = makeRules().filter((rule) => rule.code !== 'sword');
    const result = migrate(makeVersion(), oldRules, newRules);
    expect(result.kind).not.toBe('conflicts');
    expect(result.convertedItems).toBe(1);
    const item = result.version.inventory[0];
    expect(item.ruleCode).toBeNull();
    expect(item.name).toBe('Меч');
    expect(item.quantity).toBe(1);
  });

  it('удорожание способности → перерасход реального лимита (конфликт + красный diff)', () => {
    const oldRules = makeRules();
    const newRules = makeRules().map((rule) =>
      rule.code === 'toughness'
        ? base(null, 'toughness', 'ability', 'Стойкость', {
            type: 'trait',
            zones: { os: { kind: 'array', levels_cost: [20] } },
            requirements: [],
            grants: [],
            parent_ability_code: null,
          })
        : rule,
    );
    const result = migrate(makeVersion(), oldRules, newRules);
    expect(result.kind).toBe('conflicts');
    expect(result.problems.some((problem) => problem.kind === 'budgetOverrun' && problem.label === 'ОС')).toBe(true);
    expect(result.diffs.some((diff) => diff.label === 'ОС' && diff.tone === 'red')).toBe(true);
  });

  it('невыполненные требования способности → способность сброшена (конфликт)', () => {
    const oldRules = makeRules();
    const newRules = makeRules().map((rule) =>
      rule.code === 'toughness'
        ? base(null, 'toughness', 'ability', 'Стойкость', {
            type: 'trait',
            zones: { os: { kind: 'array', levels_cost: [2] } },
            requirements: [
              {
                level: 1,
                requirements: [{ type: 'characteristic_value', characteristic_code: 'strength', min: dim(6) }],
              },
            ],
            grants: [],
            parent_ability_code: null,
          })
        : rule,
    );
    const result = migrate(makeVersion(), oldRules, newRules);
    expect(result.kind).toBe('conflicts');
    expect(result.problems.some((problem) => problem.kind === 'unmetRequirement')).toBe(true);
    expect(result.version.abilities).toHaveLength(0);
  });

  it('изменение значения характеристики → resolved с diff (нейтрально)', () => {
    const oldRules = makeRules();
    const newRules = makeRules().map((rule) =>
      rule.code === 'human'
        ? base(null, 'human', 'race', 'Человек', {
            parent_race_code: null,
            cost_os: 0,
            characteristics: [
              {
                characteristic_code: 'strength',
                mode: 'purchased',
                base: dim(4),
                purchase: [{ cost: 1, value: dim(5) }],
              },
              { characteristic_code: 'dexterity', mode: 'fixed', base: dim(4) },
            ],
            abilities: [],
          })
        : rule,
    );
    const result = migrate(makeVersion(), oldRules, newRules);
    expect(result.kind).toBe('resolved');
    expect(result.diffs.some((diff) => diff.label === 'Сила')).toBe(true);
  });

  it('label проблемы удалённого правила — имя правила (не ruleCode)', () => {
    const oldRules = makeRules();
    const newRules = makeRules().filter((rule) => rule.code !== 'toughness');
    const result = migrate(makeVersion(), oldRules, newRules);
    const problem = result.problems.find((entry) => entry.kind === 'removedRule');
    expect(problem?.label).toBe('Стойкость');
  });

  it('характеристика не показывает ложный диф (сохранённое vs вычисленное)', () => {
    // Сохранённая база Ловкости {3}, но раса даёт fixed 4 — модель (и старая, и новая) даёт 4.
    // Честный диф сравнивает значения обеих моделей — ложного «3 → 4» нет.
    const version = makeVersion();
    version.characteristics = [
      { ruleCode: 'strength', base: dim(3), modifiers: [] },
      { ruleCode: 'dexterity', base: dim(3), modifiers: [] },
    ];
    const result = migrate(version, makeRules(), makeRules());
    expect(result.diffs.some((diff) => diff.label === 'Ловкость')).toBe(false);
  });

  it('каскад: удаление правила роняет зависимую способность (обе в abilities)', () => {
    const version = makeVersion();
    version.abilities = [
      { ruleCode: 'toughness', level: 1 },
      { ruleCode: 'focus', level: 1 },
    ];
    const oldRules = makeRules();
    const newRules = makeRules().filter((rule) => rule.code !== 'toughness');
    const result = migrate(version, oldRules, newRules);
    const removed = result.abilities.filter((change) => change.kind === 'removed');
    expect(removed.map((change) => change.label)).toContain('Стойкость');
    expect(removed.map((change) => change.label)).toContain('Сосредоточенность');
    expect(result.version.abilities).toHaveLength(0);
  });

  it('бюджетный сдвиг объясняется способностями (пересчитанная стоимость)', () => {
    const oldRules = makeRules();
    const newRules = makeRules().map((rule) =>
      rule.code === 'toughness'
        ? base(null, 'toughness', 'ability', 'Стойкость', {
            type: 'trait',
            zones: { os: { kind: 'array', levels_cost: [20] } },
            requirements: [],
            grants: [],
            parent_ability_code: null,
          })
        : rule,
    );
    const result = migrate(makeVersion(), oldRules, newRules);
    const osDiff = result.diffs.find((diff) => diff.label === 'ОС');
    expect(osDiff).toBeDefined();
    expect(osDiff?.explanation).toContain('Стойкость');
  });

  it('потолок на основе отсутствующей характеристики не ужимает характеристику в отрицательное', () => {
    const rules: Rule[] = [
      base(null, 'strength', 'characteristic', 'Сила', { type: 'characteristic', group: 'primary' }),
      base(null, 'reaction', 'characteristic', 'Реакция', {
        type: 'characteristic',
        group: 'base',
        automatic: true,
      }),
      base(null, 'shield', 'item', 'Щит', {
        category: 'equipment',
        cost_gm: 100,
        weight: null,
        special_rule_codes: [],
        block_profile: { efficiency: { base: 3, size: 0 }, defense: { base: 4, size: 0 }, resistances: [] },
        shield: {
          min_strength: { base: 3, size: 1 },
          durability: { base: 4, size: 0 },
          characteristic_limits: [
            {
              characteristic_code: 'reaction',
              limit: { type: 'characteristic', characteristic_code: 'strength', modifier: -3 },
            },
          ],
        },
      }),
    ];
    const version = {
      ...makeVersion(),
      // Расы нет → Сила не выводится моделью; сохранённая база Силы не участвует в модели.
      characteristics: [{ ruleCode: 'strength', base: dim(3), modifiers: [] }],
      inventory: [{ id: 1, ruleCode: 'shield', quantity: 1, equipped: true }],
    };
    const model = characterEditorService.build(characterBuildService.fromVersion(version, 1, rules), rules, {
      osTotal: null,
      orTotal: null,
      moneyBudget: null,
    });
    const reaction = model.characteristics.find((characteristic) => characteristic.code === 'reaction');
    expect(reaction).toBeDefined();
    expect(reaction?.value.base ?? 0).toBeGreaterThanOrEqual(3);
  });

  it('Гаррик (Ацелатль, rev6 → rev12): раса валидна, характеристики не теряются, «Ночное зрение» — конфликт', async () => {
    const version = versions[3];
    expect(version.raceRuleCode).toBe('acelatl');
    const oldRules = (await fetchRevision(2, 6)).rules;
    const newRules = (await fetchRevision(2, 12)).rules;
    const result = service.migrate({
      version,
      oldRules,
      oldSpaceId: 2,
      newRules,
      newSpaceId: 2,
      newSpaceCode: 'actual',
      newRevision: 12,
      effectiveLimits: {
        osTotal: version.budgets?.osTotal ?? null,
        orTotal: version.points.orTotal,
        moneyBudget: version.budgets?.moneyBudget ?? null,
      },
    });
    expect(result.kind).toBe('conflicts');
    expect(result.problems.some((problem) => problem.kind === 'removedRule' && problem.label === 'Ночное зрение')).toBe(
      true,
    );
    expect(result.problems.some((problem) => problem.kind === 'lostCharacteristic')).toBe(false);
    expect(result.problems.some((problem) => problem.kind === 'raceBroken')).toBe(false);
    expect(result.version.raceRuleCode).toBe('acelatl');
  });

  it('раса без базовых характеристик: характеристики «исчезнут», раса сброшена', () => {
    const rules: Rule[] = [
      base(null, 'strength', 'characteristic', 'Сила', { type: 'characteristic', group: 'primary' }),
      base(null, 'empty-race', 'race', 'Пустая раса', {
        parent_race_code: null,
        cost_os: 0,
        characteristics: [],
        abilities: [],
      }),
    ];
    const version = {
      ...makeVersion(),
      raceRuleCode: 'empty-race',
      characteristics: [{ ruleCode: 'strength', base: dim(3), modifiers: [] }],
    };
    const result = migrate(version, rules, rules);
    expect(result.problems.some((problem) => problem.kind === 'lostCharacteristic' && problem.label === 'Сила')).toBe(
      true,
    );
    expect(result.problems.some((problem) => problem.kind === 'raceBroken')).toBe(true);
    expect(result.version.raceRuleCode).toBeNull();
  });

  it('грант ядра меняет состав → конфликт, diff предмета и путь в редактор', () => {
    const rules = makeCoreRules();
    const version: CharacterVersion = {
      ...makeVersion(),
      abilities: [{ ruleCode: 'magic-core-capacity', level: 1, parameters: { x: dim(4) } }],
    };
    const result = migrate(version, makeLegacyCoreRules(), rules);

    expect(result.kind).toBe('conflicts');
    const item = result.diffs.find((diff) => diff.label === 'Инвентарь');
    expect(item?.tone).toBe('green');
    expect(item?.after).toContain('Магическое ядро 4');
    expect(
      result.version.inventory.some(
        (row) => row.ruleCode === 'magic-core' && row.grantedBy?.ruleCode === 'magic-core-capacity',
      ),
    ).toBe(true);
    expect(result.diffs.some((diff) => diff.label === 'Магическая мощь' && diff.tone === 'green')).toBe(true);
  });

  it('compareCurrent: добавленная способность и изменение характеристики видны в сравнении', () => {
    const oldRules = makeRules();
    const newRules = [
      ...makeRules(),
      base(null, 'might', 'ability', 'Мощь', {
        type: 'trait',
        zones: { os: { kind: 'array', levels_cost: [3] } },
        requirements: [],
        grants: [
          {
            level: 1,
            grants: [
              {
                type: 'characteristic_modify',
                characteristic_code: 'strength',
                amount: { type: 'fixed', value: 2 },
                source_code: 'training',
              },
            ],
          },
        ],
        parent_ability_code: null,
      }),
    ];
    const original = makeVersion();
    const draft = characterBuildService.fromVersion(original, 1, newRules);
    draft.abilities = [...draft.abilities, { ruleCode: 'might', level: 1 }];
    const result = service.compareCurrent(original, draft, oldRules, newRules, {
      osTotal: original.budgets?.osTotal ?? null,
      orTotal: original.points.orTotal,
      moneyBudget: original.budgets?.moneyBudget ?? null,
    });
    expect(result.abilities.some((change) => change.kind === 'added' && change.label === 'Мощь')).toBe(true);
    const strength = result.diffs.find((diff) => diff.label === 'Сила');
    expect(strength).toBeDefined();
    expect(strength?.before).toBe('3');
    expect(strength?.after).toBe('5');
  });

  it('compareCurrent: параметрическая способность — подпись с значением и реальная цена (Врождённая Сила 2 = 4 ОС)', async () => {
    const original = versions[3];
    const oldRules = (await fetchRevision(2, 6)).rules;
    const newRules = (await fetchRevision(2, 12)).rules;
    const draft = characterBuildService.fromVersion(original, 2, newRules);
    const innate = newRules.find((rule) => rule.code === 'innate-strength');
    draft.abilities = [...draft.abilities, { ruleCode: innate?.code ?? '', level: 1, parameters: { x: 2 } }];
    const result = service.compareCurrent(original, draft, oldRules, newRules, {
      osTotal: original.budgets?.osTotal ?? null,
      orTotal: original.points.orTotal,
      moneyBudget: original.budgets?.moneyBudget ?? null,
    });
    const added = result.abilities.find((change) => change.kind === 'added');
    expect(added?.label).toBe('Врождённая Сила 2');
    expect(added?.costAfter).toBe(4);
    const osDiff = result.diffs.find((diff) => diff.label === 'ОС');
    expect(osDiff?.explanation).toContain('+4 ОС');
    // Значение характеристики, ограниченное потолком снаряжения (щит: Сила − 3) — с пояснением.
    const dexterity = result.diffs.find((diff) => diff.label === 'Ловкость');
    expect(dexterity?.explanation).toContain('потолок');
  });

  it('derived has_ability: без keywords удар сброшен, со справочником — нет', () => {
    const catalog: Keyword[] = [{ id: 1, code: 'section-melee', name: 'Ближний бой', description: '', active: true }];
    const method: Rule = {
      ...base(8, 'melee-method', 'ability', 'Фехтование', {
        type: 'skill',
        zones: { os: { kind: 'array', levels_cost: [2] } },
        requirements: [],
        grants: [],
        parent_ability_code: null,
      }),
      keywordIds: [1],
    };
    const derived = base(9, 'skill-melee', 'ability', 'Навыки боя', {
      type: 'skill',
      zones: {},
      requirements: [],
      grants: [],
      parent_ability_code: null,
      derived_level: { source_keyword: 'section-melee', thresholds: [2, 8, 16] },
    });
    const strike = base(10, 'power-strike', 'ability', 'Силовой удар', {
      type: 'action',
      zones: { os: { kind: 'array', levels_cost: [1] } },
      requirements: [{ level: 1, requirements: [{ type: 'has_ability', ability_code: 'skill-melee', min_level: 1 }] }],
      grants: [],
      parent_ability_code: null,
      action_components: [],
    });
    const rules = [...makeRules(), method, derived, strike];
    const version: CharacterVersion = {
      ...makeVersion(),
      abilities: [
        { ruleCode: 'toughness', level: 1 },
        { ruleCode: 'melee-method', level: 1 },
        { ruleCode: 'power-strike', level: 1 },
      ],
    };
    const limits = {
      osTotal: version.budgets?.osTotal ?? null,
      orTotal: version.points.orTotal,
      moneyBudget: version.budgets?.moneyBudget ?? null,
    };
    const withoutKeywords = service.migrate({
      version,
      oldRules: rules,
      oldSpaceId: 1,
      newRules: rules,
      newSpaceId: 1,
      newSpaceCode: 'space',
      newRevision: 1,
      effectiveLimits: limits,
    });
    expect(withoutKeywords.version.abilities.some((ability) => ability.ruleCode === 'power-strike')).toBe(false);
    expect(
      withoutKeywords.problems.some(
        (problem) => problem.kind === 'unmetRequirement' && problem.label === 'Силовой удар',
      ),
    ).toBe(true);

    const withKeywords = service.migrate({
      version,
      oldRules: rules,
      oldSpaceId: 1,
      newRules: rules,
      newSpaceId: 1,
      newSpaceCode: 'space',
      newRevision: 1,
      effectiveLimits: limits,
      keywords: catalog,
    });
    expect(withKeywords.version.abilities.some((ability) => ability.ruleCode === 'power-strike')).toBe(true);
    expect(
      withKeywords.problems.some((problem) => problem.kind === 'unmetRequirement' && problem.label === 'Силовой удар'),
    ).toBe(false);
  });

  it('дар без ссылки расы снимается при миграции и показывается проблемой', () => {
    const catalog: Keyword[] = [{ id: 1, code: 'gift', name: 'Дар', description: '', active: true }];
    const gift: Rule = {
      ...base(20, 'gift-core', 'ability', 'Врождённое ядро', {
        type: 'trait',
        zones: { os: { kind: 'array', levels_cost: [2] } },
        requirements: [],
        grants: [],
        parent_ability_code: null,
      }),
      keywordIds: [1],
    };
    const rulesWith = (withReference: boolean): Rule[] =>
      [...makeRules(), gift].map((rule) =>
        rule.code === 'human'
          ? {
              ...rule,
              spec: {
                ...(rule.spec as unknown as Record<string, unknown>),
                abilities: withReference ? [{ ability_code: 'gift-core', automatic: false }] : [],
              } as Rule['spec'],
            }
          : rule,
      );
    const version: CharacterVersion = {
      ...makeVersion(),
      abilities: [{ ruleCode: 'gift-core', level: 1 }],
    };
    const limits = {
      osTotal: version.budgets?.osTotal ?? null,
      orTotal: version.points.orTotal,
      moneyBudget: version.budgets?.moneyBudget ?? null,
    };
    const migrateWith = (withReference: boolean) =>
      service.migrate({
        version,
        oldRules: rulesWith(withReference),
        oldSpaceId: 1,
        newRules: rulesWith(withReference),
        newSpaceId: 2,
        newSpaceCode: 'new-space',
        newRevision: 2,
        effectiveLimits: limits,
        keywords: catalog,
      });

    const withoutReference = migrateWith(false);
    expect(withoutReference.version.abilities.some((ability) => ability.ruleCode === 'gift-core')).toBe(false);
    expect(
      withoutReference.problems.some(
        (problem) => problem.kind === 'unavailableGift' && problem.label === 'Врождённое ядро',
      ),
    ).toBe(true);

    const withReference = migrateWith(true);
    expect(withReference.version.abilities.some((ability) => ability.ruleCode === 'gift-core')).toBe(true);
    expect(withReference.problems.some((problem) => problem.kind === 'unavailableGift')).toBe(false);
  });
});
