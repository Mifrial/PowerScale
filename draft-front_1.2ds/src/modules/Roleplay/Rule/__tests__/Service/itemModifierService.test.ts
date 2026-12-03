import { describe, it, expect } from 'vitest';
import { reactive } from 'vue';
import { ItemModifierService } from '@/modules/Roleplay/Rule/Service/ItemModifierService';
import { mockModsImport } from '@/modules/Roleplay/Rule/Mock/mockModsImport';
import { mockItemImport } from '@/modules/Roleplay/Rule/Mock/mockItemImport';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { ItemModifierApplies } from '@/modules/Roleplay/Rule/Dto/Item/ItemModifierApplies';
import type { ItemModifierPrice } from '@/modules/Roleplay/Rule/Dto/Item/ItemModifierPrice';
import type { ItemModifierSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemModifierSpec';
import { itemSpecService } from '@/modules/Roleplay/Rule/Service/Instance/itemSpecService';

const service = new ItemModifierService();

function applies(partial: Partial<ItemModifierApplies> = {}): ItemModifierApplies {
  return {
    keyword_all: partial.keyword_all ?? [],
    keyword_any: partial.keyword_any ?? [],
    keyword_none: partial.keyword_none ?? [],
  };
}

function price(partial: Partial<ItemModifierPrice> = {}): ItemModifierPrice {
  return {
    factor: partial.factor ?? null,
    add_gm: partial.add_gm ?? null,
    add_gm_per_100g: partial.add_gm_per_100g ?? null,
    min_final_gm: partial.min_final_gm ?? null,
    by_keyword: partial.by_keyword ?? null,
  };
}

describe('ItemModifierService', () => {
  describe('isApplicable', () => {
    it('пустое all+any — применимо ко всем, none режет', () => {
      expect(service.isApplicable(applies(), ['weapon'])).toBe(true);
      expect(service.isApplicable(applies({ keyword_none: ['shield-item'] }), ['weapon', 'shield-item'])).toBe(false);
    });

    it('keyword_all требует все признаки; keyword_any — хотя бы один', () => {
      expect(service.isApplicable(applies({ keyword_all: ['weapon'] }), ['weapon'])).toBe(true);
      expect(service.isApplicable(applies({ keyword_all: ['weapon'] }), ['armor-item'])).toBe(false);
      expect(service.isApplicable(applies({ keyword_any: ['shield-item', 'armor-item'] }), ['armor-item'])).toBe(true);
      expect(service.isApplicable(applies({ keyword_any: ['shield-item', 'armor-item'] }), ['weapon'])).toBe(false);
    });

    it('щит с признаком weapon не проходит «только оружие» при none shield-item', () => {
      const weaponOnly = applies({ keyword_all: ['weapon'], keyword_none: ['shield-item'] });
      expect(service.isApplicable(weaponOnly, ['weapon'])).toBe(true);
      expect(service.isApplicable(weaponOnly, ['weapon', 'shield-item'])).toBe(false);
    });
  });

  describe('computePrice', () => {
    it('множители /2 /3 /1.2 и min_final', () => {
      expect(service.computePrice(100, price({ factor: 0.5 }), [], null)).toBe(50);
      expect(service.computePrice(100, price({ factor: 1 / 3 }), [], null)).toBe(33);
      expect(service.computePrice(120, price({ factor: 1 / 1.2 }), [], null)).toBe(100);
      expect(service.computePrice(100, price({ factor: 3, min_final_gm: 1000 }), [], null)).toBe(1000);
    });

    it('слагаемое и на 100 г веса; вес null → 0', () => {
      expect(service.computePrice(100, price({ add_gm: 250 }), [], null)).toBe(350);
      expect(service.computePrice(100, price({ add_gm_per_100g: 100 }), [], { base: 1, size: 0 })).toBe(1100);
      expect(service.computePrice(100, price({ add_gm_per_100g: 100 }), [], { base: 0.5, size: 0 })).toBe(600);
      expect(service.computePrice(100, price({ add_gm_per_100g: 100 }), [], null)).toBe(100);
    });

    it('by_keyword: приоритет armor-item, затем shield-item, затем weapon', () => {
      const poor = price({
        factor: 1 / 1.2,
        by_keyword: {
          'armor-item': { factor: 0.5 },
          'shield-item': { factor: 0.5 },
        },
      });
      expect(service.computePrice(120, poor, ['weapon'], null)).toBe(100);
      expect(service.computePrice(120, poor, ['weapon', 'shield-item'], null)).toBe(60);
      expect(service.computePrice(120, poor, ['armor-item', 'weapon'], null)).toBe(60);
    });

    it('стек двух модификаторов — слева направо', () => {
      const stacked = service.computeStack(100, [price({ factor: 2 }), price({ add_gm: 50 })], [], null);
      expect(stacked).toBe(250);
    });
  });

  describe('formatPriceLabel', () => {
    it('собирает множитель, слагаемые и порог', () => {
      expect(service.formatPriceLabel(price({ factor: 1.2, add_gm: 250 }))).toBe('×1.2 · +250 гм');
      expect(service.formatPriceLabel(price({ add_gm_per_100g: 100, min_final_gm: 1000 }))).toBe(
        '+100 гм / 100 г · минимум 1000 гм',
      );
      expect(service.formatPriceLabel(price())).toBeNull();
    });
  });

  describe('toggleSelection', () => {
    it('exclusive-тип заменяет модификатор того же типа', () => {
      const typeRule = {
        id: null,
        code: 'craft-quality',
        type: 'item_modifier_type' as const,
        name: 'Качество',
        description: '',
        spaceId: 1,
        keywordIds: [],
        mechanics: [],
        createdAt: 1767225600,
        spec: { exclusive: true },
      };
      const poor = {
        ...typeRule,
        id: null,
        code: 'mod-poor',
        type: 'item_modifier' as const,
        spec: {
          type_code: 'craft-quality',
          applies: applies(),
          price: price(),
          effects: [],
        },
      };
      const sturdy = { ...poor, id: null, code: 'mod-sturdy' };
      const coating = {
        ...poor,
        id: null,
        code: 'mod-coat',
        spec: { ...poor.spec, type_code: 'coating' },
      };

      expect(service.toggleSelection(['mod-poor'], 'mod-sturdy', [typeRule, poor, sturdy, coating])).toEqual([
        'mod-sturdy',
      ]);
      expect(service.toggleSelection(['mod-poor'], 'mod-coat', [typeRule, poor, sturdy, coating])).toEqual([
        'mod-poor',
        'mod-coat',
      ]);
      expect(service.toggleSelection(['mod-poor'], 'mod-poor', [typeRule, poor, sturdy])).toEqual([]);
    });
  });

  describe('applyStack', () => {
    const dagger = mockItemImport.find((rule) => rule.code === 'kinzhal')!;
    const plate = mockItemImport.find((rule) => rule.code === 'latnyy-dospekh')!;
    const weighted = mockModsImport.find((rule) => rule.code === 'weighted')!;
    const poorly = mockModsImport.find((rule) => rule.code === 'poorly-made')!;
    const silvered = mockModsImport.find((rule) => rule.code === 'silvered')!;
    const breastplate = mockModsImport.find((rule) => rule.code === 'breastplate-only')!;

    function specOf(rule: Rule): ItemSpec {
      return rule.spec as ItemSpec;
    }

    function damageDeltas(item: ItemSpec): { type: string; formulaType: string; deltas: number[] }[] {
      return (item.weapon?.weapon_profiles ?? []).map((profile) => ({
        type: profile.type,
        formulaType: profile.damage.formula.type,
        deltas:
          profile.damage.formula.type === 'actionCharacteristic'
            ? profile.damage.formula.modifier.map((m) => m.delta)
            : [],
      }));
    }

    it('облегчённый щит и доспех: вес ×0.75 один раз', () => {
      const lightened = mockModsImport.find((rule) => rule.code === 'lightened')!;
      const { spec } = service.applyStack(specOf(dagger), [lightened], ['shield-item', 'armor-item']);
      expect(spec.weight).toEqual({ base: 1, size: -5 });
    });

    it('утяжелённый из каталога: вес один раз, блок и урон оружия', () => {
      const { spec, cost } = service.applyStack(specOf(dagger), [weighted], ['weapon']);
      expect(spec.weight).toEqual({ base: 1, size: -5 });
      expect(spec.block_profile?.defense).toEqual({ base: 3.75, size: 0 });
      expect(spec.weapon?.min_strength).toEqual({ base: 3, size: 1 });
      expect(cost).toBe(1200);
      const rows = damageDeltas(spec);
      const slash = rows.find((row) => row.formulaType === 'actionCharacteristic' && row.type === 'strike');
      expect(slash?.deltas).toEqual([-3, 1]);
    });

    it('operations: вес один раз, блок оружия и источник прибавки', () => {
      const weightedOps: Rule = {
        ...weighted,
        spec: {
          ...(weighted.spec as ItemModifierSpec),
          operations: [
            { type: 'weight', factor: 1.25, source_code: 'mass' },
            {
              type: 'block',
              factor: 1.25,
              when: { keyword_all: ['weapon'], keyword_any: [], keyword_none: [] },
              source_code: 'mass',
            },
            {
              type: 'action_strength',
              field: 'damage',
              delta: 1,
              profiles: ['strike', 'throw'],
              when: { keyword_all: ['weapon'], keyword_any: [], keyword_none: [] },
              source_code: 'mass',
            },
            {
              type: 'action_strength',
              field: 'penetration',
              delta: 2,
              profiles: ['strike'],
              when: { keyword_all: ['weapon'], keyword_any: [], keyword_none: [] },
              source_code: 'mass',
            },
          ],
        },
      };
      const { spec } = service.applyStack(specOf(dagger), [weightedOps], ['weapon', 'shield-item']);
      expect(spec.weight).toEqual({ base: 1, size: -5 });
      expect(spec.block_profile?.defense).toEqual({ base: 3.75, size: 0 });
      const strike = spec.weapon?.weapon_profiles.find(
        (profile) => profile.type === 'strike' && profile.damage.formula.type === 'actionCharacteristic',
      );
      const damage = strike?.damage.formula;
      const penetration = strike?.penetration;
      expect(damage?.type).toBe('actionCharacteristic');
      if (damage?.type === 'actionCharacteristic') {
        expect(damage.modifier.at(-1)).toMatchObject({ delta: 1, source_code: 'mass' });
      }
      if (penetration?.type === 'actionCharacteristic') {
        expect(penetration.modifier.at(-1)).toMatchObject({ delta: 2, source_code: 'mass' });
      }
    });

    it('action_strength: delta_formula прибавляется к статической дельте до применения', () => {
      const formulaModifier: Rule = {
        ...weighted,
        spec: {
          ...(weighted.spec as ItemModifierSpec),
          operations: [
            {
              type: 'action_strength',
              field: 'damage',
              delta: 1,
              delta_formula: { type: 'fixed', value: 2 },
              profiles: ['strike'],
              damage_type_codes: ['slashing'],
              when: { keyword_all: ['weapon'], keyword_any: [], keyword_none: [] },
              source_code: 'mass',
            },
          ],
        },
      };
      const { spec } = service.applyStack(specOf(dagger), [formulaModifier], ['weapon'], {
        evaluateScalar: (formula) => (formula.type === 'fixed' ? formula.value : 0),
      });
      const strike = spec.weapon?.weapon_profiles.find((profile) => profile.damage.damage_type_code === 'slashing');
      const damage = strike?.damage.formula;
      expect(damage?.type).toBe('actionCharacteristic');
      if (damage?.type === 'actionCharacteristic') {
        expect(damage.modifier.at(-1)).toMatchObject({ delta: 3, source_code: 'mass' });
      }
    });

    it('action_strength без evaluateScalar учитывает только статическую дельту', () => {
      const formulaModifier: Rule = {
        ...weighted,
        spec: {
          ...(weighted.spec as ItemModifierSpec),
          operations: [
            {
              type: 'action_strength',
              field: 'damage',
              delta: 1,
              delta_formula: { type: 'fixed', value: 2 },
              profiles: ['strike'],
              damage_type_codes: ['slashing'],
              when: { keyword_all: ['weapon'], keyword_any: [], keyword_none: [] },
              source_code: 'mass',
            },
          ],
        },
      };
      const { spec } = service.applyStack(specOf(dagger), [formulaModifier], ['weapon']);
      const strike = spec.weapon?.weapon_profiles.find((profile) => profile.damage.damage_type_code === 'slashing');
      const damage = strike?.damage.formula;
      expect(damage?.type).toBe('actionCharacteristic');
      if (damage?.type === 'actionCharacteristic') {
        expect(damage.modifier.at(-1)).toMatchObject({ delta: 1, source_code: 'mass' });
      }
    });

    it('durability: delta_formula добавляется к статической дельте, без вычислителя — только статическая', () => {
      const durabilityModifier: Rule = {
        ...weighted,
        spec: {
          ...(weighted.spec as ItemModifierSpec),
          operations: [
            {
              type: 'durability',
              delta: 1,
              delta_formula: { type: 'fixed', value: 2 },
              when: { keyword_all: ['weapon'], keyword_any: [], keyword_none: [] },
              source_code: 'temper',
            },
          ],
        },
      };
      const base = specOf(dagger);
      const withEvaluator = service.applyStack(base, [durabilityModifier], ['weapon'], {
        evaluateScalar: (formula) => (formula.type === 'fixed' ? formula.value : 0),
      });
      expect(withEvaluator.spec.weapon?.durability).toEqual({ base: 5, size: 2 });
      const withoutEvaluator = service.applyStack(base, [durabilityModifier], ['weapon']);
      expect(withoutEvaluator.spec.weapon?.durability).toEqual({ base: 3, size: 2 });
    });

    it('один источник оставляет сильнейшую прибавку силы', () => {
      const modifier: Rule = {
        ...weighted,
        spec: {
          ...(weighted.spec as ItemModifierSpec),
          operations: [
            {
              type: 'min_strength',
              delta: 2,
              when: { keyword_all: ['weapon'], keyword_any: [], keyword_none: [] },
              source_code: 'mass',
            },
            {
              type: 'min_strength',
              delta: 1,
              when: { keyword_all: ['weapon'], keyword_any: [], keyword_none: [] },
              source_code: 'mass',
            },
          ],
        },
      };
      const { spec } = service.applyStack(specOf(dagger), [modifier], ['weapon']);
      expect(spec.weapon?.min_strength).toEqual(
        service.applyStack(
          specOf(dagger),
          [
            {
              ...modifier,
              spec: {
                ...(modifier.spec as ItemModifierSpec),
                operations: [
                  {
                    type: 'min_strength',
                    delta: 2,
                    when: { keyword_all: ['weapon'], keyword_any: [], keyword_none: [] },
                    source_code: 'mass',
                  },
                ],
              },
            },
          ],
          ['weapon'],
        ).spec.weapon?.min_strength,
      );
    });

    it('defense_slot добавляет слой, resistance — источник и надёжность', () => {
      const base = specOf(plate);
      const item: ItemSpec = {
        ...base,
        armor: {
          defense_slots: [{ defense: { base: 4, size: 0 }, durability: 2, source_code: 'armor' }],
          resistance_slots: [
            { damage_type_code: 'electricity', value: { base: 10, size: 0 }, durability: 2, source_code: 'armor' },
          ],
          characteristic_limits: [
            {
              characteristic_code: 'dexterity',
              limit: { type: 'characteristic', characteristic_code: 'endurance', modifier: 0 },
            },
          ],
        },
      };
      const modifier = {
        ...plate,
        code: 'racial-test',
        type: 'item_modifier',
        spec: {
          type_code: 'racial',
          operations: [
            { type: 'armor_reliability', set: 4 },
            {
              type: 'defense_slot',
              source_code: 'perfection',
              durability: 10,
              value: { type: 'literal', value: { base: 2, size: 0 } },
            },
            {
              type: 'resistance',
              damage_type_code: 'electricity',
              mode: 'add',
              value: 5,
              durability: 10,
              source_code: 'skin-source',
            },
            { type: 'characteristic_limit', characteristic_code: 'dexterity', delta: -2 },
          ],
        },
      } as Rule;
      const { spec } = service.applyStack(item, [modifier], ['armor-item']);

      expect(spec.armor?.defense_slots).toHaveLength(2);
      expect(spec.armor?.defense_slots[1]).toEqual({
        defense: { base: 2, size: 0 },
        durability: 10,
        source_code: 'perfection',
        protects_internal: false,
      });
      expect(spec.armor?.resistance_slots[0]).toEqual({
        damage_type_code: 'electricity',
        value: { base: 15, size: 0 },
        durability: 4,
        source_code: 'armor',
      });
      expect(spec.armor?.defense_slots[0]?.durability).toBe(4);
      expect(spec.armor?.characteristic_limits[0]?.limit).toEqual({
        type: 'characteristic',
        characteristic_code: 'endurance',
        modifier: -2,
      });
    });

    it('mana_capacity задаёт ёмкость, defense_slot считает от маны предмета', () => {
      const item: ItemSpec = {
        ...specOf(dagger),
        armor: { defense_slots: [], resistance_slots: [], characteristic_limits: [] },
      };
      const modifier = {
        ...plate,
        code: 'magic-skin-mana',
        type: 'item_modifier',
        spec: {
          type_code: 'racial',
          operations: [
            { type: 'mana_capacity', set: 16 },
            {
              type: 'defense_slot',
              source_code: 'perfection',
              durability: 10,
              value: {
                type: 'from_scalar',
                value: {
                  type: 'floor_div',
                  dividend: { type: 'item_mana' },
                  divisor: { type: 'fixed', value: 4 },
                },
              },
            },
          ],
        },
      } as Rule;
      const { spec } = service.applyStack(item, [modifier], ['armor-item'], {
        evaluateDimensional: () => ({ base: 3, size: 0 }),
      });

      expect(spec.mana_capacity).toBe(16);
      expect(spec.armor?.defense_slots[0]).toEqual({
        defense: { base: 3, size: 0 },
        durability: 10,
        source_code: 'perfection',
        protects_internal: false,
      });
    });

    it('resistance remove снимает слой только своего источника', () => {
      const base = specOf(plate);
      const item: ItemSpec = {
        ...base,
        armor: {
          defense_slots: [],
          resistance_slots: [
            {
              damage_type_code: 'magic-damage',
              value: { base: 1, size: 0 },
              durability: 10,
              source_code: 'skin-source',
            },
            { damage_type_code: 'magic-damage', value: { base: 1, size: 0 }, durability: null, source_code: 'innate' },
          ],
          characteristic_limits: [],
        },
      };
      const modifier = {
        ...plate,
        code: 'magic-skin-mana',
        type: 'item_modifier',
        spec: {
          type_code: 'racial',
          operations: [
            {
              type: 'resistance',
              damage_type_code: 'magic-damage',
              mode: 'remove',
              value: 0,
              source_code: 'skin-source',
            },
          ],
        },
      } as Rule;
      const { spec } = service.applyStack(item, [modifier], ['armor-item']);

      expect(spec.armor?.resistance_slots).toHaveLength(1);
      expect(spec.armor?.resistance_slots[0]?.source_code).toBe('innate');
    });

    it('плохо сделанный уменьшает размер прочности и даёт помеху инструмента', () => {
      const { spec } = service.applyStack(specOf(dagger), [poorly], ['weapon']);
      expect(spec.weapon?.durability).toEqual({ base: 5, size: 0 });
      expect(spec.advantages).toEqual([{ delta: -1, source_code: 'tool', source_label: 'Плохо сделан' }]);
    });

    it('посеребрение поднимает сопротивление магии до 1', () => {
      const { spec } = service.applyStack(specOf(dagger), [silvered], ['weapon']);
      expect(spec.block_profile?.resistances).toEqual([
        expect.objectContaining({
          damage_type_code: 'magic-damage',
          value: { base: 1, size: 0 },
          durability: null,
        }),
      ]);
    });

    it('нагрудник оставляет четверть веса и снимает штраф силы', () => {
      const plateSpec = specOf(plate);
      const { spec } = service.applyStack(plateSpec, [breastplate], ['armor-item']);
      expect(spec.weight).toEqual(
        itemSpecService.kilogramsToWeight((itemSpecService.weightToKilograms(plateSpec.weight) ?? 0) * 0.25),
      );
      expect(
        spec.grants?.some(
          (grant) => grant.type === 'characteristic_modify' && grant.characteristic_code === 'strength',
        ) ?? false,
      ).toBe(false);
    });

    it('два мода: цена посеребрения и вес утяжелённого', () => {
      const { spec, cost } = service.applyStack(specOf(dagger), [weighted, silvered], ['weapon']);
      expect(spec.weight).toEqual({ base: 1, size: -5 });
      expect(cost).toBe(1700);
    });

    it('клонирует Vue-прокси спека без structuredClone-ошибки', () => {
      const proxied = reactive(specOf(dagger));
      expect(() => service.applyStack(proxied, [weighted], ['weapon'])).not.toThrow();
      expect(proxied.weight).toEqual(specOf(dagger).weight);
    });

    it('импровизированное одно — цена 0; с другими модами — /4 каталога', () => {
      const staff = mockItemImport.find((rule) => rule.code === 'boevoy-posokh')!;
      const improvised = mockModsImport.find((rule) => rule.code === 'improvised')!;
      const { cost: alone } = service.applyStack(specOf(staff), [improvised], ['weapon', 'improvable']);
      expect(alone).toBe(0);
      const { cost: mixed } = service.applyStack(specOf(staff), [improvised, weighted], ['weapon', 'improvable']);
      expect(mixed).toBe(75);
    });

    it('трудное / простое / очень трудное множит цену качества изделия', () => {
      const tekko = mockItemImport.find((rule) => rule.code === 'tekko-kagi')!;
      const whip = mockItemImport.find((rule) => rule.code === 'knut')!;
      const flamberge = mockItemImport.find((rule) => rule.code === 'flamberg')!;
      const excellent = mockModsImport.find((rule) => rule.code === 'excellently-made')!;
      const { cost: hard } = service.applyStack(specOf(tekko), [excellent], ['weapon', 'hard-to-craft']);
      expect(hard).toBe(10000);
      const { cost: easy } = service.applyStack(specOf(whip), [poorly], ['weapon', 'easy-to-craft']);
      expect(easy).toBe(75);
      const { cost: very } = service.applyStack(specOf(flamberge), [excellent], ['weapon', 'very-hard-to-craft']);
      expect(very).toBe(90000);
    });

    it('оковка: металл, минимум 2 ОД; шлем +1 надёжности и помеха на внимательность', () => {
      const staff = mockItemImport.find((rule) => rule.code === 'boevoy-posokh')!;
      const ferrule = mockModsImport.find((rule) => rule.code === 'steel-ferrule')!;
      const helm = mockModsImport.find((rule) => rule.code === 'closed-helm')!;
      const { spec, keywordCodes } = service.applyStack(specOf(staff), [ferrule], ['weapon', 'staff']);
      expect(spec.weapon?.min_action_cost).toBe(2);
      expect(keywordCodes).toEqual(['weapon', 'staff', 'metal']);
      const plateSpec = specOf(plate);
      const { spec: helmed, keywordCodes: afterHelm } = service.applyStack(plateSpec, [helm], ['armor-item']);
      expect(afterHelm).toEqual(['armor-item']);
      expect(helmed.armor?.defense_slots.map((slot) => slot.durability)).toEqual(
        plateSpec.armor?.defense_slots.map((slot) => (slot.durability ?? 0) + 1),
      );
      expect(helmed.check_advantages).toEqual([{ delta: -1, characteristic_codes: ['attention'] }]);
    });

    it('золото — проводник магии 10; носорог удваивает удорожание качества', () => {
      const gold = mockModsImport.find((rule) => rule.code === 'gold')!;
      const rhino = mockModsImport.find((rule) => rule.code === 'stonehide-rhino-leather')!;
      const good = mockModsImport.find((rule) => rule.code === 'good-quality')!;
      const leather = mockItemImport.find((rule) => rule.code === 'kozhanyy-dospekh')!;
      const { spec } = service.applyStack(specOf(dagger), [gold], ['weapon', 'metal']);
      expect(spec.magic_conductor).toBe(10);
      const { cost } = service.applyStack(specOf(leather), [good, rhino], ['armor-item', 'leather']);
      expect(cost).toBe(34000);
    });
  });
});

describe('ItemModifierService: Наросты Терона', () => {
  const hand: ItemSpec = {
    category: 'equipment',
    cost_gm: null,
    weight: null,
    special_rule_codes: [],
    innate: true,
    proficiency_family_code: 'fam-kogti-ruki',
    weapon: {
      min_strength: { base: 3, size: 0 },
      durability: { base: 5, size: 2 },
      weapon_profiles: [
        {
          type: 'strike',
          distance: {
            min: { type: 'ipari', value: { type: 'fixed', value: 0 } },
            max: { type: 'ipari', value: { type: 'dimensional', base: 0, size: 0 } },
          },
          damage: {
            formula: {
              type: 'actionCharacteristic',
              action: 'strike',
              characteristic: 'strength',
              modifier: [{ delta: -2, source_code: null, source_label: null }],
            },
            damage_type_code: 'blunt',
          },
          accuracy: { base: 5, size: 0 },
          penetration: { type: 'fixed', value: 0 },
          dodge_benefit: -3,
        },
      ],
    },
    block_profile: {
      defense: { base: 1, size: 0 },
      efficiency: { base: 5, size: 0 },
      resistances: [],
    },
  };
  const nodules: Rule = {
    id: 9901,
    code: 'body-nodules-hands',
    type: 'item_modifier',
    name: 'Наросты на руках',
    description: '',
    spaceId: 1,
    keywordIds: [],
    mechanics: [],
    createdAt: 1767225600,
    spec: {
      price: price(),
      applies: applies({ keyword_all: ['weapon', 'hand-unarmed'] }),
      effects: [{ text: 'Наросты на руках.' }],
      type_code: 'racial',
      operations: [
        {
          type: 'min_strength',
          delta: 2,
          source_code: 'perfection',
          when: { keyword_all: ['weapon', 'hand-unarmed'], keyword_any: [], keyword_none: [] },
        },
        {
          type: 'action_strength',
          field: 'damage',
          delta: 1,
          profiles: ['strike'],
          damage_type_codes: [],
          source_code: 'perfection',
          when: { keyword_all: ['weapon', 'hand-unarmed'], keyword_any: [], keyword_none: [] },
        },
        {
          type: 'block',
          add: 5,
          source_code: 'perfection',
          when: { keyword_all: ['weapon', 'hand-unarmed'], keyword_any: [], keyword_none: [] },
        },
      ],
    } as ItemModifierSpec,
  };

  it('рука: минимальная сила 5, блок 6, урон +1', () => {
    const { spec } = service.applyStack(hand, [nodules], ['weapon', 'hand-unarmed']);

    expect(spec.weapon?.min_strength).toEqual({ base: 5, size: 0 });
    expect(spec.block_profile?.defense).toEqual({ base: 6, size: 0 });
    const strike = spec.weapon?.weapon_profiles[0].damage.formula;
    expect(strike?.type).toBe('actionCharacteristic');
    if (strike?.type === 'actionCharacteristic') {
      expect(strike.modifier.at(-1)).toMatchObject({ delta: 1, source_code: 'perfection' });
    }
  });

  it('на ногу и предмет без признака руки не действует', () => {
    const { spec } = service.applyStack(hand, [nodules], ['weapon', 'foot-unarmed']);

    expect(spec.weapon?.min_strength).toEqual({ base: 3, size: 0 });
    expect(spec.block_profile?.defense).toEqual({ base: 1, size: 0 });
  });

  it('dragon-maw-strength: Сила удара пасти +2 по шкале характеристик', () => {
    const maw = mockItemImport.find((rule) => rule.code === 'maw');
    const modifier = mockModsImport.find((rule) => rule.code === 'dragon-maw-strength');
    expect(maw && modifier).toBeTruthy();
    const { spec } = service.applyStack(maw!.spec as ItemSpec, [modifier!], ['maw', 'weapon']);

    expect(spec.weapon?.weapon_profiles[0].action_characteristics).toEqual([
      { characteristic: 'strength', value: { type: 'dimensional', base: 5, size: 1 } },
    ]);
  });

  it('острые когти и пронзающие рога: пробитие +1 с источником material', () => {
    const cases = [
      { item: 'claws', modifier: 'sharp-claws-penetration' },
      { item: 'horns', modifier: 'piercing-horns-penetration' },
    ];
    for (const entry of cases) {
      const item = mockItemImport.find((rule) => rule.code === entry.item);
      const modifier = mockModsImport.find((rule) => rule.code === entry.modifier);
      const { spec } = service.applyStack(item!.spec as ItemSpec, [modifier!], [entry.item, 'weapon']);
      const penetration = spec.weapon?.weapon_profiles[0].penetration;
      expect(penetration?.type, entry.item).toBe('actionCharacteristic');
      if (penetration?.type === 'actionCharacteristic') {
        expect(penetration.modifier.at(-1), entry.item).toMatchObject({ delta: 1, source_code: 'material' });
      }
    }
  });
});
