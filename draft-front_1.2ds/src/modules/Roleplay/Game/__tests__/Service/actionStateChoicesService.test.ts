import { describe, expect, it } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { RaceAbilityRef } from '@/modules/Roleplay/Rule/Dto/Race/RaceAbilityRef';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import { ActionStateChoicesService } from '@/modules/Roleplay/Game/Service/ActionStateChoicesService';
import { mockLineageImport } from '@/modules/Roleplay/Rule/Mock/mockLineageImport';
import { mockRaceImport } from '@/modules/Roleplay/Rule/Mock/mockRaceImport';
import { mockRuleImport } from '@/modules/Roleplay/Rule/Mock/mockRuleImport';

function baseRule(code: string, type: Rule['type'], name: string, spec: Rule['spec']): Rule {
  return {
    id: null,
    code,
    type,
    name,
    description: '',
    spaceId: 1,
    keywordIds: [],
    mechanics: [],
    createdAt: 0,
    spec,
  };
}

function strengthRule(): Rule {
  return baseRule('strength', 'characteristic', 'Сила', { type: 'characteristic' });
}

function raceRule(code: string, type: 'race' | 'species', abilities: RaceAbilityRef[]): Rule {
  return baseRule(code, type, code, { parent_race_code: null, abilities } as Rule['spec']);
}

function characterVersion(raceRuleCode: string | null): CharacterVersion {
  return {
    name: 'Тест',
    shortDescription: null,
    fullDescription: null,
    spaceCode: 'razrabotka',
    rulesRevision: 1,
    raceRuleCode,
    characteristics: [],
    resources: [],
    abilities: [],
    points: { osSpent: 0, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: 0 },
    money: 0,
    ageYears: null,
    inventory: [],
    states: [],
    senses: [],
  };
}

function exhaustionRule(): Rule {
  return baseRule('exhaustion', 'state', 'Истощение', { value_type: 'number', aggregation: 'sum' });
}

function lineageRules(): Rule[] {
  return [...structuredClone(mockLineageImport), strengthRule(), exhaustionRule()];
}

/** Ветка Грогхаара: корень, вид и аргхат — потолок родословной задан ссылкой расы. */
function groghaarArghatRules(): Rule[] {
  const tree = mockRaceImport.filter((rule) => ['draconids', 'groghaar', 'groghaar-arghat'].includes(rule.code));

  return [...lineageRules(), ...structuredClone(tree)];
}

/** Обёртка родословной с настраиваемым доступом и правкой x. */
function lineageWrapper(code: string, codes: string[], x: number): Rule {
  const grants: Grant[] = [
    { type: 'lineage_access', codes },
    { type: 'lineage_modify', x, n: 2, t: 6000 },
  ];
  const spec: AbilitySpec = {
    type: 'trait',
    zones: {},
    requirements: [],
    grants: [{ level: 1, grants }],
    parent_ability_code: null,
  };

  return baseRule(code, 'ability', code, spec);
}

function actionOf(rules: Rule[]): Rule {
  const rule = rules.find((entry) => entry.code === 'dragon-blood');
  if (!rule) throw new Error('mockLineageImport: нет правила dragon-blood');

  return rule;
}

const service = new ActionStateChoicesService();

