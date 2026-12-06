import { describe, expect, it } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { Requirement } from '@/modules/Roleplay/Rule/Dto/Ability/Requirement';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { actionLaunchCatalogService } from '@/modules/Roleplay/Game/Service/Instance/actionLaunchCatalogService';

const stopped: CurrentSpeed = {
  horizontal: { stepsPerActionPoint: 0, direction: null },
  vertical: { stepsPerActionPoint: 0, direction: null },
};

function actionRule(code: string, requirements: Requirement[]): Rule {
  return {
    mechanics: [],
    id: null,
    code,
    type: 'ability',
    name: code,
    description: '',
    spaceId: 1,
    createdAt: 0,
    spec: {
      type: 'action',
      zones: { any: { kind: 'automatic' } },
      requirements: [{ level: 1, requirements }],
      grants: [],
      parent_ability_code: null,
      action_components: [],
    },
  };
}

function raceRule(
  code: string,
  type: 'race' | 'species',
  parentRaceCode: string | null,
  automaticCodes: string[],
): Rule {
  return {
    mechanics: [],
    id: null,
    code,
    type,
    name: code,
    description: '',
    spaceId: 1,
    createdAt: 0,
    spec: {
      parent_race_code: parentRaceCode,
      abilities: automaticCodes.map((abilityCode) => ({ ability_code: abilityCode, automatic: true })),
    } as Rule['spec'],
  };
}

function processRule(code: string): Rule {
  return {
    mechanics: [],
    id: null,
    code,
    type: 'ability',
    name: code,
    description: '',
    spaceId: 1,
    createdAt: 0,
    spec: {
      type: 'process',
      zones: {},
      requirements: [],
      grants: [],
      parent_ability_code: null,
      process: { start_step_code: 'partial', steps: [], transition: { mode: 'chain', max_shift: 1 } },
    } as Rule['spec'],
  };
}

function characterVersion(raceRuleCode: string | null): CharacterVersion {
  return {
    name: 'Тест',
    shortDescription: null,
    fullDescription: null,
    spaceCode: 'razrabotka',
    rulesRevision: 1,
    raceRuleCode,
    characteristics: [],
    resources: [],
    abilities: [],
    points: { osSpent: 0, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: 0 },
    money: 0,
    ageYears: null,
    inventory: [],
    states: [],
    senses: [],
  };
}

describe('ActionLaunchCatalogService', () => {
  it('скрывает действие, пока скорость не выполнена, и оставляет неизвестное требование', () => {
    const speedRule = actionRule('dash', [
      {
        type: 'current_speed',
        axis: 'horizontal',
        direction: 'front',
        min_steps_per_action_point: 1,
      },
    ]);
    const unknownRule = actionRule('wait-gate', [{ type: 'future_gate' } as unknown as Requirement]);
    const hidden = actionLaunchCatalogService.listOptions({
      rules: [speedRule, unknownRule],
      currentSpeed: stopped,
      actorVersion: null,
      woundOverlay: null,
    });

    expect(hidden.map((action) => action.code)).toEqual(['wait-gate']);

    const shown = actionLaunchCatalogService.listOptions({
      rules: [speedRule],
      currentSpeed: { ...stopped, horizontal: { stepsPerActionPoint: 1, direction: 'front' } },
      actorVersion: null,
      woundOverlay: null,
    });

    expect(shown.map((action) => action.code)).toEqual(['dash']);
  });

  it('показывает автоматический расовый процесс с пустыми зонами', () => {
    const rules = [
      raceRule('feador', 'species', null, ['elven-trance']),
      raceRule('teron', 'race', 'feador', []),
      processRule('elven-trance'),
    ];
    const options = actionLaunchCatalogService.listOptions({
      rules,
      currentSpeed: stopped,
      actorVersion: characterVersion('teron'),
      woundOverlay: null,
    });
    const trance = options.find((option) => option.code === 'elven-trance');

    expect(trance?.isProcess).toBe(true);
    expect(trance?.process?.start_step_code).toBe('partial');
  });

  it('не показывает расовый процесс персонажу без этой расы', () => {
    const options = actionLaunchCatalogService.listOptions({
      rules: [
        raceRule('feador', 'species', null, ['elven-trance']),
        raceRule('teron', 'race', 'feador', []),
        processRule('elven-trance'),
      ],
      currentSpeed: stopped,
      actorVersion: characterVersion(null),
      woundOverlay: null,
    });

    expect(options.some((option) => option.code === 'elven-trance')).toBe(false);
  });

  it('реакцию определяет узел reaction, а не признак или числовой id', () => {
    const base = actionRule('support', []);
    const support = {
      ...base,
      spec: {
        ...base.spec,
        reaction: { trigger: 'strike', window: 'before_defense', performer: 'third_party' },
      },
    } as Rule;
    const keywordOnly = { ...actionRule('eyes-card', []), keywordIds: [139] };
    const options = actionLaunchCatalogService.listOptions({
      rules: [support, keywordOnly],
      currentSpeed: stopped,
      actorVersion: null,
      woundOverlay: null,
    });

    expect(options.find((action) => action.code === 'support')?.isReaction).toBe(true);
    expect(options.find((action) => action.code === 'eyes-card')?.isReaction).toBe(false);
  });

  it('скрывает карточки движения в проверяемой сцене', () => {
    const base = actionRule('walk', []);
    const walk = {
      ...base,
      spec: {
        ...base.spec,
        operations: [
          {
            type: 'movement',
            allowedDirections: { horizontal: ['front'], vertical: [] },
            distance: { horizontal: { min: { type: 'steps', count: 1 }, max: { type: 'steps', count: 1 } } },
          },
        ],
      },
    } as unknown as Rule;
    const rest = actionRule('rest', []);
    const options = actionLaunchCatalogService.listOptions({
      rules: [walk, rest],
      currentSpeed: stopped,
      actorVersion: null,
      woundOverlay: null,
      hideMovement: true,
    });

    expect(options.map((action) => action.code)).toEqual(['rest']);
  });

  it('помечает сопутствующее действие, чтобы показать цену как цель', () => {
    const base = actionRule('dragon-blood', []);
    const rule = {
      ...base,
      spec: {
        ...base.spec,
        concomitant: true,
        action_components: [{ type: 'resource', resource_code: 'action-points', amount: 2 }],
      },
    } as unknown as Rule;
    const [option] = actionLaunchCatalogService.listOptions({
      rules: [rule],
      currentSpeed: stopped,
      actorVersion: null,
      woundOverlay: null,
    });

    expect(option?.isConcomitant).toBe(true);
  });
});
