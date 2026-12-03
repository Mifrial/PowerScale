import { describe, it, expect } from 'vitest';
import type { CharacterSnapshot } from '@/modules/Roleplay/Character/Dto/Editor/CharacterSnapshot';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { Requirement } from '@/modules/Roleplay/Rule/Dto/Ability/Requirement';
import { RequirementEvaluator } from '@/modules/Roleplay/Character/Service/RequirementEvaluator';

const dim = (base: number, size = 0): DimensionalNumberValue => ({ base, size });

const snapshot: CharacterSnapshot = {
  abilityLevels: new Map([
    ['melee-fighting', 2],
    ['keen-hearing', 1],
  ]),
  abilityKeywords: new Map([['melee-fighting', new Set(['combat', 'skill'])]]),
  characteristicValues: new Map([
    ['strength', dim(3)],
    ['dexterity', dim(3, 1)],
  ]),
  resourceLimits: new Map([['action-points', 2]]),
  keywordCodes: new Set(['combat', 'magic']),
};

const evaluator = new RequirementEvaluator();

// Тот же снимок, но с человекочитаемыми именами (как их наполняет buildSnapshot).
const namedSnapshot: CharacterSnapshot = {
  ...snapshot,
  abilityNames: new Map([
    ['melee-fighting', 'Ближний бой'],
    ['repulsive', 'Омерзительная'],
    ['ugly', 'Уродливая'],
  ]),
  keywordNames: new Map([
    ['combat', 'Бой'],
    ['stealth', 'Скрытность'],
  ]),
  characteristicNames: new Map([
    ['strength', 'Сила'],
    ['dexterity', 'Ловкость'],
  ]),
  resourceNames: new Map([['action-points', 'Очки действия']]),
};

