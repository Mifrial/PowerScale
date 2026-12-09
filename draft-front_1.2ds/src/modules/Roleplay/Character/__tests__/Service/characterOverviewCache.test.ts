import { describe, expect, it } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { CharacterOverviewService } from '@/modules/Roleplay/Character/Service/Overview/CharacterOverviewService';

function versionWith(overrides: Partial<CharacterVersion> = {}): CharacterVersion {
  return {
    name: 'Тест',
    shortDescription: null,
    fullDescription: null,
    spaceCode: 'razrabotka',
    rulesRevision: 1,
    raceRuleCode: null,
    characteristics: [],
    resources: [],
    abilities: [],
    points: { osSpent: 0, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: 0 },
    money: 0,
    ageYears: null,
    inventory: [],
    states: [],
    senses: [],
    ...overrides,
  };
}

function keyword(code: string): Keyword {
  return { id: 1, code, name: code, description: '', active: true };
}

describe('CharacterOverviewService: кэш обзоров', () => {
  it('повторный build с той же версией и правилами возвращает тот же объект', () => {
    const service = new CharacterOverviewService();
    const version = versionWith();
    const rules: Rule[] = [];

    const first = service.build(version, rules);

    expect(service.build(version, rules)).toBe(first);
  });

  it('sheetSummary кэшируется отдельно и тоже по версии', () => {
    const service = new CharacterOverviewService();
    const version = versionWith();
    const rules: Rule[] = [];

    const first = service.sheetSummary(version, rules);

    expect(service.sheetSummary(version, rules)).toBe(first);
    expect(service.build(version, rules)).not.toBe(first);
  });

  it('новая версия листа и другие правила пересобирают результат', () => {
    const service = new CharacterOverviewService();
    const version = versionWith();
    const rules: Rule[] = [];
    const first = service.build(version, rules);

    expect(service.build(versionWith(), rules)).not.toBe(first);
    expect(service.build(version, [])).not.toBe(first);
  });

  it('ключевые слова сравниваются по составу, а не по ссылке на массив', () => {
    const service = new CharacterOverviewService();
    const version = versionWith();
    const rules: Rule[] = [];

    const first = service.build(version, rules, [keyword('a')]);

    expect(service.build(version, rules, [keyword('a')])).toBe(first);
    expect(service.build(version, rules, [keyword('b')])).not.toBe(first);
  });
});
