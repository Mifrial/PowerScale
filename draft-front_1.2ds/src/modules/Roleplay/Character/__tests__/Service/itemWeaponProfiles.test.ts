import { describe, it, expect } from 'vitest';
import { ruleCatalog } from '@/modules/Roleplay/Rule/Mock/mockRules';
import { itemWeaponProfilesService } from '@/modules/Roleplay/Character/Service/Instance/itemWeaponProfilesService';
import { itemModifierService } from '@/modules/Roleplay/Rule/init';
import { CharacteristicNumber } from '@/modules/Roleplay/Rule/Value/CharacteristicNumber';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { FormulaContext } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';

const specOf = (name: string): ItemSpec => {
  const rule =
    ruleCatalog.find((r) => r.name === name && r.type === 'item') ?? ruleCatalog.find((r) => r.name === name);
  expect(rule, name).toBeDefined();

  return rule!.spec as ItemSpec;
};

const characteristicValues = new Map<string, DimensionalNumberValue>([
  ['strength', { base: 5, size: 0 }],
  ['dexterity', { base: 4, size: 0 }],
]);

const context: FormulaContext = {
  characteristicValues,
  abilityLevels: new Map(),
};

const resolveName = (code: string): string | null => {
  const names: Record<string, string> = { strength: 'Сила', dexterity: 'Ловкость' };

  return names[code] ?? null;
};