describe('RequirementEvaluator', () => {
  it('has_ability: выполнено при достаточном уровне, иначе причина', () => {
    expect(evaluator.evaluate({ type: 'has_ability', ability_code: 'melee-fighting', min_level: 2 }, snapshot)).toBe(
      true,
    );
    expect(evaluator.evaluate({ type: 'has_ability', ability_code: 'melee-fighting', min_level: 3 }, snapshot)).toBe(
      false,
    );
    expect(
      evaluator.firstFailure([{ type: 'has_ability', ability_code: 'melee-fighting', min_level: 3 }], snapshot),
    ).toBe('требуется способность «melee-fighting» уровня 3');
  });

  it('has_ability без min_level — уровень 1', () => {
    expect(evaluator.evaluate({ type: 'has_ability', ability_code: 'melee-fighting' }, snapshot)).toBe(true);
    expect(evaluator.evaluate({ type: 'has_ability', ability_code: 'missing' }, snapshot)).toBe(false);
  });

  it('has_knowledge: уровень знания типа и подпись', () => {
    const withKnowledge: CharacterSnapshot = { ...snapshot, knowledgeLevels: new Map([['physiology', 2]]) };

    expect(evaluator.evaluate({ type: 'has_knowledge', field_code: 'physiology', min_level: 2 }, withKnowledge)).toBe(
      true,
    );
    expect(evaluator.evaluate({ type: 'has_knowledge', field_code: 'physiology', min_level: 3 }, withKnowledge)).toBe(
      false,
    );
    expect(
      evaluator.firstFailure([{ type: 'has_knowledge', field_code: 'physiology', min_level: 3 }], withKnowledge),
    ).toBe('требуется знание «Физиология» уровня 3');
    expect(evaluator.evaluate({ type: 'has_knowledge', field_code: 'diseases' }, withKnowledge)).toBe(false);
    expect(
      evaluator.unmetAbilities([{ type: 'has_knowledge', field_code: 'physiology' }], snapshot)[0]?.abilityCode,
    ).toBe('znanie');
  });

  it('has_keyword: признак у персонажа (раса/способности)', () => {
    expect(evaluator.evaluate({ type: 'has_keyword', keyword_code: 'combat' }, snapshot)).toBe(true);
    expect(evaluator.evaluate({ type: 'has_keyword', keyword_code: 'stealth' }, snapshot)).toBe(false);
  });

  it('has_ability_keyword: исключает способности с запрещёнными признаками', () => {
    const mixed: CharacterSnapshot = {
      ...snapshot,
      abilityLevels: new Map([
        ['arcane-skill', 1],
        ['known-spell', 1],
      ]),
      abilityKeywords: new Map([
        ['arcane-skill', new Set(['magic'])],
        ['known-spell', new Set(['magic', 'spell'])],
      ]),
    };
    const requirement: Requirement = {
      type: 'has_ability_keyword',
      keyword_code: 'magic',
      min_count: 1,
      exclude_keyword_codes: ['spell', 'magic-path'],
    };
    expect(evaluator.evaluate(requirement, mixed)).toBe(true);
    const onlySpell: CharacterSnapshot = {
      ...mixed,
      abilityLevels: new Map([['known-spell', 1]]),
    };
    expect(evaluator.evaluate(requirement, onlySpell)).toBe(false);
  });

  it('has_ability_keyword: N взятых способностей с признаком', () => {
    expect(evaluator.evaluate({ type: 'has_ability_keyword', keyword_code: 'combat', min_count: 1 }, snapshot)).toBe(
      true,
    );
    expect(evaluator.evaluate({ type: 'has_ability_keyword', keyword_code: 'combat', min_count: 2 }, snapshot)).toBe(
      false,
    );
  });

  it('characteristic_value: размерное сравнение (3↑ = 6 >= 3)', () => {
    expect(
      evaluator.evaluate({ type: 'characteristic_value', characteristic_code: 'dexterity', min: dim(3) }, snapshot),
    ).toBe(true);
    expect(
      evaluator.evaluate({ type: 'characteristic_value', characteristic_code: 'dexterity', min: dim(5) }, snapshot),
    ).toBe(true);
    expect(
      evaluator.evaluate({ type: 'characteristic_value', characteristic_code: 'dexterity', min: dim(7) }, snapshot),
    ).toBe(false);
    expect(
      evaluator.evaluate({ type: 'characteristic_value', characteristic_code: 'strength', min: dim(4) }, snapshot),
    ).toBe(false);
  });

  it('resource_limit: наличие и лимит (числовой и размерный минимум)', () => {
    expect(evaluator.evaluate({ type: 'resource_limit', resource_code: 'action-points' }, snapshot)).toBe(true);
    expect(evaluator.evaluate({ type: 'resource_limit', resource_code: 'action-points', min: 2 }, snapshot)).toBe(true);
    expect(evaluator.evaluate({ type: 'resource_limit', resource_code: 'action-points', min: 3 }, snapshot)).toBe(
      false,
    );
    expect(evaluator.evaluate({ type: 'resource_limit', resource_code: 'missing' }, snapshot)).toBe(false);
  });

  it('and: все части; or: хотя бы одна', () => {
    const and: Requirement = {
      type: 'and',
      children: [
        { type: 'has_keyword', keyword_code: 'combat' },
        { type: 'has_ability', ability_code: 'melee-fighting', min_level: 1 },
      ],
    };
    expect(evaluator.evaluate(and, snapshot)).toBe(true);

    const or: Requirement = {
      type: 'or',
      children: [
        { type: 'has_keyword', keyword_code: 'stealth' },
        { type: 'has_ability', ability_code: 'melee-fighting', min_level: 1 },
      ],
    };
    expect(evaluator.evaluate(or, snapshot)).toBe(true);
  });

  it('firstFailure: первая причина в списке (неявное И)', () => {
    const requirements: Requirement[] = [
      { type: 'has_keyword', keyword_code: 'stealth' },
      { type: 'has_ability', ability_code: 'melee-fighting', min_level: 1 },
    ];
    expect(evaluator.firstFailure(requirements, snapshot)).toBe('требуется признак «stealth»');
  });

  it('failureSummary: все невыполненные причины списка', () => {
    const requirements: Requirement[] = [
      { type: 'has_keyword', keyword_code: 'stealth' },
      { type: 'characteristic_value', characteristic_code: 'strength', min: dim(4) },
    ];
    expect(evaluator.failureSummary(requirements, namedSnapshot)).toBe(
      'требуется признак «Скрытность»; требуется характеристика «Сила» от 4',
    );
  });

  it('человекочитаемые имена в причинах (снимок с именами)', () => {
    expect(
      evaluator.firstFailure([{ type: 'has_ability', ability_code: 'melee-fighting', min_level: 3 }], namedSnapshot),
    ).toBe('требуется способность «Ближний бой» уровня 3');
    expect(evaluator.firstFailure([{ type: 'has_keyword', keyword_code: 'stealth' }], namedSnapshot)).toBe(
      'требуется признак «Скрытность»',
    );
    expect(
      evaluator.firstFailure([{ type: 'has_ability_keyword', keyword_code: 'stealth', min_count: 2 }], namedSnapshot),
    ).toBe('требуется признак «Скрытность» на 2 способностях');
    expect(
      evaluator.firstFailure(
        [{ type: 'characteristic_value', characteristic_code: 'strength', min: dim(4) }],
        namedSnapshot,
      ),
    ).toBe('требуется характеристика «Сила» от 4');
    expect(
      evaluator.firstFailure([{ type: 'resource_limit', resource_code: 'action-points', min: 3 }], namedSnapshot),
    ).toBe('требуется лимит ресурса «Очки действия» от 3');
    expect(evaluator.firstFailure([{ type: 'resource_limit', resource_code: 'missing' }], namedSnapshot)).toBe(
      'требуется ресурс «missing»',
    );
  });

  it('or из has_ability: компактное перечисление альтернатив', () => {
    const or: Requirement = {
      type: 'or',
      children: [
        { type: 'has_ability', ability_code: 'repulsive' },
        { type: 'has_ability', ability_code: 'ugly' },
      ],
    };
    expect(evaluator.firstFailure([or], namedSnapshot)).toBe(
      'нужна одна из способностей: «Омерзительная», «Уродливая»',
    );
  });

  it('or со смешанными детьми: джойн причин', () => {
    const or: Requirement = {
      type: 'or',
      children: [
        { type: 'has_keyword', keyword_code: 'stealth' },
        { type: 'has_ability', ability_code: 'repulsive' },
      ],
    };
    expect(evaluator.firstFailure([or], namedSnapshot)).toBe(
      'требуется признак «Скрытность» или требуется способность «Омерзительная» уровня 1',
    );
  });

  it('min_weapon_mastery: владение оружием по тэгу', () => {
    const wsSnapshot: CharacterSnapshot = {
      ...snapshot,
      weaponProficiencyLevels: new Map([['fam-kinzhal-nozh', 3]]),
      weaponFamilyTags: new Map([['dagger', new Set(['fam-kinzhal-nozh'])]]),
    };

    // Тэг есть, уровень достаточный
    expect(evaluator.evaluate({ type: 'min_weapon_mastery', keyword_code: 'dagger', min_level: 2 }, wsSnapshot)).toBe(
      true,
    );

    // Тэг есть, уровень недостаточный
    expect(evaluator.evaluate({ type: 'min_weapon_mastery', keyword_code: 'dagger', min_level: 4 }, wsSnapshot)).toBe(
      false,
    );

    // Тэга нет ни в одной семье
    expect(evaluator.evaluate({ type: 'min_weapon_mastery', keyword_code: 'bow', min_level: 1 }, wsSnapshot)).toBe(
      false,
    );

    // Нет данных о владении — не проходит
    expect(
      evaluator.evaluate({ type: 'min_weapon_mastery', keyword_code: 'dagger', min_level: 1 }, {
        ...snapshot,
      } as CharacterSnapshot),
    ).toBe(false);
  });

  it('min_weapon_mastery_value: мастерство семьи по тэгу', () => {
    const wsSnapshot: CharacterSnapshot = {
      ...snapshot,
      weaponProficiencyLevels: new Map([['fam-kinzhal-nozh', 3]]),
      weaponMasteryValues: new Map([['fam-kinzhal-nozh', { base: 3, size: 1 }]]),
      weaponFamilyTags: new Map([['dagger', new Set(['fam-kinzhal-nozh'])]]),
    };

    // 3↑ (6) выше 5
    expect(
      evaluator.evaluate(
        { type: 'min_weapon_mastery_value', keyword_code: 'dagger', min: { base: 5, size: 0 } },
        wsSnapshot,
      ),
    ).toBe(true);

    // 3↑ (6) ниже 7
    expect(
      evaluator.evaluate(
        { type: 'min_weapon_mastery_value', keyword_code: 'dagger', min: { base: 7, size: 0 } },
        wsSnapshot,
      ),
    ).toBe(false);

    // Тэга нет ни в одной семье
    expect(
      evaluator.evaluate(
        { type: 'min_weapon_mastery_value', keyword_code: 'bow', min: { base: 1, size: 0 } },
        wsSnapshot,
      ),
    ).toBe(false);

    // Нет значения мастерства — не проходит
    expect(
      evaluator.evaluate({ type: 'min_weapon_mastery_value', keyword_code: 'dagger', min: { base: 1, size: 0 } }, {
        ...snapshot,
      } as CharacterSnapshot),
    ).toBe(false);
  });

  it('has_magic_path и опыт пути', () => {
    const withPath: CharacterSnapshot = {
      ...snapshot,
      magicPaths: new Set(['psionic']),
      magicPathExperience: new Map([['psionic', 6]]),
      magicPathNames: new Map([['psionic', 'Псионик']]),
    };
    expect(evaluator.evaluate({ type: 'has_magic_path', path_code: 'psionic' }, withPath)).toBe(true);
    expect(evaluator.evaluate({ type: 'has_magic_path', path_code: 'psionic' }, snapshot)).toBe(false);
    expect(evaluator.evaluate({ type: 'magic_path_experience', path_code: 'psionic', min: 6 }, withPath)).toBe(true);
    expect(evaluator.evaluate({ type: 'magic_path_experience', path_code: 'psionic', min: 7 }, withPath)).toBe(false);
    expect(evaluator.firstFailure([{ type: 'magic_path_experience', path_code: 'psionic', min: 7 }], withPath)).toBe(
      'требуется опыт пути «Псионик» от 7 (сейчас 6)',
    );
  });

  it('keyword_experience считает сумму цен по всем признакам', () => {
    const withKeywords: CharacterSnapshot = {
      ...snapshot,
      keywordAbilities: [
        { keywords: ['nolomancy', 'nervous-system'], cost: 4 },
        { keywords: ['nolomancy', 'decay'], cost: 3 },
        { keywords: ['electromancy', 'nervous-system'], cost: 5 },
      ],
    };

    expect(evaluator.evaluate({ type: 'keyword_experience', keyword_codes: ['nolomancy'], min: 7 }, withKeywords)).toBe(
      true,
    );
    expect(evaluator.evaluate({ type: 'keyword_experience', keyword_codes: ['nolomancy'], min: 8 }, withKeywords)).toBe(
      false,
    );
    expect(
      evaluator.evaluate(
        { type: 'keyword_experience', keyword_codes: ['nolomancy', 'nervous-system'], min: 4 },
        withKeywords,
      ),
    ).toBe(true);
    expect(
      evaluator.evaluate(
        { type: 'keyword_experience', keyword_codes: ['nolomancy', 'nervous-system'], min: 5 },
        withKeywords,
      ),
    ).toBe(false);
    expect(evaluator.evaluate({ type: 'keyword_experience', keyword_codes: ['nolomancy'], min: 7 }, snapshot)).toBe(
      false,
    );
  });

  it('has_ability в домене пути учитывает includes_path_codes', () => {
    const mixed: CharacterSnapshot = {
      ...snapshot,
      abilityLevels: new Map([
        ['discharge', 1],
        ['estestvoznanie', 1],
      ]),
      abilityInstances: new Map([
        ['discharge', [{ domain: 'Псионик', domainCode: 'psionic', level: 1 }]],
        ['estestvoznanie', [{ domain: '', domainCode: null, level: 1 }]],
      ]),
      magicPathNames: new Map([
        ['psionic', 'Псионик'],
        ['shaman', 'Шаман'],
      ]),
      magicPathCovers: new Map([
        ['psionic', new Set(['psionic'])],
        ['shaman', new Set(['shaman', 'psionic'])],
      ]),
    };
    expect(evaluator.evaluate({ type: 'has_ability', ability_code: 'discharge', min_level: 1 }, mixed, 'Шаман')).toBe(
      true,
    );
    expect(evaluator.evaluate({ type: 'has_ability', ability_code: 'discharge', min_level: 1 }, mixed, 'Псионик')).toBe(
      true,
    );
    // Навык без домена не привязан к пути и удовлетворяет требование на любом пути.
    expect(
      evaluator.evaluate({ type: 'has_ability', ability_code: 'estestvoznanie', min_level: 1 }, mixed, 'Псионик'),
    ).toBe(true);
    const reverse: CharacterSnapshot = {
      ...mixed,
      abilityInstances: new Map([['discharge', [{ domain: 'Шаман', domainCode: 'shaman', level: 1 }]]]),
    };
    expect(
      evaluator.evaluate({ type: 'has_ability', ability_code: 'discharge', min_level: 1 }, reverse, 'Псионик'),
    ).toBe(false);
  });

  it('грамотность: письменность из script_codes языка, не любой алфавит', () => {
    const literate: CharacterSnapshot = {
      ...snapshot,
      abilityLevels: new Map([['pismennost', 1]]),
      abilityInstances: new Map([
        ['pismennost', [{ domain: 'Раденский алфавит', domainCode: 'raden-alphabet', level: 1 }]],
      ]),
      languageScripts: new Map([
        ['rados', new Set(['raden-alphabet', 'raden-glyphs'])],
        ['Радос', new Set(['raden-alphabet', 'raden-glyphs'])],
        ['yaryn', new Set(['kazar-glyphs'])],
      ]),
    };
    expect(
      evaluator.evaluate({ type: 'has_ability', ability_code: 'pismennost', min_level: 1 }, literate, 'rados'),
    ).toBe(true);
    expect(
      evaluator.evaluate({ type: 'has_ability', ability_code: 'pismennost', min_level: 1 }, literate, 'yaryn'),
    ).toBe(false);
  });
});

