import { describe, it, expect } from 'vitest';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import type { CharacterCreationConfig } from '@/modules/Roleplay/Character/Dto/Editor/CharacterCreationConfig';
import { CharacterEditorService } from '@/modules/Roleplay/Character/Service/CharacterEditorService';
import { EditorMagicPathViewsService } from '@/modules/Roleplay/Character/Service/EditorMagicPathViewsService';
import { characterBuildService } from '@/modules/Roleplay/Character/Service/Instance/characterBuildService';
import { ruleCatalog } from '@/modules/Roleplay/Rule/Mock/mockRules';
import { keywords as fullKeywords } from '@/modules/Roleplay/Keyword/Mock/mockKeywords';
import { weaponProficiencyService } from '@/modules/Roleplay/Character/Service/Instance/weaponProficiencyService';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';

const service = new CharacterEditorService();
const config: CharacterCreationConfig = { osTotal: 20, orTotal: 12, moneyBudget: 100 };

const keywords: Keyword[] = [
  { id: 20, code: 'common', name: 'Общая', description: '', active: true },
  { id: 31, code: 'racial', name: 'Расовая', description: '', active: true },
  { id: 21, code: 'human', name: 'Человек', description: '', active: true },
  { id: 44, code: 'innate', name: 'Врождённая', description: '', active: true },
  { id: 45, code: 'characteristic', name: 'Характеристика', description: '', active: true },
  { id: 46, code: 'modifier', name: 'Модификатор', description: '', active: true },
  { id: 47, code: 'gift', name: 'Дар', description: '', active: true },
  { id: 50, code: 'wealth', name: 'Богатство', description: '', active: true },
  { id: 48, code: 'sociability', name: 'Общительность', description: '', active: true },
  { id: 49, code: 'attentiveness', name: 'Внимательность', description: '', active: true },
  { id: 51, code: 'memory', name: 'Память', description: '', active: true },
  { id: 52, code: 'insight', name: 'Проницательность', description: '', active: true },
  { id: 53, code: 'reaction', name: 'Реакция', description: '', active: true },
  { id: 54, code: 'maneuver', name: 'Манёвр', description: '', active: true },
  { id: 56, code: 'method-perception', name: 'Метод развития восприятия', description: '', active: true },
  { id: 57, code: 'method-intellect', name: 'Метод развития интеллекта', description: '', active: true },
  { id: 58, code: 'method-communication', name: 'Метод развития общения', description: '', active: true },
  { id: 59, code: 'section-medicine', name: 'Медицина', description: '', active: true },
  { id: 64, code: 'section-melee', name: 'Ближний бой', description: '', active: true },
  { id: 68, code: 'throwing', name: 'Метание', description: '', active: true },
];

function makeBuild(overrides: Partial<CharacterBuild> = {}): CharacterBuild {
  return {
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
    ...overrides,
  };
}

