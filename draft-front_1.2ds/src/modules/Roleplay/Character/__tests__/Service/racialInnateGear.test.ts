import { describe, it, expect } from 'vitest';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import type { CharacterCreationConfig } from '@/modules/Roleplay/Character/Dto/Editor/CharacterCreationConfig';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import { CharacterEditorService } from '@/modules/Roleplay/Character/Service/CharacterEditorService';
import { CharacterOverviewService } from '@/modules/Roleplay/Character/Service/Overview/CharacterOverviewService';
import { characterBuildService } from '@/modules/Roleplay/Character/Service/Instance/characterBuildService';
import { racialInnateGearService } from '@/modules/Roleplay/Character/Service/Instance/racialInnateGearService';
import { ruleCatalog } from '@/modules/Roleplay/Rule/Mock/mockRules';

const dim = (base: number, size = 0) => ({ base, size });

const base = (id: number | null, code: string, type: Rule['type'], name: string, spec?: Rule['spec']): Rule => ({
  id,
  code,
  type,
  name,
  description: '',
  spaceId: 1,
  keywordIds: [],
  mechanics: [],
  createdAt: 1767225600,
  spec,
});

const innateWeapon = (id: number | null, code: string, name: string, family: string): Rule =>
  base(id, code, 'item', name, {
    category: 'equipment',
    cost_gm: null,
    weight: null,
    innate: true,
    special_rule_codes: [],
    proficiency_family_code: family,
    block_profile: { efficiency: dim(5), defense: dim(1), resistances: [] },
    weapon: {
      min_strength: dim(3),
      durability: dim(5, 2),
      weapon_profiles: [
        {
          type: 'strike',
          distance: {
            min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
            max: { type: 'ipari', value: { type: 'dimensional', base: 0, size: 0 } },
          },
          damage: { formula: { type: 'fixed', value: 1 }, damage_type_code: 'blunt' },
          penetration: { type: 'fixed', value: 0 },
          accuracy: dim(5),
          dodge_benefit: -6,
        },
      ],
    },
  } satisfies ItemSpec);

const fixtureRules: Rule[] = [
  innateWeapon(null, 'ruka', 'Рука', 'fam-hand'),
  innateWeapon(null, 'noga', 'Нога', 'fam-foot'),
  innateWeapon(null, 'claw', 'Коготь', 'fam-claw'),
  base(null, 'fam-hand', 'weapon_family', 'Рука', { costs: [1, 2, 4] }),
  base(null, 'fam-foot', 'weapon_family', 'Нога', { costs: [1, 2, 4] }),
  base(null, 'fam-claw', 'weapon_family', 'Коготь', { costs: [1, 2, 4] }),
  base(null, 'vladenie-oruzhiem', 'ability', 'Владение оружием', {
    type: 'skill',
    zones: { or: { kind: 'array', levels_cost: [1, 1, 1] } },
    requirements: [],
    grants: [],
    parent_ability_code: null,
    multiple: true,
    domain_ref: 'weapon-family',
  }),
  base(null, 'humanoid-body', 'ability', 'Гуманоидное тело', {
    type: 'trait',
    zones: { os: { kind: 'array', levels_cost: [0] } },
    requirements: [],
    grants: [
      {
        level: 1,
        grants: [
          { type: 'item', item_code: 'ruka', quantity: 2 },
          { type: 'item', item_code: 'noga', quantity: 2 },
        ],
      },
    ],
    parent_ability_code: null,
  }),
  base(null, 'four-arms', 'ability', 'Четыре руки', {
    type: 'trait',
    zones: { os: { kind: 'array', levels_cost: [0] } },
    requirements: [],
    grants: [{ level: 1, grants: [{ type: 'item', item_code: 'ruka', quantity: 4 }] }],
    parent_ability_code: null,
  }),
  base(null, 'human', 'species', 'Человек', {
    parent_race_code: null,
    abilities: [{ ability_code: 'humanoid-body', automatic: true }],
  }),
  base(null, 'alierets', 'race', 'Алиерц', {
    parent_race_code: 'human',
    cost_os: 10,
    characteristics: [],
    abilities: [],
  }),
  base(null, 'fourhanded', 'race', 'Четырёхрукий', {
    parent_race_code: 'human',
    cost_os: 0,
    characteristics: [],
    abilities: [{ ability_code: 'four-arms', automatic: true }],
  }),
];