describe('ActionStateChoicesService', () => {
  it('строит группу кодов родословной с подписями из эффектов состояния', () => {
    const rules = lineageRules();
    const groups = service.list({ rule: actionOf(rules), rules, version: characterVersion('human') });

    expect(groups).toHaveLength(1);
    expect(groups[0]).toMatchObject({
      stateCode: 'lineage',
      stateName: 'Даргран Блют',
      parameterCode: 'codes',
      maxChoices: 1,
    });
    expect(groups[0].options).toHaveLength(8);
    expect(groups[0].options.find((option) => option.code === 'lineage-strength')?.label).toBe('Модификатор: Сила +3');
    expect(groups[0].options.find((option) => option.code === 'lineage-energy')?.label).toBe('Снимает 1 с «Истощение»');
  });

  it('берёт потолок из автоматической ссылки вида, а не только из дефолта спеки', () => {
    const rules = [
      ...lineageRules(),
      raceRule('dragonkin', 'species', [
        { ability_code: 'dragon-blood', automatic: true, parameters: { x: { base: 2, size: 0 } } },
      ]),
    ];
    const groups = service.list({ rule: actionOf(rules), rules, version: characterVersion('dragonkin') });

    expect(groups[0]?.maxChoices).toBe(2);
  });

  it('собирает payload и проверяет полноту выбора', () => {
    const rules = [
      ...lineageRules(),
      raceRule('dragonkin', 'species', [
        { ability_code: 'dragon-blood', automatic: true, parameters: { x: { base: 2, size: 0 } } },
      ]),
    ];
    const groups = service.list({ rule: actionOf(rules), rules, version: characterVersion('dragonkin') });
    const chosen = { lineage: { codes: ['lineage-strength', 'lineage-defense'] } };

    expect(service.payload(groups, chosen)).toEqual(chosen);
    expect(service.complete(groups, chosen)).toBe(true);
    expect(service.complete(groups, {})).toBe(false);
    expect(
      service.complete(groups, { lineage: { codes: ['lineage-strength', 'lineage-defense', 'lineage-magic'] } }),
    ).toBe(false);
    expect(service.payload(groups, { lineage: { codes: [] } })).toEqual({});
  });

  it('пустой каталог состояния даёт пустой список', () => {
    const rules = lineageRules();
    const lineage = rules.find((entry) => entry.code === 'lineage');
    if (!lineage) throw new Error('mockLineageImport: нет правила lineage');
    (lineage.spec as StateSpec).effects_by_code = {};
    (lineage.spec as StateSpec).ticks_by_code = {};

    expect(service.list({ rule: actionOf(rules), rules, version: characterVersion(null) })).toEqual([]);
  });

  it('параметр не типа code не даёт группу', () => {
    const rules = lineageRules();
    const spec = actionOf(rules).spec as { action_effects: { choices?: Record<string, string> }[] };
    spec.action_effects[0].choices = { duration: 'x' };

    expect(service.list({ rule: actionOf(rules), rules, version: characterVersion(null) })).toEqual([]);
  });

  it('без правила действия групп нет', () => {
    expect(service.list({ rule: null, rules: lineageRules(), version: characterVersion('human') })).toEqual([]);
  });

  it('ссылка аргхата побеждает ссылку вида и поднимает потолок выбора до 2', () => {
    const rules = groghaarArghatRules();
    const groups = service.list({ rule: actionOf(rules), rules, version: characterVersion('groghaar-arghat') });

    expect(groups[0]?.maxChoices).toBe(2);
    expect(groups[0]?.options).toHaveLength(7);
  });

  it('швач и дархат остаются на базовом x = 1', () => {
    for (const race of ['groghaar-shvach', 'groghaar-darhat']) {
      const rules = groghaarArghatRules();
      const groups = service.list({ rule: actionOf(rules), rules, version: characterVersion(race) });

      expect(groups[0]?.maxChoices).toBe(1);
    }
  });

  it('Полнокровие прибавляет эффект к базе аргхата: 2 + 1 = 3', () => {
    const rules = [
      ...groghaarArghatRules(),
      ...structuredClone(mockRuleImport.filter((rule) => rule.code === 'full-blood')),
    ];
    const version = characterVersion('groghaar-arghat');
    version.abilities = [{ ruleCode: 'full-blood', level: 1 }];

    const groups = service.list({ rule: actionOf(rules), rules, version });

    expect(groups[0]?.maxChoices).toBe(3);
    expect(groups[0]?.options).toHaveLength(7);
  });

  it('Прилив крови виден только после покупки карточки', () => {
    const rules = [
      ...groghaarArghatRules(),
      ...structuredClone(mockRuleImport.filter((rule) => rule.code === 'blood-energy')),
    ];
    const without = characterVersion('groghaar-arghat');
    const base = service.list({ rule: actionOf(rules), rules, version: without });
    expect(base[0]?.options.map((option) => option.code)).not.toContain('lineage-energy');

    const withCard = characterVersion('groghaar-arghat');
    withCard.abilities = [{ ruleCode: 'blood-energy', level: 1 }];
    const unlocked = service.list({ rule: actionOf(rules), rules, version: withCard });
    expect(unlocked[0]?.options).toHaveLength(8);
    expect(unlocked[0]?.options.find((option) => option.code === 'lineage-energy')?.label).toBe(
      'Снимает 1 с «Истощение»',
    );
  });

  it('lineage_access фильтрует каталог, lineage_modify.x задаёт потолок', () => {
    const rules = [...lineageRules(), lineageWrapper('lineage-narrow', ['lineage-strength', 'lineage-defense'], 2)];
    const narrowVersion = characterVersion(null);
    narrowVersion.abilities = [{ ruleCode: 'lineage-narrow', level: 1 }];
    const groups = service.list({ rule: actionOf(rules), rules, version: narrowVersion });

    expect(groups[0]?.options.map((option) => option.code).sort()).toEqual(['lineage-defense', 'lineage-strength']);
    expect(groups[0]?.maxChoices).toBe(2);
  });

  it('обычное действие с choices не даёт групп: выбор кодов только для сопутствующих', () => {
    const rules = lineageRules();
    const rule = actionOf(rules);
    const spec = rule.spec as { concomitant?: boolean };
    delete spec.concomitant;

    expect(service.list({ rule, rules, version: characterVersion('human') })).toEqual([]);
  });
});
