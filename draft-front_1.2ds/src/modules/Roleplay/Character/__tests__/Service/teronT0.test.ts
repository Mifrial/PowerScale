import { describe, it, expect } from 'vitest';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import type { CharacterCreationConfig } from '@/modules/Roleplay/Character/Dto/Editor/CharacterCreationConfig';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { CharacterEditorService } from '@/modules/Roleplay/Character/Service/CharacterEditorService';
import { characterBuildService } from '@/modules/Roleplay/Character/Service/Instance/characterBuildService';
import { characterHttpViewService } from '@/modules/Roleplay/Character/Service/Instance/characterHttpViewService';
import { ruleCatalog } from '@/modules/Roleplay/Rule/Mock/mockRules';
import { keywords as keywordCatalog } from '@/modules/Roleplay/Keyword/Mock/mockKeywords';

const config: CharacterCreationConfig = { osTotal: 20, orTotal: 12, moneyBudget: 100 };
const keywords: Keyword[] = keywordCatalog;
const service = new CharacterEditorService();

function makeBuild(overrides: Partial<CharacterBuild> = {}): CharacterBuild {
  return {
    name: 'Терон',
    shortDescription: null,
    fullDescription: null,
    spaceId: 1,
    spaceCode: 'razrabotka',
    rulesRevision: 5,
    raceRuleCode: null,
    characteristicPurchases: [],
    abilities: [],
    resources: [],
    inventory: [],
    states: [],
    money: 0,
    ageYears: null,
    olTotal: 0,
    ...overrides,
  };
}

const elfShares = [{ zoneCode: 'os' }, { zoneCode: 'spirit', ruleCode: 'fea' }];

const resistanceX4 = (costShares?: CharacterBuild['abilities'][number]['costShares']): CharacterBuild =>
  makeBuild({
    raceRuleCode: 'teron',
    abilities: [
      {
        ruleCode: 'magic-resistance',
        level: 1,
        parameters: { x: { base: 4, size: 0 } },
        ...(costShares ? { costShares } : {}),
      },
    ],
  });

const modelOf = (build: CharacterBuild, rules = ruleCatalog) => service.build(build, rules, config, keywords);
const abilityOf = (build: CharacterBuild, code: string, rules = ruleCatalog) =>
  modelOf(build, rules).abilities.find((ability) => ability.code === code);