const crystalItem = (): Rule =>
  base(null, 'magic-crystal', 'item', 'Кристалл', {
    category: 'equipment',
    cost_gm: null,
    weight: null,
    innate: true,
    special_rule_codes: [],
    storage: {
      power_parameter: 'max_power',
      volume_parameter: 'volume',
      recorded_parameter: 'recorded_spells',
      volume_base: 20,
      volume_increment: 10,
      min_volume_power_delta: 3,
    },
  } satisfies ItemSpec);

const crystalCapacity = (): Rule =>
  base(null, 'magic-crystal-capacity', 'ability', 'Врождённый кристалл', {
    type: 'trait',
    zones: {
      os: {
        kind: 'parameter_sum_tables',
        max_level: 205,
        tables: {
          x: { '4↓': 2, '5': 8 },
          volume: { '20': 0, '30': 1 },
        },
      },
    },
    requirements: [],
    grants: [
      {
        level: 1,
        grants: [
          {
            type: 'item',
            item_code: 'magic-crystal',
            quantity: 1,
            parameters: { max_power: 'x' },
            payload: { volume: 'volume' },
          },
        ],
      },
    ],
    parameters: [
      { code: 'x', label: 'Мощь', kind: 'dimensional', resolution: 'purchase', default: dim(3) },
      { code: 'volume', label: 'Объём', kind: 'scalar', resolution: 'purchase', default: 20 },
    ],
    parent_ability_code: null,
  });

const yappiRace = (): Rule =>
  base(null, 'yappi', 'race', 'Яппи', {
    parent_race_code: null,
    cost_os: 0,
    characteristics: [],
    abilities: [{ ability_code: 'magic-crystal-capacity', automatic: true, parameters: { x: dim(4, -1) } }],
  });

function sheet(
  overrides: Partial<{
    raceRuleCode: string | null;
    inventory: CharacterBuild['inventory'];
    abilities: CharacterBuild['abilities'];
  }> = {},
) {
  return {
    raceRuleCode: 'alierets' as string | null,
    inventory: [] as CharacterBuild['inventory'],
    abilities: [] as CharacterBuild['abilities'],
    ...overrides,
  };
}

