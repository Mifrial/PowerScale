import { describe, it, expect } from 'vitest';
import { CharacterHandsService } from '@/modules/Roleplay/Character/Service/CharacterHandsService';
import type { InventoryItem } from '@/modules/Roleplay/Character/Dto/InventoryItem';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';

const service = new CharacterHandsService();

const itemRule = (code: string, extra: Partial<ItemSpec>): Rule => ({
  id: null,
  code,
  type: 'item',
  name: code,
  description: '',
  spaceId: 1,
  keywordIds: [],
  mechanics: [],
  createdAt: 1767225600,
  spec: {
    category: 'equipment',
    cost_gm: 1,
    weight: null,
    special_rule_codes: [],
    ...extra,
  },
});

const emptyWeapon: ItemSpec['weapon'] = {
  min_strength: null,
  weapon_profiles: [],
};

const bowWeapon = {
  min_strength: null,
  weapon_profiles: [{ type: 'strike' }, { type: 'shoot', extra_hands: 1 }],
} as unknown as ItemSpec['weapon'];

const rules: Rule[] = [
  itemRule('dagger', { weapon: emptyWeapon }),
  itemRule('staff', { occupy_hands: { min: 1, max: 2 }, weapon: emptyWeapon }),
  itemRule('bow', { occupy_hands: { min: 1, max: 1 }, weapon: bowWeapon }),
  itemRule('great', { occupy_hands: { min: 2, max: 2 }, weapon: emptyWeapon }),
  itemRule('plate', { armor: { defense_slots: [], resistance_slots: [], characteristic_limits: [] } }),
];

const row = (id: number, ruleCode: string, equipped: boolean, occupyHands?: number): InventoryItem => ({
  id,
  ruleCode,
  quantity: 1,
  equipped,
  occupyHands,
});

describe('CharacterHandsService', () => {
  it('оружие без спеки слотов занимает 1, доспех — 0', () => {
    expect(service.occupyHandsSpec(rules[0]?.spec as ItemSpec)).toEqual({ min: 1, max: 1 });
    expect(service.occupyHandsSpec(rules[4]?.spec as ItemSpec)).toBeNull();
    expect(service.occupyHandsLabel(rules[2]?.spec as ItemSpec)).toBe('1');
  });

  it('бонус удержания: 1→0, 2 и 3→+2, 4→+3', () => {
    expect(service.gripBonus(1)).toBe(0);
    expect(service.gripBonus(2)).toBe(2);
    expect(service.gripBonus(3)).toBe(2);
    expect(service.gripBonus(4)).toBe(3);
  });

  it('требование рук складывает соматические компоненты', () => {
    expect(service.getRequiredHands(undefined)).toBe(0);
    expect(service.getRequiredHands([{ type: 'resource', resource_code: 'action-points', amount: 4 }])).toBe(0);
    expect(service.getRequiredHands([{ type: 'somatic', note: 'касание' }])).toBe(0);
    expect(
      service.getRequiredHands([
        { type: 'somatic', occupy_hands: 1 },
        { type: 'somatic', occupy_hands: 1 },
      ]),
    ).toBe(2);
  });

  it('лук: покой 1, выстрел требует ещё одну руку', () => {
    const item = row(1, 'bow', true);
    const spec = rules[2]?.spec as ItemSpec;
    expect(service.restOccupy(item, spec)).toBe(1);
    expect(service.actionOccupy(item, spec, 1)).toBe(2);
  });

  it('occupyHandsForAttack берёт экипированный экземпляр и extra_hands профиля', () => {
    const staff = [row(1, 'staff', true, 2)];
    expect(service.occupyHandsForAttack(staff, 'staff', 'strike', 0, rules)).toBe(2);

    const bow = [row(1, 'bow', true)];
    expect(service.occupyHandsForAttack(bow, 'bow', 'strike', 0, rules)).toBe(1);
    expect(service.occupyHandsForAttack(bow, 'bow', 'shoot', 1, rules)).toBe(2);
  });

  it('второй двуручник не экипируется при двух руках', () => {
    const inventory = [row(1, 'great', true, 2), row(2, 'great', false)];
    expect(service.canSetEquipped(inventory, 2, true, rules)).toBe(false);
    expect(service.withSetEquipped(inventory, 2, true, rules)).toBe(inventory);
  });

  it('экип ставит occupyHands в минимум', () => {
    const inventory = [row(1, 'staff', false)];
    const next = service.withSetEquipped(inventory, 1, true, rules);
    expect(next[0]?.equipped).toBe(true);
    expect(next[0]?.occupyHands).toBe(1);
  });

  it('увеличивает занятость с минимума до двух рук', () => {
    const inventory = [row(1, 'staff', true, 1)];
    const next = service.withOccupyHands(inventory, 1, 2, rules);
    expect(next[0]?.occupyHands).toBe(2);
  });

  it('не даёт занять больше свободных слотов', () => {
    const inventory = [row(1, 'staff', true, 1), row(2, 'dagger', true, 1)];
    const next = service.withOccupyHands(inventory, 1, 2, rules);
    expect(next[0]?.occupyHands).toBe(1);
  });

  it('врождённые руки не дают ударов сверх свободных слотов', () => {
    const handRules: Rule[] = [
      itemRule('ruka', { innate: true, weapon: emptyWeapon }),
      itemRule('dagger', { weapon: emptyWeapon }),
    ];
    const free = [row(1, 'ruka', true)];
    free[0]!.quantity = 2;
    expect(service.attackInstanceCount(free[0]!, 'strike', free, handRules)).toBe(2);

    const withDagger = [row(1, 'ruka', true), row(2, 'dagger', true, 1)];
    withDagger[0]!.quantity = 2;
    expect(service.attackInstanceCount(withDagger[0]!, 'strike', withDagger, handRules)).toBe(1);
    expect(service.attackInstanceCount(withDagger[1]!, 'strike', withDagger, handRules)).toBe(1);
  });

  it('когти живут по одному на руку и не бьют занятой рукой', () => {
    const clawRules: Rule[] = [
      itemRule('claws', { innate: true, weapon: emptyWeapon }),
      itemRule('dagger', { weapon: emptyWeapon }),
      itemRule('great', { occupy_hands: { min: 2, max: 2 }, weapon: emptyWeapon }),
    ];
    const free = [row(1, 'claws', true)];
    free[0]!.quantity = 2;
    expect(service.attackInstanceCount(free[0]!, 'strike', free, clawRules)).toBe(2);

    const withDagger = [row(1, 'claws', true), row(2, 'dagger', true, 1)];
    withDagger[0]!.quantity = 2;
    expect(service.attackInstanceCount(withDagger[0]!, 'strike', withDagger, clawRules)).toBe(1);

    const bothHands = [row(1, 'claws', true), row(2, 'great', true, 2)];
    bothHands[0]!.quantity = 2;
    expect(service.attackInstanceCount(bothHands[0]!, 'strike', bothHands, clawRules)).toBe(0);
  });
});
