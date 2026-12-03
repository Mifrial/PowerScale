import { describe, expect, it } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { HitResolution } from '@/modules/Roleplay/Rule/Dto/Ability/HitResolution';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { SpellTargeting } from '@/modules/Roleplay/Rule/Enum/SpellTargeting';
import { SpellTargetAvailabilityService } from '@/modules/Roleplay/Game/Service/SpellTargetAvailabilityService';

const service = new SpellTargetAvailabilityService();

function spellRule(code: string, targeting: SpellTargeting | null, hit?: HitResolution): Rule {
  return {
    mechanics: [],
    id: null,
    code,
    type: 'ability',
    name: code,
    description: '',
    spaceId: 1,
    spec: {
      type: 'spell',
      zones: {},
      requirements: [],
      grants: [],
      action_components: [],
      parent_ability_code: null,
      ...(hit === undefined ? {} : { hit_resolution: hit }),
      spell: {
        power: { base: 3, size: 0 },
        control: { base: 3, size: 0 },
        duration: { type: 'instant' },
        ...(targeting === null ? {} : { targeting }),
      },
    },
    createdAt: 1,
  };
}

function version(ruleCodes: string[], inventory: unknown[] = []): CharacterVersion {
  return {
    abilities: ruleCodes.map((ruleCode) => ({ ruleCode, level: 1 })),
    inventory,
  } as unknown as CharacterVersion;
}

describe('SpellTargetAvailabilityService', () => {
  it('определяет тип цели заклинания', () => {
    expect(service.targetKindOf(spellRule('self-spell', 'self'))).toBe('self');
    expect(service.targetKindOf(spellRule('bolt', 'entity'))).toBe('entity');
    expect(service.targetKindOf(spellRule('breath', 'area'))).toBe('entity');
    expect(service.targetKindOf(spellRule('touch', null, { type: 'attack' }))).toBe('entity');
    expect(service.targetKindOf(spellRule('auto', null, { type: 'auto', rating: 1 }))).toBe('entity');
    expect(service.targetKindOf(spellRule('none', null))).toBeNull();
    expect(service.targetKindOf(null)).toBeNull();
  });

  it('находит заклинание на себя', () => {
    const rules = [spellRule('self-spell', 'self')];

    expect(service.hasSpellForTarget(version(['self-spell']), rules, 'self')).toBe(true);
    expect(service.hasSpellForTarget(version(['self-spell']), rules, 'entity')).toBe(false);
  });

  it('находит заклинание на другую фигуру', () => {
    const rules = [spellRule('bolt', 'entity')];

    expect(service.hasSpellForTarget(version(['bolt']), rules, 'entity')).toBe(true);
    expect(service.hasSpellForTarget(version(['bolt']), rules, 'self')).toBe(false);
  });

  it('без targeting считает auto-попадание заклинанием по цели', () => {
    const rules = [spellRule('auto', null, { type: 'auto', rating: 1 })];

    expect(service.hasSpellForTarget(version(['auto']), rules, 'entity')).toBe(true);
  });

  it('без targeting и без попадания не считает заклинание целевым', () => {
    const rules = [spellRule('none', null)];

    expect(service.hasSpellForTarget(version(['none']), rules, 'entity')).toBe(false);
    expect(service.hasSpellForTarget(version(['none']), rules, 'self')).toBe(false);
  });

  it('касание требует выбранной цели', () => {
    const rules = [spellRule('touch', null, { type: 'attack' })];

    expect(service.hasSpellForTarget(version(['touch']), rules, 'entity')).toBe(true);
  });

  it('учитывает заклинания, записанные в предметах', () => {
    const rules = [spellRule('recorded', 'entity')];
    const items = [{ id: 4, ruleCode: 'focus', quantity: 1, payload: { recorded_spells: [{ ruleCode: 'recorded' }] } }];

    expect(service.hasSpellForTarget(version([], items), rules, 'entity')).toBe(true);
  });

  it('без версии не находит ничего', () => {
    expect(service.hasSpellForTarget(null, [spellRule('bolt', 'entity')], 'entity')).toBe(false);
  });
});