describe('applyRacialInnateGear', () => {
  it('гуманоидная раса: рука×2, нога×2, экип, gifted владение ур.1', () => {
    const next = racialInnateGearService.applyRacialInnateGear(sheet(), fixtureRules);
    const ruka = next.inventory.find((item) => item.ruleCode === 'ruka');
    const noga = next.inventory.find((item) => item.ruleCode === 'noga');

    expect(ruka).toMatchObject({ quantity: 2, equipped: true });
    expect(noga).toMatchObject({ quantity: 2, equipped: true });
    expect(next.abilities.filter((ability) => ability.ruleCode === 'vladenie-oruzhiem')).toEqual([
      expect.objectContaining({
        level: 1,
        domainCode: 'fam-hand',
        gifted: true,
        zone: 'or',
      }),
      expect.objectContaining({
        level: 1,
        domainCode: 'fam-foot',
        gifted: true,
        zone: 'or',
      }),
    ]);
  });

  it('вид без расы тоже даёт тело', () => {
    const next = racialInnateGearService.applyRacialInnateGear(sheet({ raceRuleCode: 'human' }), fixtureRules);

    expect(next.inventory.map((item) => item.ruleCode).sort()).toEqual(['noga', 'ruka']);
  });

  it('без расы — без естественного оружия', () => {
    const next = racialInnateGearService.applyRacialInnateGear(sheet({ raceRuleCode: null }), fixtureRules);

    expect(next.inventory).toEqual([]);
    expect(next.abilities).toEqual([]);
  });

  it('раса перекрывает quantity того же item_code', () => {
    const next = racialInnateGearService.applyRacialInnateGear(sheet({ raceRuleCode: 'fourhanded' }), fixtureRules);
    const ruka = next.inventory.find((item) => item.ruleCode === 'ruka');

    expect(ruka?.quantity).toBe(4);
    expect(next.inventory.find((item) => item.ruleCode === 'noga')?.quantity).toBe(2);
  });

  it('мутационный innate не из расового гранта не снимается', () => {
    const next = racialInnateGearService.applyRacialInnateGear(
      sheet({
        inventory: [{ id: 9, ruleCode: 'claw', quantity: 1, equipped: true, modifierRuleCodes: [] }],
      }),
      fixtureRules,
    );

    expect(next.inventory.find((item) => item.ruleCode === 'claw')).toMatchObject({ id: 9, quantity: 1 });
    expect(next.abilities.some((ability) => ability.domainCode === 'fam-claw')).toBe(false);
  });

  it('уже купленное владение семьи становится gifted (первый уровень бесплатный)', () => {
    const next = racialInnateGearService.applyRacialInnateGear(
      sheet({
        abilities: [{ ruleCode: 'vladenie-oruzhiem', level: 2, domain: 'Рука', domainCode: 'fam-hand', zone: 'or' }],
      }),
      fixtureRules,
    );

    expect(next.abilities.find((ability) => ability.domainCode === 'fam-hand')).toMatchObject({
      level: 2,
      gifted: true,
    });
  });

  it('смена расы снимает gifted ур.1 и оставляет купленное владение без gifted', () => {
    const withRace = racialInnateGearService.applyRacialInnateGear(sheet(), fixtureRules);
    const upgraded = {
      ...withRace,
      abilities: withRace.abilities.map((ability) =>
        ability.domainCode === 'fam-hand' ? { ...ability, level: 2 } : ability,
      ),
    };
    const afterDrop = racialInnateGearService.applyRacialInnateGear({ ...upgraded, raceRuleCode: null }, fixtureRules);

    expect(afterDrop.inventory).toEqual([]);
    expect(afterDrop.abilities).toEqual([expect.objectContaining({ domainCode: 'fam-hand', level: 2, gifted: false })]);
  });

  it('автоматическое ядро аргхата не снимает врождённое ядро у чужой расы', () => {
    const core = { id: 5, ruleCode: 'magic-core', quantity: 1, equipped: true, modifierRuleCodes: [] };
    const human = racialInnateGearService.applyRacialInnateGear(
      sheet({ raceRuleCode: 'alierets', inventory: [core] }),
      ruleCatalog,
    );
    expect(human.inventory.find((item) => item.ruleCode === 'magic-core')).toMatchObject({ id: 5, quantity: 1 });

    const arghat = racialInnateGearService.applyRacialInnateGear(
      sheet({ raceRuleCode: 'groghaar-arghat' }),
      ruleCatalog,
    );
    expect(arghat.inventory.find((item) => item.ruleCode === 'magic-core')?.quantity).toBe(1);
  });
});

describe('дар расы с предметом', () => {
  it('врождённый кристалл 4↓ появляется сразу с мощью и Объёмом', () => {
    const rules = [...fixtureRules, crystalItem(), crystalCapacity(), yappiRace()];
    const build: CharacterBuild = {
      name: 'Тест',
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
    };
    const config: CharacterCreationConfig = { osTotal: 20, orTotal: 20, moneyBudget: 100 };

    const next = characterBuildService.applyRace(build, 'yappi', rules, config, []);

    expect(next.inventory).toEqual([
      expect.objectContaining({
        ruleCode: 'magic-crystal',
        quantity: 1,
        equipped: true,
        parameters: { max_power: dim(4, -1) },
        payload: { volume: 20 },
        grantedBy: { ruleCode: 'magic-crystal-capacity' },
      }),
    ]);
  });
});

