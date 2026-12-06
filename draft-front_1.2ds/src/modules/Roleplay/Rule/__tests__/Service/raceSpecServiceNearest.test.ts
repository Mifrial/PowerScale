import { describe, expect, it } from 'vitest';
import { raceSpecService } from '@/modules/Roleplay/Rule/Service/Instance/raceSpecService';
import type { RaceAbilityRef } from '@/modules/Roleplay/Rule/Dto/Race/RaceAbilityRef';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

const dim = (base: number, size = 0) => ({ base, size });

function node(code: string, type: 'race' | 'species', parent: string | null, abilities: RaceAbilityRef[]): Rule {
  return {
    id: null,
    code,
    type,
    name: code,
    description: '',
    spaceId: 1,
    keywordIds: [],
    mechanics: [],
    createdAt: 0,
    spec: { parent_race_code: parent, abilities } as Rule['spec'],
  };
}

function tree(): Map<string, Rule> {
  const rules: Rule[] = [
    node('draconids', 'species', null, [{ ability_code: 'dragon-blood', automatic: true, parameters: { x: dim(1) } }]),
    node('groghaar', 'species', 'draconids', [
      { ability_code: 'fire-breath', automatic: true },
      { ability_code: 'natural-wings', automatic: false },
    ]),
    node('groghaar-arghat', 'race', 'groghaar', [
      { ability_code: 'dragon-blood', automatic: true, parameters: { x: dim(2) } },
      { ability_code: 'natural-wings', automatic: false },
      { ability_code: 'magic-core-capacity', automatic: true, parameters: { x: dim(3) } },
      { ability_code: 'magic-core-capacity', automatic: false, parameters: { x: dim(4, 1) } },
    ]),
  ];

  return new Map(rules.map((rule) => [rule.code, rule]));
}

describe('RaceSpecService.nearestAbilities', () => {
  it('раса побеждает вид: dragon-blood один, x=2', () => {
    const automatic = raceSpecService.nearestAbilities('groghaar-arghat', tree(), true);
    const blood = automatic.filter((ref) => ref.ability_code === 'dragon-blood');

    expect(blood).toHaveLength(1);
    expect(blood[0]?.parameters).toEqual({ x: dim(2) });
    expect(blood[0]?.fromName).toBeNull();
  });

  it('наследует покупки вида и сохраняет свою', () => {
    const purchases = raceSpecService.nearestAbilities('groghaar-arghat', tree(), false);

    expect(purchases.map((ref) => ref.ability_code).sort()).toEqual(['magic-core-capacity', 'natural-wings']);
    expect(purchases.find((ref) => ref.ability_code === 'natural-wings')?.fromName).toBeNull();
  });

  it('поднимает покупку ближнего вида, если у расы своей нет', () => {
    const rules = tree();
    rules.set(
      'groghaar-darhat',
      node('groghaar-darhat', 'race', 'groghaar', [
        { ability_code: 'magic-core-capacity', automatic: false, parameters: { x: dim(3, 1) } },
      ]),
    );

    const purchases = raceSpecService.nearestAbilities('groghaar-darhat', rules, false);

    expect(purchases.find((ref) => ref.ability_code === 'natural-wings')?.fromName).toBe('groghaar');
  });
});

describe('RaceSpecService.purchaseRaisesCap', () => {
  const automatic = { ability_code: 'magic-core-capacity', automatic: true, parameters: { x: dim(3) } };
  const upgrade = { ability_code: 'magic-core-capacity', automatic: false, parameters: { x: dim(4, 1) } };
  const same = { ability_code: 'natural-horns', automatic: false };
  const free = { ability_code: 'natural-horns', automatic: true };

  it('докупка ядра 3 → 4↑ нужна', () => {
    expect(raceSpecService.purchaseRaisesCap(upgrade, automatic)).toBe(true);
  });

  it('покупка уже бесплатной черты без потолка не нужна', () => {
    expect(raceSpecService.purchaseRaisesCap(same, free)).toBe(false);
  });
});
