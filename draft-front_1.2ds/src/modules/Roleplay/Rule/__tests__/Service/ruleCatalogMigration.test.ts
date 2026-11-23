import { describe, expect, it } from 'vitest';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { MockRuleCatalogMigrationService } from '@/modules/Roleplay/Rule/Mock/MockRuleCatalogMigrationService';
import { mockCombatAbilitySectionByCode } from '@/modules/Roleplay/Rule/Mock/mockCombatAbilitySectionByCode';

function rule(overrides: Partial<Rule>): Rule {
  return {
    id: overrides.id ?? null,
    code: overrides.code ?? 'rule',
    type: overrides.type ?? 'simple',
    name: overrides.name ?? 'Правило',
    description: '',
    spaceId: 1,
    mechanics: [],
    createdAt: 1767225600,
    ...overrides,
  };
}

describe('RuleCatalogMigrationService', () => {
  const ruleCatalogMigrationService = new MockRuleCatalogMigrationService();

  it('places species and race rules into the species section', () => {
    const migrated = ruleCatalogMigrationService.migrateRules(
      [
        rule({ id: null, code: 'elves', type: 'species', spec: { parent_race_code: null, abilities: [] } }),
        rule({
          id: null,
          code: 'forest-elves', // локальная абстрактная фикстура, не код каталога
          type: 'race',
          spec: { parent_race_code: 'elves', cost_os: 2, characteristics: [], abilities: [] },
        }),
      ],
      new Map(),
    );

    expect(migrated.map((entry) => entry.catalogSection)).toEqual(['species-elves', 'species-elves']);
  });

  it('uses explicit sections for checks and consumable crystals', () => {
    const migrated = ruleCatalogMigrationService.migrateRules(
      [rule({ type: 'check', code: 'check-initiative' }), rule({ type: 'item', keywordIds: [1, 2] })],
      new Map([
        [1, 'artifact'],
        [2, 'item-section-crystal'],
      ]),
    );

    expect(migrated.map((entry) => entry.catalogSection)).toEqual(['basic-checks', 'items-consumables-magic-crystals']);
  });

  it('distributes combat abilities into speed, accuracy, and power branches', () => {
    const migrated = ruleCatalogMigrationService.migrateRules(
      [
        rule({ code: 'bystryy-udar', type: 'ability' }),
        rule({ code: 'tochnyy-udar', type: 'ability' }),
        rule({ code: 'razmashistyy-udar', type: 'ability' }),
        rule({ code: 'stremitelnyy-udar', type: 'ability' }),
        rule({ code: 'seriya-udarov', type: 'ability' }),
        rule({ code: 'kombinatsiya-udarov', type: 'ability' }),
        rule({ code: 'sovmestnaya-ataka', type: 'ability' }),
        rule({ code: 'medicinskaya-pomoshch', type: 'ability', keywordIds: [9] }),
        rule({
          code: 'kogti_tochnost_v_gibkosti',
          type: 'ability',
          spec: {
            type: 'skill',
            zones: {},
            requirements: [
              { level: 1, requirements: [{ type: 'min_weapon_mastery', keyword_code: '', min_level: 1 }] },
            ],
            grants: [],
            parent_ability_code: null,
          },
        }),
      ],
      new Map([[9, 'medicine']]),
      mockCombatAbilitySectionByCode,
    );

    expect(migrated.map((entry) => entry.catalogSection)).toEqual([
      'abilities-acquired-melee-combat-speed',
      'abilities-acquired-melee-combat-accuracy',
      'abilities-acquired-melee-combat-power',
      'abilities-acquired-melee-combat-speed',
      'abilities-acquired-melee-combat-speed',
      'abilities-acquired-melee-combat-speed',
      'abilities-acquired-melee-combat-other',
      'abilities-acquired-medicine',
      'abilities-acquired-melee-weapon-skills',
    ]);
  });

  it('puts combat mastery and weapon ownership into their dedicated section', () => {
    const migrated = ruleCatalogMigrationService.migrateRules(
      [rule({ code: 'blizhniy-boy', type: 'ability' }), rule({ code: 'vladenie-oruzhiem', type: 'ability' })],
      new Map(),
      mockCombatAbilitySectionByCode,
    );

    expect(migrated.map((entry) => entry.catalogSection)).toEqual([
      'abilities-acquired-melee-mastery',
      'abilities-acquired-melee-mastery',
    ]);
  });

  it('puts the listed precision strikes into the precision section', () => {
    const precisionCodes = ['tochnyy-udar', 'napravlennyy-udar', 'udar-v-sochlenenie', 'smertelnyy-udar'];
    const migrated = ruleCatalogMigrationService.migrateRules(
      precisionCodes.map((code) => rule({ code, type: 'ability' })),
      new Map(),
      mockCombatAbilitySectionByCode,
    );

    expect(migrated.every((entry) => entry.catalogSection === 'abilities-acquired-melee-combat-accuracy')).toBe(true);
  });

  it('puts risk strikes into the risk section', () => {
    const migrated = ruleCatalogMigrationService.migrateRules(
      [rule({ code: 'riskovannyy-udar', type: 'ability' }), rule({ code: 'kriticheskiy-udar', type: 'ability' })],
      new Map(),
      mockCombatAbilitySectionByCode,
    );

    expect(migrated.every((entry) => entry.catalogSection === 'abilities-acquired-melee-combat-risk')).toBe(true);
  });

  it('places magic slice abilities into magic catalog sections', () => {
    const migrated = ruleCatalogMigrationService.migrateRules(
      [
        rule({
          code: 'discharge',
          type: 'ability',
          spec: {
            type: 'spell',
            zones: {},
            requirements: [],
            grants: [],
            parent_ability_code: null,
            action_components: [],
            spell: { power: { base: 3, size: 0 }, control: { base: 3, size: 0 }, duration: { type: 'instant' } },
          },
          keywordIds: [1],
        }),
        rule({
          code: 'becoming-arcanist',
          type: 'ability',
          spec: { type: 'skill', zones: {}, requirements: [], grants: [], parent_ability_code: null },
          keywordIds: [2],
        }),
        rule({
          code: 'magic-core-capacity',
          type: 'ability',
          spec: { type: 'trait', zones: {}, requirements: [], grants: [], parent_ability_code: null },
        }),
        rule({ code: 'magic-power', type: 'characteristic' }),
        rule({ code: 'arcane', type: 'damage_type' }),
        rule({ code: 'shock', type: 'state' }),
        rule({ code: 'spirituality', type: 'characteristic' }),
        rule({ code: 'arcanist', type: 'magic_path' }),
        rule({ code: 'spell-sustaining', type: 'simple' }),
      ],
      new Map([
        [1, 'electromancy'],
        [2, 'magic-path'],
      ]),
    );

    expect(migrated.map((entry) => entry.catalogSection)).toEqual([
      'abilities-acquired-magic-spells-electromancy',
      'abilities-acquired-magic-paths-arcanist',
      'abilities-acquired-magic-sources-core',
      'magic-rules-characteristics',
      'magic-rules-damage-types',
      'magic-rules-states',
      'magic-rules-characteristics',
      'magic-rules-paths',
      'magic-rules-casting',
    ]);
  });

  it('places sources and senses into dedicated basic-rules sections', () => {
    const migrated = ruleCatalogMigrationService.migrateRules(
      [rule({ code: 'armor', type: 'source' }), rule({ code: 'sense-hearing', type: 'sense' })],
      new Map(),
    );

    expect(migrated.map((entry) => entry.catalogSection)).toEqual(['basic-sources', 'basic-senses']);
  });

  it('places innate characteristic traits and common-traits surcharge', () => {
    const migrated = ruleCatalogMigrationService.migrateRules(
      [
        rule({
          code: 'innate-strength',
          type: 'ability',
          spec: { type: 'trait', zones: {}, requirements: [], grants: [], parent_ability_code: null },
          keywordIds: [3, 4],
        }),
        rule({ code: 'common-traits-surcharge', type: 'simple' }),
      ],
      new Map([
        [3, 'innate'],
        [4, 'characteristic'],
      ]),
    );

    expect(migrated.map((entry) => entry.catalogSection)).toEqual([
      'abilities-innate-characteristics',
      'abilities-innate-common',
    ]);
  });
});