describe('weaponProfileViews (панель предмета редактора)', () => {
  it('пасть Грогхаара: «Сила удара» {3|1}, урон 5 колющего, пробитие 2', () => {
    const [strike] = itemWeaponProfilesService.weaponProfileViews(specOf('Пасть'), context, resolveName);

    expect(strike?.profileTypeLabel).toBe('Удар');
    expect(strike?.actionCharacteristicsLabel).toEqual(['Сила 3↑']);
    expect(strike?.damageLabel).toBe('5 колющего');
    // [Сила−5] от {3|1} = {4|-1} = 2 — в интерфейсе та же величина в размерной нотации.
    expect(strike?.penetrationLabel).toBe('4↓ пробития');
    expect(strike?.accuracyLabel).toBe('3');
    expect(strike?.dodgeBenefitLabel).toBe('-1');
  });

  it('пата: два профиля удара, значения урона/пробития от текущей Силы', () => {
    const views = itemWeaponProfilesService.weaponProfileViews(specOf('Пата'), context, resolveName);

    expect(views).toHaveLength(2);
    const [rubyashchiy, kolyushchiy] = views;

    // рубящий: [Сила − 4] → Сила 5 даёт 4↓ (значение 2), пробитие [Сила − 3] → 5↓, точность 4, дистанция ½ ипари (1↓)
    expect(rubyashchiy?.profileTypeLabel).toBe('Удар');
    expect(rubyashchiy?.damageLabel).toBe('4↓ рубящего');
    expect(rubyashchiy?.damageFormula).toBe('Сила − 4');
    expect(rubyashchiy?.penetrationLabel).toBe('5↓ пробития');
    expect(rubyashchiy?.penetrationFormula).toBe('Сила − 3');
    expect(rubyashchiy?.accuracyLabel).toBe('4');
    expect(rubyashchiy?.distanceLabel).toBe('0 - 1↓');
    expect(rubyashchiy?.falloffLabel).toBeNull();
    expect(rubyashchiy?.dodgeBenefitLabel).toBe('-6');

    // колющий: [Сила − 3] → 5↓ колющего, пробитие [Сила − 2] → 3, точность 3
    expect(kolyushchiy?.damageLabel).toBe('5↓ колющего');
    expect(kolyushchiy?.damageFormula).toBe('Сила − 3');
    expect(kolyushchiy?.penetrationLabel).toBe('3 пробития');
    expect(kolyushchiy?.accuracyLabel).toBe('3');
    expect(kolyushchiy?.dodgeBenefitLabel).toBe('-4');
  });

  it('Драконья пасть поднимает Силу удара пасти: урон 7, пробитие 3', () => {
    const modifier = ruleCatalog.find((rule) => rule.code === 'dragon-maw-strength');
    expect(modifier).toBeDefined();
    const { spec } = itemModifierService.applyStack(specOf('Пасть'), [modifier!], ['maw', 'weapon']);
    const [strike] = itemWeaponProfilesService.weaponProfileViews(spec, context, resolveName);

    expect(strike?.actionCharacteristicsLabel).toEqual(['Сила 5↑']);
    // {3|1} +2 по шкале = {5|1}; урон [Сила−1] переполняется в {4|1} = 8, пробитие {3|0} = 3.
    expect(strike?.damageLabel).toBe('4↑ колющего');
    expect(strike?.penetrationLabel).toBe('3 пробития');
  });

  it('Драконьи крылья: урон +2, прочность +3 пункта', () => {
    const modifier = ruleCatalog.find((rule) => rule.code === 'dragon-wings-upgrade');
    expect(modifier).toBeDefined();
    const base = specOf('Крыло');
    const { spec } = itemModifierService.applyStack(base, [modifier!], ['wing', 'weapon']);
    const deltaSum = (item: ItemSpec): number => {
      const formula = item.weapon!.weapon_profiles[0]!.damage.formula;

      return formula.type === 'actionCharacteristic'
        ? formula.modifier.reduce((sum, entry) => sum + entry.delta, 0)
        : 0;
    };

    expect(deltaSum(spec) - deltaSum(base)).toBe(2);
    expect(
      CharacteristicNumber.from(spec.weapon!.durability!).modifyDiffTo(new DimensionalNumber(base.weapon!.durability!)),
    ).toBe(3);
  });

  it('Драконьи рога: пробитие и прочность +1 плюс размер Магии', () => {
    const modifier = ruleCatalog.find((rule) => rule.code === 'dragon-horns-upgrade');
    expect(modifier).toBeDefined();
    const base = specOf('Рога');
    const { spec } = itemModifierService.applyStack(base, [modifier!], ['horns', 'weapon'], {
      evaluateScalar: (formula) => (formula.type === 'characteristic_size' ? 1 : 0),
    });
    const penetrationDelta = (item: ItemSpec): number => {
      const formula = item.weapon!.weapon_profiles[0]!.penetration;

      return formula.type === 'actionCharacteristic'
        ? formula.modifier.reduce((sum, entry) => sum + entry.delta, 0)
        : 0;
    };

    expect(penetrationDelta(spec) - penetrationDelta(base)).toBe(2);
    expect(
      CharacteristicNumber.from(spec.weapon!.durability!).modifyDiffTo(new DimensionalNumber(base.weapon!.durability!)),
    ).toBe(2);
  });

  it('Драконий доспех: модификатор добавляет слой защиты с источником armor и надёжностью 6', () => {
    const modifier = ruleCatalog.find((rule) => rule.code === 'dragon-armor-defense');
    expect(modifier).toBeDefined();
    const { spec } = itemModifierService.applyStack(specOf('Драконий доспех'), [modifier!], ['armor-item'], {
      evaluateDimensional: (formula) => (formula.type === 'max' ? { base: 5, size: 0 } : { base: 0, size: 0 }),
    });
    expect(spec.armor?.defense_slots).toEqual([
      { defense: { base: 5, size: 0 }, durability: 6, source_code: 'armor', protects_internal: false },
    ]);
  });

  it('ручной арбалет: фикс. урон/пробитие (без формулы в скобках), дистанция от базы действия (3×10), дальнобойность', () => {
    const [shoot] = itemWeaponProfilesService.weaponProfileViews(specOf('Ручной арбалет'), context, resolveName);

    expect(shoot?.profileTypeLabel).toBe('Выстрел');
    expect(shoot?.damageLabel).toBe('3 колющего');
    expect(shoot?.damageFormula).toBeNull();
    expect(shoot?.penetrationLabel).toBe('0 пробития');
    expect(shoot?.penetrationFormula).toBeNull();
    expect(shoot?.accuracyLabel).toBe('3');
    expect(shoot?.distanceLabel).toBe('0 - 30');
    expect(shoot?.falloffLabel).toBe('10');
  });

  it('маленький щит: атакующий профиль из ShieldBlock.weapon_profiles', () => {
    const [strike] = itemWeaponProfilesService.weaponProfileViews(specOf('Маленький щит'), context, resolveName);

    expect(strike?.profileTypeLabel).toBe('Удар');
    expect(strike?.damageLabel).toBe('4 дробящего');
    expect(strike?.damageFormula).toBe('Сила − 1');
    expect(strike?.penetrationLabel).toBe('0 пробития');
    expect(strike?.accuracyLabel).toBe('4');
    expect(strike?.distanceLabel).toBe('0');
    expect(strike?.dodgeBenefitLabel).toBe('-1');
  });

  it('не-оружие (доспех) — пусто', () => {
    expect(itemWeaponProfilesService.weaponProfileViews(specOf('Латный доспех'), context, resolveName)).toEqual([]);
    expect(itemWeaponProfilesService.weaponProfileViews(undefined, context, resolveName)).toEqual([]);
  });
});