describe('естественное оружие в каталоге и обзоре', () => {
  const ahtar = ruleCatalog.find((rule) => rule.code === 'ahtar');
  const ruka = ruleCatalog.find((rule) => rule.code === 'ruka');
  const noga = ruleCatalog.find((rule) => rule.code === 'noga');
  const body = ruleCatalog.find((rule) => rule.code === 'humanoid-body');
  const strength = ruleCatalog.find((rule) => rule.code === 'strength');
  const editor = new CharacterEditorService();
  const overview = new CharacterOverviewService();
  const config: CharacterCreationConfig = { osTotal: 20, orTotal: 12, moneyBudget: 100 };

  function catalogBuild(overrides: Partial<CharacterBuild> = {}): CharacterBuild {
    return {
      name: 'Тест',
      shortDescription: null,
      fullDescription: null,
      spaceId: 1,
      spaceCode: 'razrabotka',
      rulesRevision: 5,
      raceRuleCode: ahtar?.code ?? '',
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

  function versionOf(overrides: Partial<CharacterVersion> = {}): CharacterVersion {
    return {
      name: 'Тест',
      shortDescription: null,
      fullDescription: null,
      spaceCode: 'razrabotka',
      rulesRevision: 5,
      raceRuleCode: ahtar?.code ?? null,
      characteristics: strength ? [{ ruleCode: strength.code, base: dim(5), modifiers: [] }] : [],
      resources: [],
      abilities: [],
      points: { osSpent: 0, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: 12 },
      money: 0,
      ageYears: null,
      inventory: [],
      states: [],
      senses: [],
      ...overrides,
    };
  }

  it('humanoid-body, рука и нога есть в ревизии; innate не в закупке', () => {
    expect(body).toBeDefined();
    expect(ruka?.spec).toMatchObject({ innate: true, cost_gm: null });
    expect(noga?.spec).toMatchObject({ innate: true, cost_gm: null });
    expect(
      characterBuildService.buyItem(catalogBuild({ raceRuleCode: null }), ruka?.code ?? '', 1, ruleCatalog).inventory,
    ).toEqual([]);
  });

  it('fromVersion гуманоида материализует руки/ноги; gifted владение не списывает ОР', () => {
    expect(ahtar).toBeDefined();
    const build = characterBuildService.fromVersion(versionOf(), 1, ruleCatalog);
    expect(build.inventory.find((item) => item.ruleCode === ruka?.code)?.quantity).toBe(2);
    expect(build.inventory.find((item) => item.ruleCode === noga?.code)?.quantity).toBe(2);

    const model = editor.build(build, ruleCatalog, config);
    expect(model.budgets.or.spent).toBe(0);

    const hand = build.abilities.find((ability) => ability.domainCode === 'fam-kogti-ruki');
    expect(hand).toMatchObject({ level: 1, gifted: true });
    const upgraded = characterBuildService.setWeaponMastery(
      build,
      hand!.ruleCode,
      hand!.domain ?? 'Когти, Руки',
      'fam-kogti-ruki',
      2,
      ruleCatalog,
    );
    expect(editor.build(upgraded, ruleCatalog, config).budgets.or.spent).toBe(2);
    const cannotDrop = characterBuildService.setWeaponMastery(
      upgraded,
      hand!.ruleCode,
      hand!.domain ?? 'Когти, Руки',
      'fam-kogti-ruki',
      0,
      ruleCatalog,
    );
    expect(cannotDrop.abilities.find((ability) => ability.domainCode === 'fam-kogti-ruki')).toMatchObject({
      level: 1,
      gifted: true,
    });
  });

  it('обзор без купленного оружия даёт атаки экземпляров Рука и Нога', () => {
    const card = overview.build(versionOf(), ruleCatalog);
    const names = card.attacks.map((attack) => attack.itemName);

    expect(names).toEqual(expect.arrayContaining(['Рука 1', 'Рука 2', 'Нога 1', 'Нога 2']));
    expect(names.filter((name) => name.startsWith('Рука '))).toHaveLength(2);
    expect(names.filter((name) => name.startsWith('Нога '))).toHaveLength(2);
  });
});