describe('CharacterEditorService с каталогом правил (интеграция)', () => {
  it('112: покупные черты драконидов видны по уровню расы', () => {
    const visible = (raceRuleCode: string): Set<string> => {
      const model = service.build(makeBuild({ raceRuleCode }), ruleCatalog, config, keywords);

      return new Set(model.abilities.filter((ability) => ability.visible).map((ability) => ability.code));
    };

    const arghat = visible('groghaar-arghat');
    expect(arghat.has('natural-wings')).toBe(true);
    expect(arghat.has('dragon-armor')).toBe(true);
    expect(arghat.has('dragon-horns')).toBe(true);
    expect(arghat.has('full-blood')).toBe(true);
    expect(arghat.has('strong-blood')).toBe(true);
    expect(arghat.has('blood-recovery')).toBe(true);
    expect(arghat.has('blood-energy')).toBe(true);

    const shvach = visible('groghaar-shvach');
    expect(shvach.has('natural-maw')).toBe(true);
    expect(shvach.has('hidden-claws')).toBe(true);
    expect(shvach.has('dragon-armor')).toBe(true);
    expect(shvach.has('natural-wings')).toBe(false);

    const darhat = visible('groghaar-darhat');
    expect(darhat.has('natural-claws')).toBe(true);
    expect(darhat.has('natural-wings')).toBe(true);
  });

  it('113: бесплатные расовые trait-черты закрывают требования улучшений', () => {
    const model = service.build(makeBuild({ raceRuleCode: 'groghaar-arghat' }), ruleCatalog, config, keywords);
    const byCode = new Map(model.abilities.map((ability) => [ability.code, ability]));

    for (const code of ['dragon-maw', 'sharp-claws', 'hidden-claws', 'piercing-horns']) {
      expect(byCode.get(code)?.levels[0].met, code).toBe(true);
    }
  });

  it('113: огненное дыхание покупается за 1 ОС у всех трёх рас', () => {
    for (const raceRuleCode of ['groghaar-shvach', 'groghaar-darhat', 'groghaar-arghat']) {
      const model = service.build(makeBuild({ raceRuleCode }), ruleCatalog, config, keywords);
      const fireBreath = model.abilities.find((ability) => ability.code === 'fire-breath');

      expect(fireBreath?.visible, raceRuleCode).toBe(true);
      expect(fireBreath?.automatic, raceRuleCode).toBe(false);
      expect(fireBreath?.multiple, raceRuleCode).toBe(false);
      expect(fireBreath?.domainRef, raceRuleCode).toBeNull();
      expect(fireBreath?.zones.find((zone) => zone.zoneCode === 'os')?.levelCosts, raceRuleCode).toEqual([1]);
    }
  });

  it('125: огненное дыхание — черта, записывающая «Пламенный выдох» в Пасть', () => {
    const trait = ruleCatalog.find((entry) => entry.code === 'fire-breath');
    const traitSpec = trait?.spec as AbilitySpec | undefined;

    expect(traitSpec?.type).toBe('trait');
    if (traitSpec?.type === 'trait') {
      expect(traitSpec.requirements).toEqual([
        { level: 1, requirements: [{ type: 'has_ability', ability_code: 'natural-maw', min_level: 1 }] },
      ]);
      const grants = traitSpec.grants.flatMap((row) => row.grants);
      expect(grants).toContainEqual({ type: 'magic_path', path_code: 'simple-magic', permanent: true });
      expect(grants).toContainEqual({
        type: 'item_recorded_spell',
        item_code: 'maw',
        spell_code: 'flame-exhalation',
        permanent: true,
      });
    }

    const spell = ruleCatalog.find((entry) => entry.code === 'flame-exhalation');
    const spellSpec = spell?.spec as AbilitySpec | undefined;
    expect(spellSpec?.type).toBe('spell');
    if (spellSpec?.type !== 'spell') return;

    expect(spellSpec.spell.control).toEqual({ base: 3, size: -1 });
    expect(spellSpec.spell.damage?.power_modify_steps).toEqual([]);
    expect(spellSpec.grants).toEqual([]);
  });

  it('каталог содержит углублённое образование Арканиста', () => {
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);
    const codes = new Set(model.abilities.map((ability) => ability.code));

    expect(codes.has('composite-magic-structures')).toBe(true);
    expect(codes.has('magic-structure-overview')).toBe(true);
    expect(codes.has('dynamic-energy-saturation')).toBe(true);
    expect(codes.has('basic-element-properties')).toBe(true);
  });

  it('цепочка Арканиста: 10 опыта и «Составные структуры» достижимы', () => {
    let build = makeBuild({ rulesRevision: 47, olTotal: 0 });
    for (const code of ['estestvoznanie', 'becoming-arcanist', 'structure-substitution']) {
      build = characterBuildService.setAbilityLevel(build, code, 1, ruleCatalog, { zone: 'or' });
    }
    for (const code of ['discharge', 'careful-magic', 'interstructure-energy-transfer', 'piercing-magic']) {
      build = characterBuildService.addAbilityInstance(build, code, 'Арканист', ruleCatalog, {
        zone: 'or',
        domainCode: 'arcanist',
      });
    }

    const paths = new EditorMagicPathViewsService().build(build, ruleCatalog, fullKeywords);
    const arcanist = paths.find((entry) => entry.pathCode === 'arcanist');
    expect(arcanist?.experience).toBeGreaterThanOrEqual(10);
    const model = service.build(build, ruleCatalog, { ...config, orTotal: 40 }, fullKeywords);
    const composite = model.abilities.find((ability) => ability.code === 'composite-magic-structures');
    expect(composite?.levels[0]?.met).toBe(true);
    expect(composite?.levels[0]?.unmetReasons ?? []).toEqual([]);
    expect(composite?.domainOptions.some((option) => option.code === 'arcanist')).toBe(true);
  });

  it('после «Составных структур» 15 опыта и «Динамическое энергонасыщение» достижимы', () => {
    let build = makeBuild({ rulesRevision: 47, olTotal: 0 });
    for (const code of ['estestvoznanie', 'becoming-arcanist', 'structure-substitution']) {
      build = characterBuildService.setAbilityLevel(build, code, 1, ruleCatalog, { zone: 'or' });
    }
    for (const code of ['discharge', 'careful-magic', 'interstructure-energy-transfer', 'piercing-magic']) {
      build = characterBuildService.addAbilityInstance(build, code, 'Арканист', ruleCatalog, {
        zone: 'or',
        domainCode: 'arcanist',
      });
    }
    build = characterBuildService.addAbilityInstance(build, 'composite-magic-structures', 'Арканист', ruleCatalog, {
      zone: 'or',
      domainCode: 'arcanist',
    });
    for (const code of ['lightning-strike', 'magic-perception']) {
      build = characterBuildService.addAbilityInstance(build, code, 'Арканист', ruleCatalog, {
        zone: 'or',
        domainCode: 'arcanist',
      });
    }

    const paths = new EditorMagicPathViewsService().build(build, ruleCatalog, fullKeywords);
    const arcanist = paths.find((entry) => entry.pathCode === 'arcanist');
    expect(arcanist?.experience).toBeGreaterThanOrEqual(15);
    const model = service.build(build, ruleCatalog, { ...config, orTotal: 40 }, fullKeywords);
    const composite = model.abilities.find((ability) => ability.code === 'composite-magic-structures');
    expect(composite?.level).toBe(1);
    expect(composite?.domainRef).toBe('magic-path');
    expect(composite?.domainCode).toBe('arcanist');
    const saturation = model.abilities.find((ability) => ability.code === 'dynamic-energy-saturation');
    expect(saturation?.levels[0]?.met).toBe(true);
  });

  it('вид human: расы-дети несут cost_os и характеристики', () => {
    const human = ruleCatalog.find((r) => r.code === 'human');
    expect(human?.type).toBe('species');

    const alierets = ruleCatalog.find((r) => r.code === 'alierets');
    expect(alierets?.type).toBe('race');
    expect((alierets?.spec as { parent_race_code?: string | null } | undefined)?.parent_race_code).toBe('human');
  });

  it('раса human (acelatl): purchased/фикс характеристики, стоимость 0', () => {
    const rule = ruleCatalog.find((r) => r.code === 'acelatl');
    const model = service.build(makeBuild({ raceRuleCode: rule?.code ?? '' }), ruleCatalog, config);

    expect(model.race).toMatchObject({ name: 'Ацелатль', costOs: 0 });
    expect(model.characteristics.map((c) => c.code).sort()).toEqual([
      'attention',
      'communication',
      'dexterity',
      'endurance',
      'intellect',
      'melee-combat',
      'memory',
      'perception',
      'ranged-combat',
      'reaction',
      'reasoning',
      'strength',
      'weight',
      'willpower',
    ]);
    expect(model.characteristics.find((c) => c.code === 'endurance')?.base).toEqual({ base: 5, size: 0 });
    expect(model.characteristics.find((c) => c.code === 'strength')?.base).toEqual({ base: 3, size: 0 });
    expect(model.budgets.os.spent).toBe(0);
    const fast = model.abilities.find((a) => a.code === 'fast-footed');
    expect(fast?.racial).toBe(true);
  });

  it('раса aeron: cost_os 12, характеристики с размерностью', () => {
    const rule = ruleCatalog.find((r) => r.code === 'aeron');
    const model = service.build(makeBuild({ raceRuleCode: rule?.code ?? '' }), ruleCatalog, config);

    expect(model.race).toMatchObject({ costOs: 12 });
    expect(model.budgets.os.spent).toBe(12);
    expect(model.characteristics.find((c) => c.code === 'memory')?.base).toEqual({ base: 3, size: 1 });
    expect(model.characteristics.find((c) => c.code === 'reaction')?.base).toEqual({ base: 3, size: -1 });
  });

  it('производные характеристики вычисляются из баз (Восприятие = min(Внимательность, Реакция))', () => {
    const aeron = service.build(
      makeBuild({ raceRuleCode: ruleCatalog.find((r) => r.code === 'aeron')?.code ?? '' }),
      ruleCatalog,
      config,
    );

    expect(aeron.characteristics.find((c) => c.code === 'perception')?.value).toEqual({ base: 3, size: -1 });
    expect(aeron.characteristics.find((c) => c.code === 'perception')?.modifiers).toEqual([]);
    expect(aeron.characteristics.find((c) => c.code === 'intellect')?.value).toEqual({ base: 3, size: 0 });
  });

  it('орки: «Интеллект 5↓» из баз Память/Мышление 5↓, модификатор к производной идёт на базы', () => {
    const orgul = service.build(
      makeBuild({ raceRuleCode: ruleCatalog.find((r) => r.code === 'orgul')?.code ?? '' }),
      ruleCatalog,
      config,
    );

    expect(orgul.characteristics.find((c) => c.code === 'memory')?.base).toEqual({ base: 5, size: -1 });
    expect(orgul.characteristics.find((c) => c.code === 'reasoning')?.base).toEqual({ base: 5, size: -1 });
    expect(orgul.characteristics.find((c) => c.code === 'intellect')?.value).toEqual({ base: 5, size: -1 });

    // «Врождённый Интеллект X» — модификатор к Памяти и Мышлению (а не напрямую к производной).
    const rule = ruleCatalog.find((r) => r.code === 'innate-intellect')!;
    const boosted = service.build(
      makeBuild({
        raceRuleCode: ruleCatalog.find((r) => r.code === 'orgul')?.code ?? '',
        abilities: [{ ruleCode: rule.code, level: 1, parameters: { x: { base: 1, size: 0 } } }],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    const memory = boosted.characteristics.find((c) => c.code === 'memory');
    const reasoning = boosted.characteristics.find((c) => c.code === 'reasoning');
    const intellect = boosted.characteristics.find((c) => c.code === 'intellect');
    expect(memory?.modifiers.length).toBe(1);
    expect(reasoning?.modifiers.length).toBe(1);
    expect(intellect?.modifiers.length).toBe(0);
  });

  it('раса teron: Фэа наследуется от elves, keen-hearing больше не расовая', () => {
    const model = service.build(makeBuild({ raceRuleCode: 'teron' }), ruleCatalog, config);

    expect(model.race.costOs).toBe(2);
    expect(model.budgets.os.spent).toBe(2);
    expect(model.budgets.extra?.spirit).toMatchObject({ total: 2, sources: ['fea'] });
    // keen-hearing осталась автоматической способностью (глобальная инъекция в версию),
    // но ссылка elves на неё снята — расовой чертой она больше не считается.
    const keen = model.abilities.find((a) => a.code === 'keen-hearing');
    expect(keen?.racial).toBe(false);
    expect(keen?.automatic).toBe(true);
  });

  it('сдвоенный удар требует способность «Обоерукая атака»: недоступен без неё, доступен с ней', () => {
    const without = service.build(makeBuild(), ruleCatalog, config, keywords);
    const strike = without.abilities.find((a) => a.code === 'sdvoennyy-udar');
    expect(strike?.levels[0].met).toBe(false);

    const withSkill = service.build(
      makeBuild({ abilities: [{ ruleCode: 'oboerukaya-ataka', level: 1 }] }),
      ruleCatalog,
      config,
      keywords,
    );
    const strikeReady = withSkill.abilities.find((a) => a.code === 'sdvoennyy-udar');
    expect(strikeReady?.levels[0].met).toBe(true);
  });

  it('Устрашающий вид: причина требования перечисляет альтернативы человекочитаемо', () => {
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);
    const intimidating = model.abilities.find((a) => a.code === 'intimidating');

    expect(intimidating?.levels[0].met).toBe(false);
    expect(intimidating?.levels[0].reason).toBe('нужна одна из способностей: «Омерзительная», «Уродливая»');
  });

  it('toVersion: teron + покупка способности даёт корректные очки', () => {
    const build = makeBuild({ raceRuleCode: 'teron', abilities: [{ ruleCode: 'keen-hearing', level: 1 }] });
    const version = service.toVersion(build, ruleCatalog, config);

    expect(version.points.osSpent).toBe(2);
    expect(version.raceRuleCode).toBe('teron');
    expect(version.abilities.some((ability) => ability.ruleCode === 'fea')).toBe(false);
  });

  it('видимость черт: общие видны всем, уникальные только от расы, старые скрыты', () => {
    // Без расы: общие черты (beautiful — common) видны; уникальные (fast-footed — racial) скрыты.
    const noRace = service.build(makeBuild(), ruleCatalog, config, keywords);
    expect(noRace.abilities.find((a) => a.code === 'beautiful')?.visible).toBe(true);
    expect(noRace.abilities.find((a) => a.code === 'fast-footed')?.visible).toBe(false);

    // Ацелатль даёт Быстроногий расой — виден.
    const acelatlRule = ruleCatalog.find((r) => r.code === 'acelatl');
    const withRace = service.build(makeBuild({ raceRuleCode: acelatlRule?.code ?? '' }), ruleCatalog, config, keywords);
    expect(withRace.abilities.find((a) => a.code === 'fast-footed')?.visible).toBe(true);

    // Выбранная способность всегда видна (даже если скрыта в каталоге).
    const chosen = service.build(
      makeBuild({ abilities: [{ ruleCode: 'borba', level: 1 }] }),
      ruleCatalog,
      config,
      keywords,
    );
    expect(chosen.abilities.find((a) => a.code === 'borba')?.visible).toBe(true);
  });

  it('наследование способностей по дереву вид→подвид→подвид→раса (Терон)', () => {
    const teron = ruleCatalog.find((r) => r.code === 'teron');
    const model = service.build(makeBuild({ raceRuleCode: teron?.code ?? '' }), ruleCatalog, config, keywords);

    expect(model.race).toMatchObject({ costOs: 2 });
    expect(model.budgets.os.spent).toBe(2);
    // Фэа доступна расе через elves → aedo → feador; keen-hearing снята с elves.
    expect(model.budgets.extra?.spirit.sources).toEqual(['fea']);
    const keen = model.abilities.find((a) => a.code === 'keen-hearing');
    expect(keen?.racial).toBe(false);
    expect(keen?.visible).toBe(false);
    // Характеристики: Стойкость 4 из профиля teron, остальные — база человека 3.
    expect(model.characteristics.find((c) => c.code === 'endurance')?.base).toEqual({ base: 4, size: 0 });
    expect(model.characteristics.find((c) => c.code === 'strength')?.base).toEqual({ base: 3, size: 0 });
  });

  it('дерево рас: вид→подвид→подвид→раса (Эльфы→Аэдо→Фэадор→Терон)', () => {
    const tree = ruleCatalog.filter((r) =>
      ['elves', 'aedo', 'feador', 'teron', 'dwarves', 'turim', 'orcs'].includes(r.code),
    );
    const ruleOf = (code: string) => tree.find((r) => r.code === code);
    const specOf = (code: string) => ruleOf(code)?.spec as { parent_race_code?: string | null } | undefined;

    expect(ruleOf('elves')?.type).toBe('species');
    expect(ruleOf('aedo')?.type).toBe('species');
    expect(ruleOf('feador')?.type).toBe('species');
    expect(ruleOf('teron')?.type).toBe('race');
    expect(specOf('aedo')?.parent_race_code).toBe('elves');
    expect(specOf('feador')?.parent_race_code).toBe('aedo');
    expect(specOf('teron')?.parent_race_code).toBe('feador');
    expect(ruleOf('teron')?.catalogSection).toBe('species-teron');
    expect(specOf('dwarves')?.parent_race_code).toBeNull();
    expect(specOf('turim')?.parent_race_code).toBe('dwarves');
    expect(specOf('orcs')?.parent_race_code).toBeNull();
  });

  it('расовые automatic-способности даются бесплатно (Дюариец: Сопротивление холоду)', () => {
    const duariets = ruleCatalog.find((r) => r.code === 'duariets');
    const model = service.build(makeBuild({ raceRuleCode: duariets?.code ?? '' }), ruleCatalog, config, keywords);

    const cold = model.abilities.find((a) => a.code === 'cold-resistance');
    expect(cold?.racial).toBe(true);
    expect(cold?.automatic).toBe(true);
    // Приобретаемые расовые черты — расовые, но не автоматические.
    const magicPotential = model.abilities.find((a) => a.code === 'magic-core-capacity');
    expect(magicPotential?.racial).toBe(true);
    expect(magicPotential?.automatic).toBe(false);
  });

  it('группы: group-правила вне списка способностей, участники внутри своих групп', () => {
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);

    const groups = new Map(model.groups.map((group) => [group.code, group]));
    const appearance = groups.get('appearance');
    expect(appearance?.name).toBe('Внешность');
    expect(appearance?.selectLimit).toBe(1);
    expect(appearance?.members.map((m) => m.code).sort()).toEqual(['beautiful', 'gorgeous', 'repulsive', 'ugly']);

    // Участники несут groupCode, group-правило не попало в способности.
    expect(model.abilities.find((a) => a.code === 'beautiful')?.groupCode).toBe('appearance');
    expect(model.abilities.find((a) => a.code === 'appearance')).toBeUndefined();
    expect(model.abilities.find((a) => a.code === 'gifted')).toBeUndefined();
    expect(model.abilities.some((a) => a.groupCode === null || a.groupCode === undefined)).toBe(true);
  });

  it('Дюариец: Сопротивление магии ограничено потолком X=2 (покупаемая)', () => {
    const duariets = ruleCatalog.find((r) => r.code === 'duariets');
    const model = service.build(makeBuild({ raceRuleCode: duariets?.code ?? '' }), ruleCatalog, config, keywords);

    const res = model.abilities.find((a) => a.code === 'magic-resistance');
    expect(res?.racial).toBe(true);
    expect(res?.automatic).toBe(false);
    expect(res?.parameters).toEqual([
      {
        code: 'x',
        label: 'X',
        value: { base: 0, size: 0 },
        min: { base: 0, size: 0 },
        max: { base: 2, size: 0 },
        unrestrictedMax: { base: 2, size: 0 },
        perUnit: 2,
        steps: [],
        cappedByRace: true,
        freeValue: 0,
        freeStepCost: 0,
        raceCap: { base: 2, size: 0 },
        extensionUnitCost: undefined,
        costs: undefined,
        description: undefined,
      },
    ]);

    // Взятие с X=2: стоимость = 2 × 2 = 4 ОС.
    const taken = service.build(
      makeBuild({
        raceRuleCode: duariets?.code ?? '',
        abilities: [{ ruleCode: res?.ruleCode ?? '', level: 1, parameters: { x: { base: 2, size: 0 } } }],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    expect(taken.budgets.os.spent).toBe(4);
  });

  it('Ахтар: автоматическое Сопротивление магии несёт значение X=2 из расы', () => {
    const ahtar = ruleCatalog.find((r) => r.code === 'ahtar');
    const model = service.build(makeBuild({ raceRuleCode: ahtar?.code ?? '' }), ruleCatalog, config, keywords);

    const res = model.abilities.find((a) => a.code === 'magic-resistance');
    expect(res?.automatic).toBe(true);
    const param = res?.parameters.find((p) => p.code === 'x');
    expect(param?.value).toEqual({ base: 2, size: 0 });
    expect(param?.cappedByRace).toBe(true);
  });

  it('Невероятное зрение: чувство Зрение +3 → Внимательность {3|1}', () => {
    const vision = ruleCatalog.find((r) => r.code === 'incredible-vision');
    const model = service.build(
      makeBuild({ raceRuleCode: 'teron', abilities: [{ ruleCode: vision?.code ?? '', level: 1 }] }),
      ruleCatalog,
      config,
      keywords,
    );

    const attention = model.characteristics.find((c) => c.code === 'attention');
    expect(attention?.base).toEqual({ base: 3, size: 0 });
    expect(attention?.delta).toBe(3);
    expect(attention?.value).toEqual({ base: 3, size: 1 });
    expect(attention?.modifiers).toEqual([expect.objectContaining({ delta: 3, target: 'attention' })]);

    const visionSense = ruleCatalog.find((r) => r.code === 'sense-vision');
    const sense = model.senses.find((s) => s.ruleCode === visionSense?.code);
    expect(sense?.value).toBe(3);
    expect(sense?.status).toBe('precise');
    expect(sense?.radius).toEqual({ base: 30, size: 0 });
    expect(model.senses.find((s) => s.ruleCode === sense?.ruleCode)?.modifiers[0]).toMatchObject({ delta: 3 });
  });

  it('чувства: -6 слух + +3 зрение → Внимательность берёт максимум (+3)', () => {
    const hearing = ruleCatalog.find((r) => r.code === 'terrible-hearing');
    const vision = ruleCatalog.find((r) => r.code === 'incredible-vision');
    const model = service.build(
      makeBuild({
        raceRuleCode: 'teron',
        abilities: [
          { ruleCode: hearing?.code ?? '', level: 1 },
          { ruleCode: vision?.code ?? '', level: 1 },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );

    const attention = model.characteristics.find((c) => c.code === 'attention');
    expect(attention?.delta).toBe(3);
    expect(attention?.value).toEqual({ base: 3, size: 1 });
  });

  it('чувства: -6 слух + нормальное зрение (не взято) → 0 к Внимательности', () => {
    const hearing = ruleCatalog.find((r) => r.code === 'terrible-hearing');
    const model = service.build(
      makeBuild({ raceRuleCode: 'teron', abilities: [{ ruleCode: hearing?.code ?? '', level: 1 }] }),
      ruleCatalog,
      config,
      keywords,
    );

    const attention = model.characteristics.find((c) => c.code === 'attention');
    expect(attention?.delta).toBe(0);
    expect(attention?.value).toEqual({ base: 3, size: 0 });
    expect(attention?.modifiers.length).toBe(0);
  });

  it('чувства: максимум среди чувств, чувство без грантов = 0 (нормальное)', () => {
    const terribleHearing = ruleCatalog.find((r) => r.code === 'terrible-hearing');
    const weakHearing = ruleCatalog.find((r) => r.code === 'weak-hearing');
    const model = service.build(
      makeBuild({
        raceRuleCode: 'teron',
        abilities: [
          { ruleCode: terribleHearing?.code ?? '', level: 1 },
          { ruleCode: weakHearing?.code ?? '', level: 1 },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );

    // Оба модификатора слуха от источника «Совершенство» → действует только наибольший штраф (−6);
    // зрение нормальное (0) → максимум среди чувств = 0, Внимательность не меняется.
    const hearingSense = ruleCatalog.find((r) => r.code === 'sense-hearing');
    const sense = model.senses.find((s) => s.ruleCode === hearingSense?.code);
    expect(sense?.value).toBe(-6);
    const attention = model.characteristics.find((c) => c.code === 'attention');
    expect(attention?.delta).toBe(0);
  });

  it('глухота: статус Слуха absent, чувство не даёт вклад во Внимательность', () => {
    const deaf = ruleCatalog.find((r) => r.code === 'deaf');
    const model = service.build(
      makeBuild({
        raceRuleCode: 'teron',
        abilities: [{ ruleCode: deaf?.code ?? '', level: 1 }],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    const hearingSense = ruleCatalog.find((r) => r.code === 'sense-hearing');
    const sense = model.senses.find((s) => s.ruleCode === hearingSense?.code);
    expect(sense?.status).toBe('absent');
  });

  it('слепота: статус Зрения absent', () => {
    const blind = ruleCatalog.find((r) => r.code === 'blind');
    const model = service.build(
      makeBuild({
        raceRuleCode: 'teron',
        abilities: [{ ruleCode: blind?.code ?? '', level: 1 }],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    const visionSense = ruleCatalog.find((r) => r.code === 'sense-vision');
    const sense = model.senses.find((s) => s.ruleCode === visionSense?.code);
    expect(sense?.status).toBe('absent');
  });

  it('ночное зрение: Зрение видит минимальное освещение как хорошее', () => {
    const model = service.build(makeBuild({ raceRuleCode: 'turim' }), ruleCatalog, config, keywords);
    const visionSense = ruleCatalog.find((r) => r.code === 'sense-vision');
    const sense = model.senses.find((s) => s.ruleCode === visionSense?.code);
    expect(sense?.treatAsGoodDownTo).toBe('minimal');
  });

  it('орки: автоматическое Сопротивление магии несёт значение расы (Орхан X=2, Орзак X=3)', () => {
    for (const [code, x] of [
      ['orgul', 1],
      ['orhan', 2],
      ['orzack', 3],
    ] as const) {
      const race = ruleCatalog.find((r) => r.code === code);
      const model = service.build(makeBuild({ raceRuleCode: race?.code ?? '' }), ruleCatalog, config, keywords);

      const res = model.abilities.find((a) => a.code === 'magic-resistance');
      expect(res?.automatic).toBe(true);
      expect(res?.parameters[0]).toMatchObject({
        value: { base: x, size: 0 },
        max: { base: x, size: 0 },
        freeValue: x,
      });
    }
  });

  it('орки: Магия доступна с потолком X=3', () => {
    const race = ruleCatalog.find((r) => r.code === 'orgul');
    const model = service.build(makeBuild({ raceRuleCode: race?.code ?? '' }), ruleCatalog, config, keywords);

    const potential = model.abilities.find((a) => a.code === 'magic-core-capacity');
    expect(potential?.racial).toBe(true);
    expect(potential?.automatic).toBe(false);
    expect(potential?.parameters[0]).toMatchObject({ max: { base: 3, size: 0 }, cappedByRace: true, freeValue: 0 });
  });

  it('эльфы (Терон): бесплатно Сопротивление магии 1, в Основе до 3, в Фэа до 10 из карточки', () => {
    const race = ruleCatalog.find((r) => r.code === 'teron');
    const model = service.build(makeBuild({ raceRuleCode: race?.code ?? '' }), ruleCatalog, config, keywords);

    const res = model.abilities.find((a) => a.code === 'magic-resistance');
    expect(res?.automatic).toBe(true);
    expect(res?.parameters[0]).toMatchObject({
      value: { base: 1, size: 0 },
      max: { base: 3, size: 0 }, // расовый потолок действует только в Основе
      unrestrictedMax: { base: 10, size: 0 }, // в Фэа — предел из карточки правила
      raceCap: { base: 3, size: 0 },
      extensionUnitCost: 2,
      freeValue: 1,
    });

    const potential = model.abilities.find((a) => a.code === 'magic-core-capacity');
    expect(potential?.parameters[0]).toMatchObject({ max: { base: 4, size: 0 }, cappedByRace: true });
  });

  it('Турим: Магия доступна с потолком X=5', () => {
    const race = ruleCatalog.find((r) => r.code === 'turim');
    const model = service.build(makeBuild({ raceRuleCode: race?.code ?? '' }), ruleCatalog, config, keywords);

    const potential = model.abilities.find((a) => a.code === 'magic-core-capacity');
    expect(potential?.parameters[0]).toMatchObject({ max: { base: 5, size: 0 }, cappedByRace: true });
  });

  it('Аэрон: авто Сопротивление магии X=2, докупка до 5 сверх авто, без задвоения гранта', () => {
    const race = ruleCatalog.find((r) => r.code === 'aeron');
    const mr = ruleCatalog.find((r) => r.code === 'magic-resistance');
    const plain = service.build(makeBuild({ raceRuleCode: race?.code ?? '' }), ruleCatalog, config, keywords);

    const res = plain.abilities.find((a) => a.code === 'magic-resistance');
    expect(res?.automatic).toBe(true);
    expect(res?.parameters[0]).toMatchObject({
      value: { base: 2, size: 0 },
      max: { base: 5, size: 0 },
      freeValue: 2,
      cappedByRace: true,
    });

    // Докупка до 5: оплачивается только 5−2 = 3 единицы × per_unit 2 = 6 ОС (поверх cost_os 12).
    const taken = service.build(
      makeBuild({
        raceRuleCode: race?.code ?? '',
        abilities: [{ ruleCode: mr?.code ?? '', level: 1, parameters: { x: { base: 5, size: 0 } } }],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    expect(taken.budgets.os.spent).toBe(12 + 6);
    const takenRes = taken.abilities.find((a) => a.code === 'magic-resistance');
    expect(takenRes?.parameters[0]).toMatchObject({ value: { base: 5, size: 0 } });
  });

  it('Му’укай: нет доступной Магии (убрана по доке), авто Сопротивление магии 1', () => {
    const race = ruleCatalog.find((r) => r.code === 'muukai');
    const model = service.build(makeBuild({ raceRuleCode: race?.code ?? '' }), ruleCatalog, config, keywords);

    const potential = model.abilities.find((a) => a.code === 'magic-core-capacity');
    expect(potential?.racial ?? false).toBe(false);
    const res = model.abilities.find((a) => a.code === 'magic-resistance');
    expect(res?.parameters[0]).toMatchObject({ value: { base: 1, size: 0 }, freeValue: 1 });
  });

  it('Дюариец: автоматическое Сопротивление холоду несёт значение X=1', () => {
    const race = ruleCatalog.find((r) => r.code === 'duariets');
    const model = service.build(makeBuild({ raceRuleCode: race?.code ?? '' }), ruleCatalog, config, keywords);

    const cold = model.abilities.find((a) => a.code === 'cold-resistance');
    expect(cold?.automatic).toBe(true);
    expect(cold?.parameters[0]).toMatchObject({ value: { base: 1, size: 0 }, max: { base: 1, size: 0 }, freeValue: 1 });
  });

  // --- S8 «Врождённые характеристики» (Телосложение) ---

  it('Врождённая Сила X: табличная цена по значению параметра (X=2 → 4 ОС)', () => {
    const rule = ruleCatalog.find((r) => r.code === 'innate-strength');
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);

    const innate = model.abilities.find((a) => a.code === 'innate-strength');
    expect(innate?.visible).toBe(true);
    expect(innate?.parameters[0]).toMatchObject({
      value: { base: 0, size: 0 },
      min: { base: -3, size: 0 },
      max: { base: 3, size: 0 },
      perUnit: 0,
      costs: { '-3': -3, '-2': -2, '-1': -1, '1': 2, '2': 4, '3': 8 },
      cappedByRace: false,
      freeValue: 0,
    });

    const withX = service.build(
      makeBuild({ abilities: [{ ruleCode: rule?.code ?? '', level: 1, parameters: { x: { base: 2, size: 0 } } }] }),
      ruleCatalog,
      config,
      keywords,
    );
    expect(withX.budgets.os.spent).toBe(4);
  });

  it('Врождённая Сила X: отрицательный модификатор возвращает ОС (X=−1 → −1) и применяет −1 к Силе', () => {
    const race = ruleCatalog.find((r) => r.code === 'acelatl');
    const rule = ruleCatalog.find((r) => r.code === 'innate-strength');
    const model = service.build(
      makeBuild({
        raceRuleCode: race?.code ?? '',
        abilities: [{ ruleCode: rule?.code ?? '', level: 1, parameters: { x: { base: -1, size: 0 } } }],
      }),
      ruleCatalog,
      config,
      keywords,
    );

    expect(model.budgets.os.spent).toBe(-1);
    expect(model.characteristics.find((c) => c.code === 'strength')?.delta).toBe(-1);
  });

  it('Врождённая Сила/Стойкость связаны: |X_силы − X_стойкости| ≤ 3', () => {
    const strength = ruleCatalog.find((r) => r.code === 'innate-strength');
    const endurance = ruleCatalog.find((r) => r.code === 'innate-endurance');

    // Стойкость не выбрана (0): Сила может быть до +3.
    const onlyStrength = service.build(
      makeBuild({ abilities: [{ ruleCode: strength?.code ?? '', level: 1, parameters: { x: { base: 1, size: 0 } } }] }),
      ruleCatalog,
      config,
      keywords,
    );
    expect(onlyStrength.abilities.find((a) => a.code === 'innate-strength')?.parameters[0].max).toEqual({
      base: 3,
      size: 0,
    });

    // Сила X=2 → Стойкость ограничена до +3 (2+1) и не ниже −1 (2−3).
    const withEndurance = service.build(
      makeBuild({
        abilities: [
          { ruleCode: strength?.code ?? '', level: 1, parameters: { x: { base: 2, size: 0 } } },
          { ruleCode: endurance?.code ?? '', level: 1, parameters: { x: { base: 0, size: 0 } } },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    const enduranceParam = withEndurance.abilities.find((a) => a.code === 'innate-endurance')?.parameters[0];
    expect(enduranceParam?.min).toEqual({ base: -1, size: 0 });
    expect(enduranceParam?.max).toEqual({ base: 3, size: 0 });

    // Стойкость X=−2 → Сила ограничена до +1 (max 1) и не ниже −3.
    const constrainedStrength = service.build(
      makeBuild({
        abilities: [
          { ruleCode: strength?.code ?? '', level: 1, parameters: { x: { base: 0, size: 0 } } },
          { ruleCode: endurance?.code ?? '', level: 1, parameters: { x: { base: -2, size: 0 } } },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    const strengthParam = constrainedStrength.abilities.find((a) => a.code === 'innate-strength')?.parameters[0];
    expect(strengthParam?.min).toEqual({ base: -3, size: 0 });
    expect(strengthParam?.max).toEqual({ base: 1, size: 0 });
  });

  it('Врождённые Ловкость ±3; Интеллект/Восприятие ±1 (док: максимум от Телосложения +1)', () => {
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);

    const dexterity = model.abilities.find((a) => a.code === 'innate-dexterity');
    expect(dexterity?.visible).toBe(true);
    expect(dexterity?.parameters[0]).toMatchObject({ min: { base: -3, size: 0 }, max: { base: 3, size: 0 } });

    for (const code of ['innate-intellect', 'innate-perception']) {
      const ability = model.abilities.find((a) => a.code === code);
      expect(ability?.visible).toBe(true);
      expect(ability?.parameters[0]).toMatchObject({ min: { base: -1, size: 0 }, max: { base: 1, size: 0 } });
    }
  });

  it('Врождённое магическое ядро: лестница базовой мощи и табличная цена', () => {
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);

    const potential = model.abilities.find((a) => a.code === 'magic-core-capacity');
    // Дар без ссылки расы скрыт (см. гейт «Даёт способности / Даёт приобрести»),
    // но лестница и цена spec считаются всегда.
    expect(potential?.visible).toBe(false);
    expect(potential?.characteristic).toBe(true);
    expect(potential?.characteristicCode).toBe('magic-power');
    const param = potential?.parameters[0];
    expect(param).toMatchObject({
      min: { base: 3, size: -1 },
      max: { base: 5, size: 1 },
      label: 'Базовая магическая мощь',
    });
    expect(param?.steps.map((step) => new DimensionalNumber(step.value).toString())).toEqual([
      '3↓',
      '4↓',
      '5↓',
      '3',
      '4',
      '5',
      '3↑',
      '4↑',
      '5↑',
    ]);
    expect(param?.steps.map((step) => step.cost)).toEqual([1, 2, 3, 4, 6, 8, 12, 16, 20]);
  });

  it('Врождённое магическое ядро: выбор мощи 5 → 8 ОС и характеристика magic-power', () => {
    const rule = ruleCatalog.find((r) => r.code === 'magic-core-capacity');
    const model = service.build(
      makeBuild({ abilities: [{ ruleCode: rule?.code ?? '', level: 1, parameters: { x: { base: 5, size: 0 } } }] }),
      ruleCatalog,
      config,
      keywords,
    );

    expect(model.budgets.os.spent).toBe(8);
    const param = model.abilities.find((a) => a.code === 'magic-core-capacity')?.parameters[0];
    expect(param?.value).toEqual({ base: 5, size: 0 });
    expect(param?.steps.find((step) => new DimensionalNumber(step.value).toString() === '5')?.cost).toBe(8);

    const power = model.characteristics.find((c) => c.code === 'magic-power');
    expect(power).toBeDefined();
    expect(power?.base).toEqual({ base: 5, size: 0 });
  });

  it('Врождённое магическое ядро: не выбранное — характеристики мощи нет', () => {
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);

    expect(model.characteristics.find((c) => c.code === 'magic-power')).toBeUndefined();
    expect(model.characteristics.find((c) => c.code === 'magic')).toBeUndefined();
  });

  it('Ахтар: ядро доступно с потолком 5, без бесплатной расовой мощи', () => {
    const ahtar = ruleCatalog.find((r) => r.code === 'ahtar');
    const model = service.build(makeBuild({ raceRuleCode: ahtar?.code ?? '' }), ruleCatalog, config, keywords);

    const potential = model.abilities.find((a) => a.code === 'magic-core-capacity');
    expect(potential?.racial).toBe(true);
    expect(potential?.automatic).toBe(false);
    const param = potential?.parameters[0];
    expect(param?.max).toEqual({ base: 5, size: 0 });
    expect(param?.cappedByRace).toBe(true);
    expect(param?.freeValue).toBe(0);
    expect(model.budgets.os.spent).toBe(0);
    expect(model.characteristics.find((c) => c.code === 'magic')).toBeUndefined();
    expect(model.characteristics.find((c) => c.code === 'magic-power')).toBeUndefined();
  });

  it('Ахтар: покупка ядра с мощью 5 стоит 8 ОС', () => {
    const ahtar = ruleCatalog.find((r) => r.code === 'ahtar');
    const potential = ruleCatalog.find((r) => r.code === 'magic-core-capacity');
    const model = service.build(
      makeBuild({
        raceRuleCode: ahtar?.code ?? '',
        abilities: [{ ruleCode: potential?.code ?? '', level: 1, parameters: { x: { base: 5, size: 0 } } }],
      }),
      ruleCatalog,
      config,
      keywords,
    );

    expect(model.budgets.os.spent).toBe(8);
    const power = model.characteristics.find((c) => c.code === 'magic-power');
    expect(power?.value).toEqual({ base: 5, size: 0 });
  });

  it('Врождённые черты характеристик не попадают в каталог этапа «Основа» (BaseTab фильтрует)', () => {
    const ahtar = ruleCatalog.find((r) => r.code === 'ahtar');
    const model = service.build(makeBuild({ raceRuleCode: ahtar?.code ?? '' }), ruleCatalog, config, keywords);

    const innate = model.abilities.filter((a) => a.characteristic);
    expect(innate.length).toBeGreaterThanOrEqual(6);
    expect(innate.every((a) => a.visible)).toBe(true);
  });

  it('возраст: каталог несёт правило age и таблицы лет видов; ступень резолвится по цепочке расы', () => {
    const alierets = ruleCatalog.find((r) => r.code === 'alierets');
    expect(alierets).toBeDefined();

    // Алиерц → вид human: годы 22 → Молодой (18–25) по наследуемой таблице.
    const model = service.build(
      makeBuild({ raceRuleCode: alierets?.code ?? '', ageYears: 22 }),
      ruleCatalog,
      config,
      keywords,
    );
    expect(model.personality.hasAgeRule).toBe(true);
    expect(model.personality.ageName).toBe('Молодой');
    expect(model.personality.ol).toBe(3);
    expect(model.personality.featureLimit).toBe(3);
    expect(model.budgets.ol.total).toBe(3);
  });

  it('дефолт возраста в каталоге: средняя ступень шкалы (9 ступеней → «Молодой», минимум 18)', () => {
    const alierets = ruleCatalog.find((r) => r.code === 'alierets');
    const model = service.build(makeBuild({ raceRuleCode: alierets?.code ?? '' }), ruleCatalog, config, keywords);

    expect(model.personality.ageScale).toHaveLength(9);
    expect(model.personality.defaultAgeYears).toBe(18);
  });

  it('возраст: ступень «Старый» за диапазонами лет с эффектами', () => {
    const alierets = ruleCatalog.find((r) => r.code === 'alierets');
    const model = service.build(
      makeBuild({ raceRuleCode: alierets?.code ?? '', ageYears: 200 }),
      ruleCatalog,
      config,
      keywords,
    );

    expect(model.personality.ageName).toBe('Старый');
    expect(model.personality.ol).toBe(7);
    const perception = model.characteristics.find((c) => c.code === 'perception');
    expect(perception).toBeDefined();
  });

  it('15 ol-особенностей в модели редактора, группы богатства/общительности/внимательности', () => {
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);
    const olFeatures = model.abilities.filter((ability) => ability.zones.some((zone) => zone.zoneCode === 'ol'));
    expect(olFeatures).toHaveLength(15);

    const groupCodes = model.groups.map((group) => group.code).sort();
    expect(groupCodes).toContain('wealth');
    expect(groupCodes).toContain('sociability');
    expect(groupCodes).toContain('attentiveness');
  });

  it('особенность «Богатый»: бюджет денег = max(фикс, % от лимита); богатство вне лимита особенностей', () => {
    const rich = ruleCatalog.find((r) => r.code === 'rich');
    expect(rich).toBeDefined();
    const alierets = ruleCatalog.find((r) => r.code === 'alierets');
    const model = service.build(
      makeBuild({
        raceRuleCode: alierets?.code ?? '',
        ageYears: 22,
        abilities: [{ ruleCode: rich?.code ?? '', level: 1 }],
      }),
      ruleCatalog,
      config,
      keywords,
    );

    expect(model.budgets.money.total).toBe(400);
    expect(model.personality.wealthRuleIds).toContain(rich?.code);
    // Лимит числа особенностей (Молодой = 3) не учитывает богатство: взятая 1 особенность не исчерпывает лимит.
    expect(model.personality.featureLimit).toBe(3);
  });

  it('дары-навыки (D100): «Общительный» даёт «Тренировку Красноречия 1» и «Манеру общения 1», снять нельзя', () => {
    const sociable = ruleCatalog.find((r) => r.code === 'sociable');
    const model = service.build(
      makeBuild({ abilities: [{ ruleCode: sociable?.code ?? '', level: 1 }] }),
      ruleCatalog,
      config,
      keywords,
    );

    const training = model.abilities.find((a) => a.code === 'krasnorechie');
    expect(training?.gifted).toBe(true);
    expect(training?.level).toBe(1);
    const manner = model.abilities.find((a) => a.code === 'manera-obscheniya');
    expect(manner?.gifted).toBe(true);
    expect(manner?.level).toBe(1);
  });

  it('дары-навыки (D100): «Общительный» не даёт бюджет — gifted-записи не списывают ОР', () => {
    const sociable = ruleCatalog.find((r) => r.code === 'sociable');
    const model = service.build(
      makeBuild({ abilities: [{ ruleCode: sociable?.code ?? '', level: 1 }] }),
      ruleCatalog,
      config,
      keywords,
    );

    expect(model.budgets.or.spent).toBe(0);
  });

  it('апгрейд дарованного навыка (D100): списывается только разница сверх подаренного уровня', () => {
    const sociable = ruleCatalog.find((r) => r.code === 'sociable');
    const training = ruleCatalog.find((r) => r.code === 'krasnorechie');
    // «Общительный» даёт «Тренировку Красноречия 1» бесплатно; 2-й уровень зоны [1,2,3] — доплата 2 ОР.
    const model = service.build(
      makeBuild({
        abilities: [
          { ruleCode: sociable?.code ?? '', level: 1 },
          { ruleCode: training?.code ?? '', level: 2 },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );

    const krasnorechie = model.abilities.find((a) => a.code === 'krasnorechie');
    expect(krasnorechie?.gifted).toBe(true);
    expect(krasnorechie?.giftedLevel).toBe(1);
    expect(krasnorechie?.level).toBe(2);
    expect(model.budgets.or.spent).toBe(2);
  });

  it('автоматические характеристики: у нелюдской расы (эльф teron) base-характеристики = 3 средних', () => {
    const rule = ruleCatalog.find((r) => r.code === 'teron');
    const model = service.build(makeBuild({ raceRuleCode: rule?.code ?? '' }), ruleCatalog, config, keywords);

    for (const code of ['attention', 'reaction', 'memory', 'reasoning', 'communication', 'willpower']) {
      expect(model.characteristics.find((c) => c.code === code)?.base).toEqual({ base: 3, size: 0 });
    }
    // «Мастерство боя» — автополучение со своей базой 3 маленьких ({3|-1}).
    expect(model.characteristics.find((c) => c.code === 'melee-combat')?.base).toEqual({ base: 3, size: -1 });
    // Раса переопределяет базу автоматической характеристики (Стойкость 4) — её значение приоритетнее.
    expect(model.characteristics.find((c) => c.code === 'endurance')?.base).toEqual({ base: 4, size: 0 });
  });

  it('«Тренировка воли»: +{уровень} к Силе воли от тренировки', () => {
    const rule = ruleCatalog.find((r) => r.code === 'trenirovka-voli');
    const model = service.build(
      makeBuild({ abilities: [{ ruleCode: rule?.code ?? '', level: 2 }] }),
      ruleCatalog,
      config,
      keywords,
    );

    const training = model.abilities.find((a) => a.code === 'trenirovka-voli');
    expect(training?.name).toBe('Тренировка воли');
    const willpower = model.characteristics.find((c) => c.code === 'willpower');
    expect(willpower?.modifiers.some((m) => m.delta === 2 && m.sourceRuleCode === 'training')).toBe(true);
  });

  it('«Тренировка Красноречия»: +{уровень} к Красноречию от тренировки, не метод развития общения', () => {
    const rule = ruleCatalog.find((r) => r.code === 'krasnorechie');
    const model = service.build(
      makeBuild({ abilities: [{ ruleCode: rule?.code ?? '', level: 2 }] }),
      ruleCatalog,
      config,
      keywords,
    );

    const training = model.abilities.find((a) => a.code === 'krasnorechie');
    expect(training?.name).toBe('Тренировка Красноречия');
    expect(training?.keywordIds).not.toContain(58);
    const communication = model.characteristics.find((c) => c.code === 'communication');
    expect(communication?.modifiers.some((m) => m.delta === 2)).toBe(true);
  });

  it('«Манера общения»: домен из типов проверок общения (не множественный)', () => {
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);

    const manner = model.abilities.find((a) => a.code === 'manera-obscheniya');
    expect(manner?.multiple).toBe(false);
    expect(manner?.domainRef).toBe('communication-check');
    expect(manner?.domainOptions.map((option) => option.name)).toEqual([
      'Запугивание',
      'Убеждение',
      'Обман',
      'Обольщение',
      'Торговля',
      'Проницательность',
    ]);
  });

  it('«Общительный»: домен «Манера общения» материализует gifted-запись без списания ОР', () => {
    const sociable = ruleCatalog.find((r) => r.code === 'sociable');
    const manner = ruleCatalog.find((r) => r.code === 'manera-obscheniya');
    const build = characterBuildService.setAbilityDomain(
      makeBuild({ abilities: [{ ruleCode: sociable?.code ?? '', level: 1 }] }),
      manner?.code ?? '',
      'Запугивание',
      { domainCode: 'intimidation' },
    );
    const model = service.build(build, ruleCatalog, config, keywords);

    const mannerAbility = model.abilities.find((a) => a.code === 'manera-obscheniya');
    expect(mannerAbility?.gifted).toBe(true);
    expect(mannerAbility?.level).toBe(1);
    expect(mannerAbility?.domain).toBe('Запугивание');
    expect(mannerAbility?.domainCode).toBe('intimidation');
    expect(model.budgets.or.spent).toBe(0);
  });

  it('производный «Ближний бой» (D109): уровень из суммы стоимостей навыков ближнего боя', () => {
    const cost2 = (code: string) => {
      const rule = ruleCatalog.find((r) => r.code === code);

      return rule ? { ruleCode: rule.code, level: 1 } : null;
    };
    const taken = [
      cost2('otstuplenie'), // 1
      cost2('zaschita-znaniem'), // 2
      cost2('adaptatsiya-k-protivniku'), // 2
      cost2('podderzhka'), // 2
      cost2('fekhtovanie'), // 2 → сумма 9
    ].filter((x): x is { ruleCode: string; level: number } => x !== null);

    const model = service.build(makeBuild({ abilities: taken }), ruleCatalog, config, keywords);

    const melee = model.abilities.find((a) => a.code === 'blizhniy-boy');
    expect(melee?.level).toBe(2); // 9 ≥ 8
    // Требование «Ближний бой 1» теперь выполняется (например, у «Обезоруживания»).
    const obezoruzhivanie = model.abilities.find((a) => a.code === 'obezoruzhivanie');
    expect(obezoruzhivanie?.levels[0].met).toBe(true);
  });

  it('«Навыки боя» (D109): даёт +{уровень} к «Мастерству боя» от тренировок', () => {
    const cost2 = (code: string) => {
      const rule = ruleCatalog.find((r) => r.code === code);

      return rule ? { ruleCode: rule.code, level: 1 } : null;
    };
    const taken = [
      cost2('otstuplenie'), // 1
      cost2('zaschita-znaniem'), // 2
      cost2('adaptatsiya-k-protivniku'), // 2
      cost2('podderzhka'), // 2
      cost2('fekhtovanie'), // 2 → сумма 9
    ].filter((x): x is { ruleCode: string; level: number } => x !== null);

    const model = service.build(makeBuild({ abilities: taken }), ruleCatalog, config, keywords);

    const skills = model.abilities.find((a) => a.code === 'blizhniy-boy');
    expect(skills?.name).toBe('Навыки боя');
    expect(skills?.level).toBe(2);
    const melee = model.characteristics.find((c) => c.code === 'melee-combat');
    expect(melee?.base).toEqual({ base: 3, size: -1 });
    expect(melee?.modifiers.some((m) => m.delta === 2)).toBe(true);
  });

  it('агрегат «Развитие восприятия» (D108): два метода стоимостью 2 дают уровень 1', () => {
    const skill = (code: string) => {
      const rule = ruleCatalog.find((r) => r.code === code);

      return rule ? { ruleCode: rule.code, level: 1 } : null;
    };
    // Ориентирование и Чтение следов — методы развития восприятия, Стоимость 2 каждый.
    const taken = [skill('orientirovanie'), skill('chtenie-sledov')].filter(
      (x): x is { ruleCode: string; level: number } => x !== null,
    );
    const alierets = ruleCatalog.find((r) => r.code === 'alierets');
    const model = service.build(
      makeBuild({ raceRuleCode: alierets?.code ?? '', abilities: taken }),
      ruleCatalog,
      config,
      keywords,
    );

    // Уровень агрегата 1: два метода ≥1 есть, но для уровня 2 нужны ещё два ≥2 — их нет.
    const aggregate = model.abilities.find((a) => a.code === 'razvitie-vospriyatiya');
    expect(aggregate?.level).toBe(1);
    // Бонус от уровня агрегата приходит на базы производной Восприятие (attention/reaction).
    const attention = model.characteristics.find((c) => c.code === 'attention');
    expect(attention?.modifiers.some((m) => m.delta === 1)).toBe(true);
    const reaction = model.characteristics.find((c) => c.code === 'reaction');
    expect(reaction?.modifiers.some((m) => m.delta === 1)).toBe(true);
    // Восприятие (min баз) выросло на 1.
    const perception = model.characteristics.find((c) => c.code === 'perception');
    expect(new DimensionalNumber(perception?.value ?? { base: 0, size: 0 }).toNumber()).toBe(4);
  });

  it('«Развитие внимательности/реакции» дают модификатор от тренировки к базам Восприятия', () => {
    const vnim = ruleCatalog.find((r) => r.code === 'razvitie-vnimatelnosti');
    const reak = ruleCatalog.find((r) => r.code === 'razvitie-reaktsii');
    const alierets = ruleCatalog.find((r) => r.code === 'alierets');
    const model = service.build(
      makeBuild({
        raceRuleCode: alierets?.code ?? '',
        abilities: [
          { ruleCode: vnim?.code ?? '', level: 1 },
          { ruleCode: reak?.code ?? '', level: 2 },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );

    // Модификатор от «Тренировки» (источник training): +1 к Внимательности за уровень навыка.
    const attention = model.characteristics.find((c) => c.code === 'attention');
    const attentionMod = attention?.modifiers.find((m) => m.sourceRuleCode === 'training');
    expect(attentionMod?.delta).toBe(1);
    expect(attention?.value).toEqual({ base: 4, size: 0 });

    // +2 к Реакции за второй уровень.
    const reaction = model.characteristics.find((c) => c.code === 'reaction');
    const reactionMod = reaction?.modifiers.find((m) => m.sourceRuleCode === 'training');
    expect(reactionMod?.delta).toBe(2);
    expect(reaction?.value).toEqual({ base: 5, size: 0 });

    // Восприятие = min(Внимательность, Реакция) выросло соответственно.
    const perception = model.characteristics.find((c) => c.code === 'perception');
    expect(new DimensionalNumber(perception?.value ?? { base: 0, size: 0 }).toNumber()).toBe(4);
  });

  it('«Развитие внимательности/реакции» не методы развития восприятия (D108 их не считает)', () => {
    const skill = (code: string) => {
      const rule = ruleCatalog.find((r) => r.code === code);

      return rule ? { ruleCode: rule.code, level: 1 } : null;
    };
    // Два «Развития внимательности/реакции» — раньше ошибочно давали бонус агрегата «Развитие восприятия».
    const taken = [skill('razvitie-vnimatelnosti'), skill('razvitie-reaktsii')].filter(
      (x): x is { ruleCode: string; level: number } => x !== null,
    );
    const alierets = ruleCatalog.find((r) => r.code === 'alierets');
    const model = service.build(
      makeBuild({ raceRuleCode: alierets?.code ?? '', abilities: taken }),
      ruleCatalog,
      config,
      keywords,
    );

    // Агрегат D108 требует ≥2 методов с method-perception: эти навыки больше не методы → бонуса нет.
    const attention = model.characteristics.find((c) => c.code === 'attention');
    expect(attention?.modifiers.some((m) => m.delta === 2)).toBe(false);
    // Восприятие = min баз (3 + 1 = 4 у каждой базы), без бонуса агрегата → итог 4, а не 5.
    const perception = model.characteristics.find((c) => c.code === 'perception');
    expect(new DimensionalNumber(perception?.value ?? { base: 0, size: 0 }).toNumber()).toBe(4);
  });

  it('«Развитие памяти/мышления» дают модификатор от тренировки к Памяти/Мышлению', () => {
    const pamyat = ruleCatalog.find((r) => r.code === 'razvitie-pamyati');
    const myshlenie = ruleCatalog.find((r) => r.code === 'razvitie-myshleniya');
    const alierets = ruleCatalog.find((r) => r.code === 'alierets');
    const model = service.build(
      makeBuild({
        raceRuleCode: alierets?.code ?? '',
        abilities: [
          { ruleCode: pamyat?.code ?? '', level: 1 },
          { ruleCode: myshlenie?.code ?? '', level: 2 },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );

    const memory = model.characteristics.find((c) => c.code === 'memory');
    const memoryMod = memory?.modifiers.find((m) => m.sourceRuleCode === 'training');
    expect(memoryMod?.delta).toBe(1);
    expect(memory?.value).toEqual({ base: 4, size: 0 });

    const reasoning = model.characteristics.find((c) => c.code === 'reasoning');
    const reasoningMod = reasoning?.modifiers.find((m) => m.sourceRuleCode === 'training');
    expect(reasoningMod?.delta).toBe(2);
    expect(reasoning?.value).toEqual({ base: 5, size: 0 });

    const intellect = model.characteristics.find((c) => c.code === 'intellect');
    expect(new DimensionalNumber(intellect?.value ?? { base: 0, size: 0 }).toNumber()).toBe(4);
  });

  it('агрегат «Развитие восприятия»: уровень 1 за два метода стоимостью ≥1 ([2,2])', () => {
    const skill = (code: string) => {
      const rule = ruleCatalog.find((r) => r.code === code);

      return rule ? { ruleCode: rule.code, level: 1 } : null;
    };
    // Два метода стоимости 2 (Ориентирование, Чтение следов): для уровня 1 хватает, для 2 — нет.
    const taken = [skill('orientirovanie'), skill('chtenie-sledov')].filter(
      (x): x is { ruleCode: string; level: number } => x !== null,
    );
    const alierets = ruleCatalog.find((r) => r.code === 'alierets');
    const model = service.build(
      makeBuild({ raceRuleCode: alierets?.code ?? '', abilities: taken }),
      ruleCatalog,
      config,
      keywords,
    );

    const aggregate = model.abilities.find((a) => a.code === 'razvitie-vospriyatiya');
    expect(aggregate?.level).toBe(1);
    // Бонус от уровня агрегата приходит на базы Восприятия (attention/reaction) источником «Развитие».
    const attention = model.characteristics.find((c) => c.code === 'attention');
    expect(attention?.modifiers.some((m) => m.delta === 1 && m.sourceRuleCode === 'development')).toBe(true);
  });

  it('агрегат «Развитие восприятия»: уровень 2 за [2,1,2,1] (без пересечения методов)', () => {
    const skill = (code: string) => {
      const rule = ruleCatalog.find((r) => r.code === code);

      return rule ? { ruleCode: rule.code, level: 1 } : null;
    };
    // Два метода стоимости 2 + два метода стоимости 1: уровень 1 берёт [1,1], уровень 2 — [2,2].
    const taken = [
      skill('orientirovanie'), // 2
      skill('orientirovanie-po-sledam'), // 1
      skill('chtenie-sledov'), // 2
      skill('postoyannaya-bditelnost'), // 1
    ].filter((x): x is { ruleCode: string; level: number } => x !== null);
    const alierets = ruleCatalog.find((r) => r.code === 'alierets');
    const model = service.build(
      makeBuild({ raceRuleCode: alierets?.code ?? '', abilities: taken }),
      ruleCatalog,
      config,
      keywords,
    );

    const aggregate = model.abilities.find((a) => a.code === 'razvitie-vospriyatiya');
    expect(aggregate?.level).toBe(2);
    // +2 к базам Восприятия от агрегата (плюс модификаторы методов не дают сами по себе).
    const attention = model.characteristics.find((c) => c.code === 'attention');
    expect(attention?.modifiers.some((m) => m.delta === 2)).toBe(true);
  });

  it('улучшения: parentCode из карточки + авто-требование родителя', () => {
    const akrobatika = ruleCatalog.find((r) => r.code === 'akrobatika');

    const withoutParent = service.build(makeBuild(), ruleCatalog, config);
    const boevaya = withoutParent.abilities.find((a) => a.code === 'boevaya-akrobatika');
    expect(boevaya?.parentCode).toBe('akrobatika');
    expect(boevaya?.levels[0]?.met).toBe(false);
    expect(boevaya?.levels[0]?.reason).toContain('Акробатика');

    // Цепочка улучшений: требование родителя — это синтез из привязки, не ручное требование.
    const tryuki = withoutParent.abilities.find((a) => a.code === 'smertonosnye-tryuki');
    expect(tryuki?.parentCode).toBe('boevaya-akrobatika');
    expect(tryuki?.levels[0]?.met).toBe(false);

    // Родитель взят — улучшение доступно.
    const withParent = service.build(
      makeBuild({ abilities: [{ ruleCode: akrobatika?.code ?? '', level: 1 }] }),
      ruleCatalog,
      config,
    );
    const withAcrobatics = withParent.abilities.find((a) => a.code === 'boevaya-akrobatika');
    expect(withAcrobatics?.levels[0]?.met).toBe(true);

    // «Смертоносные трюки» требуют «Боевую акробатику» (одной «Акробатики» недостаточно).
    const withTryuki = withParent.abilities.find((a) => a.code === 'smertonosnye-tryuki');
    expect(withTryuki?.levels[0]?.met).toBe(false);
  });

  it('множественный навык: экземпляры со своим уровнем, бюджет = сумма по экземплярам', () => {
    const language = ruleCatalog.find((r) => r.code === 'vladenie-yazykom');

    // «Владение языком»: [2,2,2] — экземпляр уровня 3 = 6, уровня 1 = 2. Итог 8.
    const model = service.build(
      makeBuild({
        abilities: [
          { ruleCode: language?.code ?? '', level: 3, domain: 'Сомнорил', zone: 'or', domainCode: 'somnoril' },
          { ruleCode: language?.code ?? '', level: 1, domain: 'Гаргат', zone: 'or', domainCode: 'gargat' },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );

    const ability = model.abilities.find((a) => a.code === 'vladenie-yazykom');
    expect(ability?.multiple).toBe(true);
    // level = max по экземплярам; instances со своими уровнями, кодами словаря и пер-экземплярными уровнями.
    expect(ability?.level).toBe(3);
    expect(ability?.instances.map(({ domain, domainCode, level }) => ({ domain, domainCode, level }))).toEqual([
      { domain: 'Сомнорил', domainCode: 'somnoril', level: 3 },
      { domain: 'Гаргат', domainCode: 'gargat', level: 1 },
    ]);
    expect(ability?.instances.every((instance) => Array.isArray(instance.levels) && instance.levels.length === 3)).toBe(
      true,
    );
    expect(model.budgets.or.spent).toBe(8);

    // Словарь языков резолвится из правил ревизии (type 'language').
    expect(ability?.domainOptions.some((option) => option.code === 'somnoril')).toBe(true);
    expect(ability?.domainOptions.some((option) => option.code === 'yaryn')).toBe(true);
    expect(ability?.domainOptions.some((option) => option.code === 'locx')).toBe(false);
  });

  it('множественный навык: уровень экземпляра для требований = max (has_ability)', () => {
    const language = ruleCatalog.find((r) => r.code === 'vladenie-yazykom');
    // Улучшение «Правильное произношение» требует «Владение языком» уровня 1.
    const without = service.build(makeBuild(), ruleCatalog, config, keywords);
    const pronunciation = without.abilities.find((a) => a.code === 'pravilnoe-proiznoshenie');
    expect(pronunciation?.levels[0]?.met).toBe(false);

    const withLanguage = service.build(
      makeBuild({ abilities: [{ ruleCode: language?.code ?? '', level: 1, domain: 'Сомнорил', zone: 'or' }] }),
      ruleCatalog,
      config,
      keywords,
    );
    const available = withLanguage.abilities.find((a) => a.code === 'pravilnoe-proiznoshenie');
    expect(available?.levels[0]?.met).toBe(true);
  });
});

describe('«Владение оружием» (C2): семья оружия и лестница', () => {
  const skill = ruleCatalog.find((r) => r.code === 'vladenie-oruzhiem');
  const famKinzhal = ruleCatalog.find((r) => r.code === 'fam-kinzhal-nozh');

  it('домен «Владения оружием» = семьи (weapon_family); экземпляр с доменом', () => {
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);
    const ability = model.abilities.find((a) => a.code === 'vladenie-oruzhiem');
    expect(ability?.multiple).toBe(true);
    expect(ability?.domainOptions.length).toBeGreaterThanOrEqual(20);
    expect(ability?.domainOptions.some((option) => option.code === 'fam-kinzhal-nozh')).toBe(true);
    expect(famKinzhal?.type).toBe('weapon_family');
  });

  it('бюджет списывает лестницу семьи (Кинжал и Нож [1,3,5])', () => {
    const build = makeBuild({
      abilities: [
        { ruleCode: skill?.code ?? '', level: 1, domain: 'Кинжал и Нож', domainCode: 'fam-kinzhal-nozh', zone: 'or' },
      ],
    });
    const model = service.build(build, ruleCatalog, config, keywords);
    expect(model.budgets.or.spent).toBe(1);

    const lvl3 = service.build(
      makeBuild({
        abilities: [
          { ruleCode: skill?.code ?? '', level: 3, domain: 'Кинжал и Нож', domainCode: 'fam-kinzhal-nozh', zone: 'or' },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    expect(lvl3.budgets.or.spent).toBe(1 + 3 + 5);
  });

  it('лимит уровня экземпляра = длина лестницы семьи (Лук 5 уровней)', () => {
    const base = makeBuild();
    const withLuk = characterBuildService.addAbilityInstance(base, skill?.code ?? '', 'Лук', ruleCatalog, {
      zone: 'or',
      domainCode: 'fam-luk',
    });
    const up = characterBuildService.setAbilityInstanceLevel(withLuk, skill?.code ?? '', 'Лук', 5, ruleCatalog, {
      zone: 'or',
    });
    expect(up.abilities.find((a) => a.ruleCode === skill?.code && a.domain === 'Лук')?.level).toBe(5);

    const over = characterBuildService.setAbilityInstanceLevel(withLuk, skill?.code ?? '', 'Лук', 6, ruleCatalog, {
      zone: 'or',
    });
    expect(over.abilities.find((a) => a.ruleCode === skill?.code && a.domain === 'Лук')?.level).toBe(1);
  });
});

describe('«Владение оружием» — мастерство оружий семьи (C3)', () => {
  const skill = ruleCatalog.find((r) => r.code === 'vladenie-oruzhiem');
  const famKinzhal = ruleCatalog.find((r) => r.code === 'fam-kinzhal-nozh');

  it('weaponProficiencyLevels: семьи из экземпляров владения', () => {
    const levels = weaponProficiencyService.weaponProficiencyLevels(
      [
        { ruleCode: skill?.code ?? '', level: 3, domain: 'Кинжал и Нож', domainCode: 'fam-kinzhal-nozh' },
        { ruleCode: skill?.code ?? '', level: 2, domain: 'Лук', domainCode: 'fam-luk' },
      ],
      ruleCatalog,
    );
    expect(levels.get('fam-kinzhal-nozh')).toBe(3);
    expect(levels.get('fam-luk')).toBe(2);
  });

  it('weaponMasteryEntries: ближний бой — оружия семьи (Кинжал, Стилет, Метательный нож) со бонусом', () => {
    const model = service.build(
      makeBuild({
        abilities: [
          { ruleCode: skill?.code ?? '', level: 3, domain: 'Кинжал и Нож', domainCode: 'fam-kinzhal-nozh', zone: 'or' },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    const melee = model.characteristics.find((c) => c.code === 'melee-combat');
    const levels = weaponProficiencyService.weaponProficiencyLevels(
      [{ ruleCode: skill?.code ?? '', level: 3, domain: 'Кинжал и Нож', domainCode: 'fam-kinzhal-nozh' }],
      ruleCatalog,
    );
    const entries = weaponProficiencyService.weaponMasteryEntries(['strike'], melee!, levels, ruleCatalog);
    const names = entries.map((entry) => entry.weaponName).sort();
    expect(names).toContain('Кинжал');
    expect(names).toContain('Стилет');
    expect(names).toContain('Метательный нож');
    expect(entries.every((entry) => entry.bonus === 3)).toBe(true);
    // дальний бой: у семьи «Кинжал и Нож» есть метательные профили → тайл тоже есть
    const ranged = model.characteristics.find((c) => c.code === 'ranged-combat');
    const rangedEntries = weaponProficiencyService.weaponMasteryEntries(
      ['throw', 'shoot'],
      ranged!,
      levels,
      ruleCatalog,
    );
    expect(rangedEntries.length).toBeGreaterThan(0);
  });

  it('fam-kinzhal-nozh — правило weapon_family (семья с лестницей)', () => {
    expect(famKinzhal?.type).toBe('weapon_family');
    expect((famKinzhal?.spec as { costs?: number[] }).costs).toEqual([1, 3, 5]);
  });

  describe('бюджет денег + инвентарь (шаг «Инвентарь», R2/R6)', () => {
    const dagger = ruleCatalog.find((r) => r.code === 'kinzhal');
    const sword = ruleCatalog.find((r) => r.code === 'fekhtovalnyy-mech');
    const moneyConfig: CharacterCreationConfig = { osTotal: 20, orTotal: 12, moneyBudget: 3000 };

    it('покупка списывает деньги; бюджет считает потраченное; превышение гейтится', () => {
      expect(dagger).toBeDefined();
      expect(sword).toBeDefined();

      // New: после донорма (ensureInventoryBaseline) build.money = effectiveMoney.
      let build = makeBuild({ money: 3000 });
      let model = service.build(build, ruleCatalog, moneyConfig);
      expect(model.budgets.money.total).toBe(3000);
      expect(model.budgets.money.spent).toBe(0);
      expect(model.budgets.money.exceeded).toBe(false);

      // Покупка кинжала (800 гм): деньги уменьшаются, потрачено = 800.
      build = characterBuildService.buyItem(build, dagger?.code ?? '', 1, ruleCatalog);
      model = service.build(build, ruleCatalog, moneyConfig);
      expect(build.money).toBe(2200);
      expect(model.budgets.money.spent).toBe(800);
      expect(model.budgets.money.exceeded).toBe(false);

      // Покупка двух мечей (2000 гм каждый): уходим в минус → превышение (R6 — в модели разрешено).
      build = characterBuildService.buyItem(build, sword?.code ?? '', 2, ruleCatalog);
      model = service.build(build, ruleCatalog, moneyConfig);
      expect(build.money).toBe(-1800);
      expect(build.inventory.filter((item) => item.ruleCode === sword?.code)).toHaveLength(2);
      expect(model.budgets.money.spent).toBe(4800);
      expect(model.budgets.money.exceeded).toBe(true);
    });

    it('отмена покупки возвращает деньги в бюджет', () => {
      const baseline = { inventory: [], money: 3000 };
      let build = makeBuild({ money: 3000 });
      build = characterBuildService.buyItem(build, dagger?.code ?? '', 1, ruleCatalog);

      build = characterBuildService.cancelItemPurchase(build, baseline, dagger?.code ?? '', 1, ruleCatalog);

      expect(build.money).toBe(3000);
      expect(build.inventory).toEqual([]);
      const model = service.build(build, ruleCatalog, moneyConfig);
      expect(model.budgets.money.exceeded).toBe(false);
    });
  });

  describe('экипировка влияет на характеристики (доспех/щит)', () => {
    it('латный доспех: штраф к силе −2 и потолок ловкости 4↓²', () => {
      const ahtar = ruleCatalog.find((r) => r.code === 'ahtar');
      const armor = ruleCatalog.find((r) => r.name === 'Латный доспех');
      expect(ahtar).toBeDefined();
      expect(armor).toBeDefined();

      const model = service.build(
        makeBuild({
          raceRuleCode: ahtar!.code,
          inventory: [{ id: 1, ruleCode: armor!.code, quantity: 1, equipped: true }],
        }),
        ruleCatalog,
        config,
      );

      const strength = model.characteristics.find((c) => c.code === 'strength');
      const dexterity = model.characteristics.find((c) => c.code === 'dexterity');
      // база 3 + штраф −2 → 4↓ (значение 2)
      expect(strength?.value).toEqual({ base: 4, size: -1 });
      expect(strength?.modifiers.some((m) => m.sourceRuleCode === armor!.code && m.delta === -2)).toBe(true);
      // потолок 4↓² (значение 1): база 3 зажимается
      expect(dexterity?.value).toEqual({ base: 4, size: -2 });
      const capMod = dexterity?.modifiers.find((m) => m.limit != null);
      expect(capMod?.limit).toEqual({ base: 4, size: -2 });
      expect(capMod?.sourceRuleCode).toBe(armor!.code);
      // потолок задан характеристикой: формула фиксированного размерного значения
      expect(capMod?.limitFormula).toBe('число 4↓²');
    });

    it('щит ограничивает Ловкость формулой [Сила] (значение и формула в модификаторе)', () => {
      const aneit = ruleCatalog.find((r) => r.code === 'aneit');
      const shield = ruleCatalog.find((r) => r.name === 'Маленький щит');
      expect(aneit).toBeDefined();
      expect(shield).toBeDefined();

      const model = service.build(
        makeBuild({
          raceRuleCode: aneit!.code,
          inventory: [{ id: 1, ruleCode: shield!.code, quantity: 1, equipped: true }],
        }),
        ruleCatalog,
        config,
      );

      const dexterity = model.characteristics.find((c) => c.code === 'dexterity');
      // Ловкость 3 (база) > потолок [Сила] = Сила 5↓ (значение 2) → зажата до 5↓
      expect(dexterity?.value).toEqual({ base: 5, size: -1 });
      const capMod = dexterity?.modifiers.find((m) => m.limit != null);
      expect(capMod?.limit).toEqual({ base: 5, size: -1 });
      expect(capMod?.limitFormula).toBe('Сила');
      expect(capMod?.sourceRuleCode).toBe(shield!.code);
    });

    it('неэкипированный предмет не влияет на характеристики', () => {
      const ahtar = ruleCatalog.find((r) => r.code === 'ahtar');
      const armor = ruleCatalog.find((r) => r.name === 'Латный доспех');

      const model = service.build(
        makeBuild({
          raceRuleCode: ahtar!.code,
          inventory: [{ id: 1, ruleCode: armor!.code, quantity: 1, equipped: false }],
        }),
        ruleCatalog,
        config,
      );

      expect(model.characteristics.find((c) => c.code === 'strength')?.value).toEqual({ base: 3, size: 0 });
      expect(model.characteristics.find((c) => c.code === 'dexterity')?.value).toEqual({ base: 3, size: 0 });
    });
  });

  it('баг: врождённые черты характеристик не доплачиваются как «Общие черты»', () => {
    const surchargeMechanic: Mechanic = {
      id: 4,
      code: 'purchase_surcharge',
      name: 'Прогрессивная доплата',
      description: '',
      version: '1.0.0',
    };
    const innateRuleId = (code: string): string => ruleCatalog.find((r) => r.code === code)?.code ?? '';
    let build = makeBuild();
    build = characterBuildService.setAbilityParameter(build, innateRuleId('innate-strength'), 'x', 1, ruleCatalog);
    build = characterBuildService.setAbilityParameter(build, innateRuleId('innate-endurance'), 'x', 1, ruleCatalog);
    build = characterBuildService.setAbilityParameter(build, innateRuleId('innate-dexterity'), 'x', 1, ruleCatalog);

    const model = service.build(build, ruleCatalog, config, keywords, [surchargeMechanic]);

    // Три врождённые черты характеристик (свой блок «Характеристики») — НЕ «общие»: доплаты нет.
    expect(model.budgets.osSurcharge).toBeUndefined();
    // X=1 каждой: табличная цена 2 ОС, без доплаты.
    expect(model.budgets.os.spent).toBe(6);
  });

  it('основные боевые действия — зона or и явная секция каталога', () => {
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);
    for (const code of [
      'dodge',
      'block',
      'simple-melee-attack',
      'simple-ranged-attack',
      'simple-touch',
      'simple-push',
      'turn',
    ]) {
      const ability = model.abilities.find((entry) => entry.code === code);
      expect(
        ability?.zones.map((zone) => zone.zoneCode),
        code,
      ).toEqual(['or']);
      expect(ability?.automatic, code).toBe(true);
      expect(ability?.visible, code).toBe(false);
      const rule = ruleCatalog.find((entry) => entry.code === code);
      expect(rule?.catalogSection).toBe(
        code === 'simple-melee-attack' ||
          code === 'simple-ranged-attack' ||
          code === 'simple-touch' ||
          code === 'simple-push'
          ? 'scenes-combat-basic-attacks'
          : 'scenes-combat-defense',
      );
      expect(rule?.keywordIds, code).not.toContain(20);
    }
    expect(ruleCatalog.some((rule) => rule.code === 'melee-fighting')).toBe(false);
    expect(model.abilities.some((ability) => ability.code === 'melee-fighting')).toBe(false);
  });

  it('перевязка и зажим — автоматические действия зоны or', () => {
    const model = service.build(makeBuild(), ruleCatalog, config, keywords);
    const bandage = model.abilities.find((entry) => entry.code === 'perevyazat');
    const squeeze = model.abilities.find((entry) => entry.code === 'zazhat');
    expect(bandage?.automatic).toBe(true);
    expect(squeeze?.automatic).toBe(true);
    expect(bandage?.zones.map((zone) => zone.zoneCode)).toEqual(['or']);
    expect(squeeze?.zones.map((zone) => zone.zoneCode)).toEqual(['or']);
    expect(ruleCatalog.find((rule) => rule.code === 'perevyazat')?.catalogSection).toBe('abilities-acquired-medicine');
    expect(ruleCatalog.find((rule) => rule.code === 'zazhat')?.catalogSection).toBe('abilities-acquired-other');
  });

  it('защита от закона закрыта при physiology и открыта при laws', () => {
    const blocked = service.build(
      makeBuild({
        abilities: [
          {
            ruleCode: 'znanie',
            level: 1,
            fieldCode: 'physiology',
            slots: { species: { code: 'human', text: 'Люди' } },
            domain: 'Знание о физиологии · Люди',
          },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    expect(blocked.abilities.find((ability) => ability.code === 'zaschita-ot-zakona')?.levels[0].met).toBe(false);
    const open = service.build(
      makeBuild({
        abilities: [
          {
            ruleCode: 'znanie',
            level: 1,
            fieldCode: 'laws',
            slots: { region: { code: 'raden', text: 'Раден' } },
            domain: 'Знание о законах · Раден',
          },
        ],
      }),
      ruleCatalog,
      config,
      keywords,
    );
    expect(open.abilities.find((ability) => ability.code === 'zaschita-ot-zakona')?.levels[0].met).toBe(true);
  });
});