describe('RequirementEvaluator.unmetAbilities', () => {
  it('возвращает невыполненные способности и альтернативы or', () => {
    const requirements: Requirement[] = [
      { type: 'has_ability', ability_code: 'missing', min_level: 2 },
      { type: 'has_ability', ability_code: 'melee-fighting', min_level: 1 },
      {
        type: 'or',
        children: [
          { type: 'has_ability', ability_code: 'repulsive', min_level: 1 },
          { type: 'has_ability', ability_code: 'ugly', min_level: 1 },
        ],
      },
    ];

    expect(evaluator.unmetAbilities(requirements, namedSnapshot)).toEqual([
      { abilityCode: 'missing', minLevel: 2, label: '«missing» уровня 2' },
      { abilityCode: 'repulsive', minLevel: 1, label: '«Омерзительная» уровня 1' },
      { abilityCode: 'ugly', minLevel: 1, label: '«Уродливая» уровня 1' },
    ]);
  });

  it('выполненная альтернатива or не попадает в список', () => {
    const requirements: Requirement[] = [
      {
        type: 'or',
        children: [
          { type: 'has_ability', ability_code: 'melee-fighting', min_level: 1 },
          { type: 'has_ability', ability_code: 'ugly', min_level: 1 },
        ],
      },
    ];

    expect(evaluator.unmetAbilities(requirements, namedSnapshot)).toEqual([]);
  });

  it('state_absent: выполнено, когда состояние не активно', () => {
    const withStates: CharacterSnapshot = {
      ...snapshot,
      activeStateCodes: new Set(['lineage-cooldown']),
    };
    const requirement: Requirement = { type: 'state_absent', state_code: 'lineage-cooldown' };

    expect(evaluator.evaluate(requirement, snapshot)).toBe(true);
    expect(evaluator.evaluate(requirement, withStates)).toBe(false);
    expect(evaluator.firstFailure([requirement], withStates)).toBe('состояние «lineage-cooldown» активно');
  });
});
