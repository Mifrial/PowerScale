import { describe, it, expect } from 'vitest';
import { mockItemImport } from '@/modules/Roleplay/Rule/Mock/mockItemImport';
import { keywords as mockKeywords } from '@/modules/Roleplay/Keyword/Mock/mockKeywords';
import { ruleCatalog } from '@/modules/Roleplay/Rule/Mock/mockRules';
import { ruleValidationService } from '@/modules/Roleplay/Rule/Service/Instance/ruleValidationService';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import type { WeaponProfile } from '@/modules/Roleplay/Rule/Dto/Item/WeaponProfile';

const itemSpec = (rule: (typeof mockItemImport)[number]): ItemSpec => rule.spec as ItemSpec;

const kwId = (code: string): number => {
  const keyword = mockKeywords.find((k) => k.code === code);
  expect(keyword, `keyword ${code}`).toBeDefined();

  return keyword!.id;
};

describe('mockItemImport (S16, заход «Инвентарь»)', () => {
  it('уникальные id и code; все правила в ruleCatalog', () => {
    const ids = mockItemImport.map((rule) => rule.id);
    const codes = mockItemImport.map((rule) => rule.code);
    expect(new Set(ids).size).toBe(ids.length);
    expect(new Set(codes).size).toBe(codes.length);
    for (const rule of mockItemImport) {
      expect(ruleCatalog.some((entry) => entry.id === rule.id)).toBe(true);
    }
  });

  it('все предметы имеют category, keywordIds и признаки; у снаряжения цена — число', () => {
    const items = mockItemImport.filter((rule) => rule.type === 'item');
    for (const rule of items) {
      const spec = itemSpec(rule);
      expect(spec.category).toBeTruthy();
      expect(rule.keywordIds?.length).toBeGreaterThan(0);
      expect(rule.description.length).toBeGreaterThan(0);
    }
    // Кристаллы импортированы без цены (таблица прайса не разобрана); всё снаряжение/зелья — с ценой.
    const priced = items.filter((rule) => {
      const spec = itemSpec(rule);
      if (spec.innate) return false;

      return spec.weapon || spec.armor || spec.shield || spec.group_code;
    });
    for (const rule of priced) {
      expect(typeof itemSpec(rule).cost_gm).toBe('number');
    }
  });

  it('профили оружия: distance min/max — DistanceValue, damage — formula + тип, accuracy — размерное', () => {
    const weapons = mockItemImport.filter((rule) => itemSpec(rule).weapon);
    expect(weapons.length).toBeGreaterThanOrEqual(30);
    for (const rule of weapons) {
      const weapon = itemSpec(rule).weapon;
      expect(weapon).toBeTruthy();
      for (const profile of weapon!.weapon_profiles) {
        expect(profile.distance.min.type).toBeTruthy();
        expect(profile.damage.formula.type).toBeTruthy();
        expect(profile.accuracy).toHaveProperty('base');
        expect(typeof profile.dodge_benefit).toBe('number');
      }
    }
  });

  it('доспехи имеют слоты защиты, артефакты — group_code', () => {
    const armor = mockItemImport.filter((rule) => itemSpec(rule).armor && !itemSpec(rule).innate);
    expect(armor.length).toBe(5);
    const slotsOf = (code: string) =>
      itemSpec(mockItemImport.find((rule) => rule.code === code)!).armor!.defense_slots.map((slot) => ({
        defense: slot.defense.base,
        durability: slot.durability,
        source: slot.source_code,
      }));
    expect(slotsOf('kozhanyy-dospekh')).toEqual([{ defense: 3, durability: 6, source: 'armor' }]);
    expect(slotsOf('steganyy-dospekh')).toEqual([{ defense: 3, durability: 6, source: 'armor' }]);
    expect(slotsOf('kolchuzhnyy-dospekh')).toEqual([
      { defense: 6, durability: 3, source: 'armor' },
      { defense: 3, durability: 6, source: 'armor' },
    ]);
    expect(slotsOf('cheshuychatyy-dospekh')).toEqual([
      { defense: 9, durability: 3, source: 'armor' },
      { defense: 3, durability: 6, source: 'armor' },
    ]);
    expect(slotsOf('latnyy-dospekh')).toEqual([
      { defense: 12, durability: 3, source: 'armor' },
      { defense: 3, durability: 6, source: 'armor' },
    ]);

    const artifacts = mockItemImport.filter((rule) => itemSpec(rule).group_code);
    expect(artifacts.length).toBeGreaterThanOrEqual(12);
  });

  it('оружие ссылается на семью владения (proficiency_family_code), семьи существуют', () => {
    const weapons = mockItemImport.filter((rule) => itemSpec(rule).weapon);
    const families = mockItemImport.filter((rule) => rule.type === 'weapon_family');
    expect(families.length).toBeGreaterThanOrEqual(20);
    for (const rule of weapons) {
      const code = itemSpec(rule).proficiency_family_code;
      expect(code).toBeTruthy();
      expect(families.some((family) => family.code === code)).toBe(true);
    }
    for (const family of families) {
      expect((family.spec as { costs?: number[] }).costs?.length).toBeGreaterThan(0);
    }
  });

  it('сила удара/выстрела в профилях выражается actionCharacteristic-формулами', () => {
    const ranged = mockItemImport
      .map((rule) => ({ rule, weapon: itemSpec(rule).weapon }))
      .filter(({ weapon }) => weapon?.weapon_profiles.some((p) => p.type === 'shoot'));
    expect(ranged.length).toBeGreaterThan(0);
    for (const { weapon } of ranged) {
      for (const profile of weapon!.weapon_profiles) {
        if (profile.type !== 'shoot') continue;
        if (profile.damage.formula.type === 'actionCharacteristic') {
          expect(profile.damage.formula.action).toBe('shoot');
        }
        if (profile.distance.min.value.type === 'actionCharacteristic') {
          expect(profile.distance.min.value.action).toBe('shoot');
        }
      }
    }
  });

  it('Щиты идут и с атакующим профилем, и с блоком щита', () => {
    const shields = mockItemImport.filter((rule) => itemSpec(rule).shield);
    expect(shields.length).toBe(3);
    for (const rule of shields) {
      const spec = itemSpec(rule);
      expect(spec.block_profile).toHaveProperty('defense');
      expect(spec.block_profile).toHaveProperty('efficiency');
      expect(spec.shield!.weapon_profiles?.length ?? 0).toBeGreaterThan(0);
      for (const profile of spec.shield!.weapon_profiles ?? []) {
        expect(typeof profile.dodge_benefit).toBe('number');
      }
    }
  });

  it('профили атак типизированы WeaponProfile', () => {
    const profile = (mockItemImport.find((r) => r.name === 'Кинжал')?.spec as ItemSpec)?.weapon?.weapon_profiles[0];
    const typed: WeaponProfile | undefined = profile;
    expect(typed?.type).toBe('strike');
  });

  it('признаки оружия из каталога: тип, свойства, подтип, собственное имя (Пата)', () => {
    const weapons = mockItemImport.filter((rule) => itemSpec(rule).weapon);
    for (const rule of weapons) {
      // Раздел + тип + свойства/подтип/имя. У врождённого природного оружия свойств меньше:
      // раздел, «Оружие» и собственный признак — рук оно не занимает.
      expect(rule.keywordIds!.length, rule.name).toBeGreaterThanOrEqual(itemSpec(rule).innate ? 3 : 4);
    }

    const pata = mockItemImport.find((rule) => rule.name === 'Пата');
    expect(pata).toBeDefined();
    const pataKw = pata!.keywordIds ?? [];
    expect(pataKw).toContain(kwId('pata'));
    expect(pataKw).toContain(kwId('weapon'));
    expect(pataKw).toContain(kwId('one-handed'));
    expect(pataKw).toContain(kwId('short'));
    expect(pataKw).toContain(kwId('blade'));
    expect(pataKw).toContain(kwId('metal'));
    // Признаки перенесены из description в keywords.
    expect(pata!.description).not.toContain('клинок, пата');
  });

  it('доспехи без открытого лица; латы — требует владения', () => {
    const leather = mockItemImport.find((rule) => rule.code === 'kozhanyy-dospekh');
    const plate = mockItemImport.find((rule) => rule.code === 'latnyy-dospekh');
    expect(leather?.keywordIds).not.toContain(kwId('open-face'));
    expect(plate?.keywordIds).not.toContain(kwId('open-face'));
    expect(plate?.keywordIds).toContain(kwId('requires-proficiency'));
    for (const rule of mockItemImport.filter((entry) => itemSpec(entry).armor)) {
      expect(rule.keywordIds).not.toContain(kwId('open-face'));
      expect(rule.description).not.toContain('Открытое лицо');
    }
  });

  it('естественное оружие: innate без цены, раздел «Естественное», семьи владения', () => {
    const ruka = mockItemImport.find((rule) => rule.code === 'ruka');
    const noga = mockItemImport.find((rule) => rule.code === 'noga');
    const famNoga = mockItemImport.find((rule) => rule.code === 'fam-noga');
    expect(itemSpec(ruka!).innate).toBe(true);
    expect(itemSpec(noga!).innate).toBe(true);
    expect(itemSpec(ruka!).cost_gm).toBeNull();
    expect(itemSpec(noga!).cost_gm).toBeNull();
    expect(ruka!.keywordIds).toContain(kwId('item-section-natural'));
    expect(noga!.keywordIds).toContain(kwId('item-section-natural'));
    expect(itemSpec(ruka!).proficiency_family_code).toBe('fam-kogti-ruki');
    expect(itemSpec(noga!).proficiency_family_code).toBe('fam-noga');
    expect(famNoga?.type).toBe('weapon_family');
  });

  it('природное оружие Грогхаара: пять профилей, семьи, dodge_benefit и занятие рук', () => {
    const codes = ['claws', 'maw', 'horns', 'tail', 'wing'];
    const families = ['fam-past', 'fam-roga', 'fam-hvost', 'fam-krylo'];
    const items = codes.map((code) => {
      const rule = mockItemImport.find((entry) => entry.code === code);
      expect(rule, code).toBeDefined();

      return rule!;
    });

    for (const rule of items) {
      const spec = itemSpec(rule);
      expect(spec.innate, rule.code).toBe(true);
      expect(spec.cost_gm, rule.code).toBeNull();
      expect(rule.keywordIds).toContain(kwId('item-section-natural'));
      expect(rule.keywordIds).toContain(kwId('weapon'));
      expect(spec.weapon?.weapon_profiles.length, rule.code).toBeGreaterThan(0);
      expect(typeof spec.weapon!.weapon_profiles[0].dodge_benefit, rule.code).toBe('number');
      expect(
        mockItemImport.some((entry) => entry.code === spec.proficiency_family_code && entry.type === 'weapon_family'),
        rule.code,
      ).toBe(true);
    }

    for (const family of families) {
      expect(
        mockItemImport.some((entry) => entry.code === family && entry.type === 'weapon_family'),
        family,
      ).toBe(true);
    }

    // Руку занимают только когти; пасть, рога, хвост и крыло рук не занимают.
    expect(items[0].keywordIds).toContain(kwId('one-handed'));
    for (const rule of items.slice(1)) {
      expect(rule.keywordIds, rule.code).not.toContain(kwId('one-handed'));
    }

    // Блокирование есть у когтей, хвоста и крыла; у пасти и рогов его нет.
    expect(itemSpec(items[0]).block_profile).toBeTruthy();
    expect(itemSpec(items[1]).block_profile).toBeUndefined();
    expect(itemSpec(items[2]).block_profile).toBeUndefined();
    expect(itemSpec(items[3]).block_profile).toBeTruthy();
    expect(itemSpec(items[4]).block_profile).toBeTruthy();

    // Пасть: «Сила удара» {3|1} — фиксированная база действия пасти.
    const maw = itemSpec(items[1]).weapon!.weapon_profiles[0];
    expect(maw.action_characteristics).toEqual([
      { characteristic: 'strength', value: { type: 'dimensional', base: 3, size: 1 } },
    ]);

    // Хвост и крыло бьют на ½ ипари.
    for (const rule of [items[3], items[4]]) {
      expect(itemSpec(rule).weapon!.weapon_profiles[0].distance.max).toEqual({
        type: 'ipari',
        value: { type: 'dimensional', base: 1, size: -1 },
      });
    }

    // Польза уклонения — по шпаргалке §1.2.
    expect(items.map((rule) => itemSpec(rule).weapon!.weapon_profiles[0].dodge_benefit)).toEqual([-6, -1, -4, -1, -3]);
  });

  it('природное оружие Грогхаара проходит проверку ссылок', () => {
    const itemCodes = ['claws', 'maw', 'horns', 'tail', 'wing'];
    const familyCodes = ['fam-past', 'fam-roga', 'fam-hvost', 'fam-krylo', 'fam-kogti-ruki'];
    const pool = mockItemImport.filter((rule) => [...itemCodes, ...familyCodes].includes(rule.code));
    const external = ruleCatalog.filter((rule) => ['strength', 'cutting', 'piercing', 'blunt'].includes(rule.code));

    expect(ruleValidationService.validateRuleReferences([...pool, ...external], mockKeywords)).toEqual([]);
  });

  it('все keywordIds предметов существуют в словаре признаков', () => {
    const ids = new Set(mockKeywords.map((k) => k.id));
    for (const rule of mockItemImport) {
      for (const keywordId of rule.keywordIds ?? []) {
        expect(ids.has(keywordId), `${rule.name}: #${keywordId}`).toBe(true);
      }
    }
  });
});