describe('T0: дерево рас и Фэа', () => {
  it('карточки дерева: имена Аэдо/Фэадор, лорное описание и без дублей способностей', () => {
    const byCode = new Map(ruleCatalog.map((rule) => [rule.code, rule]));
    expect(byCode.get('aedo')?.name).toBe('Аэдо');
    expect(byCode.get('feador')?.name).toBe('Фэадор');
    expect(byCode.get('teron')?.description).toContain('Терондил');
    expect(byCode.get('teron')?.description).not.toContain('2 ОС');

    const codesOf = (code: string): string[] => {
      const spec = byCode.get(code)?.spec as { abilities?: { ability_code: string }[] } | undefined;

      return (spec?.abilities ?? []).map((ref) => ref.ability_code);
    };
    // Две ступени Сопротивления магии даёт только Фэадор; ядро даёт только Терон.
    expect(codesOf('feador').filter((code) => code === 'magic-resistance')).toHaveLength(2);
    expect(codesOf('feador')).not.toContain('magic-core-capacity');
    expect(codesOf('teron')).not.toContain('magic-resistance');
    expect(codesOf('teron').filter((code) => code === 'magic-core-capacity')).toHaveLength(1);
  });

  it('дополнительный бюджет spirit считается только для эльфов и не попадает в версию', () => {
    const elf = modelOf(makeBuild({ raceRuleCode: 'teron' }));
    expect(elf.budgets.extra?.spirit).toEqual({
      total: 2,
      spent: 0,
      exceeded: false,
      label: 'Фэа',
      sources: ['fea'],
      access: [
        'magic-resistance',
        'cold-resistance',
        'dark-vision',
        'sharp-hearing',
        'excellent-hearing',
        'incredible-hearing',
        'sharp-vision',
        'excellent-vision',
        'incredible-vision',
      ],
    });

    const human = modelOf(makeBuild({ raceRuleCode: 'alierets' }));
    expect(human.budgets.extra).toBeUndefined();
    expect(human.abilities.some((ability) => ability.code === 'fea')).toBe(false);

    const version = service.toVersion(makeBuild({ raceRuleCode: 'teron' }), ruleCatalog, config, keywords);
    expect(version.abilities.some((ability) => ability.ruleCode === 'fea')).toBe(false);
  });

  it('magic-resistance x=4 с взносом: 4 ОС базы + 2 Фэа = 6, двойного счёта 8 нет', () => {
    const model = modelOf(resistanceX4(elfShares));
    expect(model.abilities.find((ability) => ability.code === 'magic-resistance')?.spentByZone).toEqual({
      os: 4,
      spirit: 2,
    });
    expect(model.budgets.extra?.spirit.spent).toBe(2);
    // 2 ОС стоимости расы + 4 ОС базовой доли покупки.
    expect(model.budgets.os.spent).toBe(6);
  });

  it('magic-resistance x=2 целиком за Фэа: 2 очка spirit, обычные ОС не тратятся', () => {
    const model = modelOf(
      makeBuild({
        raceRuleCode: 'teron',
        abilities: [
          {
            ruleCode: 'magic-resistance',
            level: 1,
            parameters: { x: { base: 2, size: 0 } },
            costShares: elfShares,
          },
        ],
      }),
    );
    // 2 ОС уходит только на стоимость расы; покупка оплачена целиком из Фэа.
    expect(model.budgets.os.spent).toBe(2);
    expect(model.budgets.extra?.spirit.spent).toBe(2);
    expect(model.abilities.find((ability) => ability.code === 'magic-resistance')?.spentByZone).toEqual({
      os: 0,
      spirit: 2,
    });
  });

  it('magic-resistance x=4 без взноса стоит 6 ОС и не списывает Фэа задним числом', () => {
    const model = modelOf(resistanceX4());
    expect(model.budgets.extra?.spirit.spent).toBe(0);
    expect(model.abilities.find((ability) => ability.code === 'magic-resistance')?.spentByZone).toEqual({ os: 6 });
    // 2 ОС расы + полная цена 6 ОС.
    expect(model.budgets.os.spent).toBe(8);
  });

  it('кап 3 остаётся в Основе; в Фэа предел из карточки правила только при активном purchase_extension', () => {
    const withGrant = abilityOf(makeBuild({ raceRuleCode: 'teron' }), 'magic-resistance')?.parameters[0];
    expect(withGrant).toMatchObject({
      raceCap: { base: 3, size: 0 },
      max: { base: 3, size: 0 },
      unrestrictedMax: { base: 10, size: 0 },
      extensionUnitCost: 2,
    });

    const withoutGrantRules = ruleCatalog.map((rule) =>
      rule.code === 'fea' ? ({ ...rule, spec: { ...rule.spec, grants: [] } } as Rule) : rule,
    );
    const withoutGrant = abilityOf(makeBuild({ raceRuleCode: 'teron' }), 'magic-resistance', withoutGrantRules)
      ?.parameters[0];
    expect(withoutGrant).toMatchObject({
      raceCap: { base: 3, size: 0 },
      max: { base: 3, size: 0 },
      unrestrictedMax: { base: 3, size: 0 },
    });
    expect(withoutGrant?.extensionUnitCost).toBeUndefined();
  });

  it('покупка целой карточки из spirit: полная цена в extra, синтетическая зона и spentByZone', () => {
    const build = makeBuild({
      raceRuleCode: 'teron',
      abilities: [{ ruleCode: 'dark-vision', level: 1, costShares: [{ zoneCode: 'spirit', ruleCode: 'fea' }] }],
    });
    const model = modelOf(build);
    expect(model.budgets.extra?.spirit.spent).toBe(2);
    const darkVision = model.abilities.find((ability) => ability.code === 'dark-vision');
    expect(darkVision?.spentByZone).toEqual({ os: 0, spirit: 2 });

    const synthetic = darkVision?.zones.find((zone) => zone.zoneCode === 'spirit');
    expect(synthetic).toMatchObject({ kind: 'array', maxLevel: 1, levelCosts: [2] });
    // Базовая зона остаётся с полной ценой, её списание — 0.
    expect(darkVision?.zones.find((zone) => zone.zoneCode === 'os')?.levelCosts).toEqual([2]);
    expect(darkVision?.spentByZone?.os).toBe(0);
    expect(model.senses.find((sense) => sense.treatAsGoodDownTo === 'minimal')).toBeDefined();
  });

  it('costShares переживают toVersion и загрузку через CharacterHttpViewService', () => {
    const build = resistanceX4(elfShares);
    const version = service.toVersion(build, ruleCatalog, config, keywords);
    expect(version.abilities.find((ability) => ability.ruleCode === 'magic-resistance')?.costShares).toEqual(elfShares);

    const loaded = characterHttpViewService.versionFromStored({
      name: version.name,
      rulesRevision: version.rulesRevision,
      choices: { name: version.name, raceCode: 'teron', abilities: version.abilities },
      sheet: {},
    });
    expect(loaded?.abilities.find((ability) => ability.ruleCode === 'magic-resistance')?.costShares).toEqual(elfShares);
  });

  it('applyRace и fromVersion снимают покупку с неактивным spirit-взносом', () => {
    const build = resistanceX4(elfShares);

    const toHuman = characterBuildService.applyRace(build, 'alierets', ruleCatalog, config, keywords);
    expect(toHuman.abilities.some((ability) => ability.ruleCode === 'magic-resistance')).toBe(false);
    const toElf = characterBuildService.applyRace(build, 'teron', ruleCatalog, config, keywords);
    expect(toElf.abilities.find((ability) => ability.ruleCode === 'magic-resistance')?.costShares).toEqual(elfShares);

    const version: CharacterVersion = {
      ...service.toVersion(build, ruleCatalog, config, keywords),
      raceRuleCode: 'alierets',
    };
    const fromVersion = characterBuildService.fromVersion(version, build.spaceId, ruleCatalog);
    expect(fromVersion.abilities.some((ability) => ability.ruleCode === 'magic-resistance')).toBe(false);
  });
});