describe('itemParamsView (параметры предмета)', () => {
  it('пата (оружие): вес, мин. сила, прочность, защита/эффективность блокирования', () => {
    const params = itemWeaponProfilesService.itemParamsView(specOf('Пата'), characteristicValues, ruleCatalog);

    expect(params).toEqual({
      weightLabel: '1 кг',
      minStrengthLabel: '4',
      durabilityLabel: '5↑⁴',
      blockDefenseLabel: '5',
      blockEfficiencyLabel: '4',
      characteristicLimitsLabel: null,
      resistanceLabels: [],
      maxAgilityLabel: null,
      strengthPenaltyLabel: null,
      occupyHandsLabel: '1',
      defenseLines: [],
    });
  });

  it('ручной арбалет: параметры из WeaponBlock', () => {
    const params = itemWeaponProfilesService.itemParamsView(
      specOf('Ручной арбалет'),
      characteristicValues,
      ruleCatalog,
    );

    expect(params?.weightLabel).toBe('1 кг');
    expect(params?.minStrengthLabel).toBe('4');
    expect(params?.blockDefenseLabel).toBe('4');
    expect(params?.blockEfficiencyLabel).toBe('3');
  });

  it('маленький щит: блок + макс. Ловкость/Реакция (формула [Сила])', () => {
    const params = itemWeaponProfilesService.itemParamsView(specOf('Маленький щит'), characteristicValues, ruleCatalog);

    expect(params?.weightLabel).toBe('1.5 кг');
    expect(params?.minStrengthLabel).toBe('4');
    expect(params?.durabilityLabel).toBe('3↑');
    expect(params?.blockDefenseLabel).toBe('6');
    expect(params?.blockEfficiencyLabel).toBe('5');
    expect(params?.characteristicLimitsLabel).toBe('Макс. Ловкость/Реакция: 5 (Сила)');
    expect(params?.defenseLines).toEqual([]);
  });

  it('латный доспех: вес, макс. ловкость, штраф к силе и слои защиты', () => {
    const params = itemWeaponProfilesService.itemParamsView(specOf('Латный доспех'), characteristicValues, ruleCatalog);

    expect(params?.weightLabel).toBe('25 кг');
    expect(params?.maxAgilityLabel).toBeNull();
    expect(params?.characteristicLimitsLabel).toBe('Ловкость: 4↓² (число 4↓²)');
    expect(params?.strengthPenaltyLabel).toBe('-2');
    expect(params?.defenseLines).toEqual([
      { defense: '12', sourceLabel: 'доспеха', durability: 3 },
      { defense: '3', sourceLabel: 'доспеха', durability: 6 },
    ]);
    expect(params?.minStrengthLabel).toBeNull();
    expect(params?.blockDefenseLabel).toBeNull();
  });

  it('чешуя: врождённый слой защиты 1 с надёжностью 10 от чешуи', () => {
    const params = itemWeaponProfilesService.itemParamsView(specOf('Чешуя'), characteristicValues, ruleCatalog);

    expect(params?.weightLabel).toBeNull();
    expect(params?.durabilityLabel).toBeNull();
    expect(params?.defenseLines).toEqual([{ defense: '1', sourceLabel: 'чешуи', durability: 10 }]);
  });

  it('не-снаряжение (зелье/undefined) — null', () => {
    expect(
      itemWeaponProfilesService.itemParamsView(specOf('Зелье концентрации'), characteristicValues, ruleCatalog),
    ).toBeNull();
    expect(itemWeaponProfilesService.itemParamsView(undefined, characteristicValues, ruleCatalog)).toBeNull();
  });
});
