import { afterEach, describe, expect, it } from 'vitest';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { IGameApi } from '@/modules/Roleplay/Game/Interface/IGameApi';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { registerGameApi } from '@/modules/Roleplay/Game/init';
import { endOfTurnDotsService } from '@/modules/Roleplay/Game/Service/Instance/endOfTurnDotsService';

import { mockGameApi } from '@/modules/Roleplay/Game/Mock/mockGameApi';

const burning: Rule = {
  id: null,
  code: 'burning',
  type: 'state',
  name: 'Горение',
  description: '',
  spaceId: 1,
  spec: {
    value_type: 'dimensional',
    aggregation: 'sum',
    effects: [],
    ticks: [
      {
        type: 'damage_over_time',
        damage: { kind: 'value' },
        damage_type_code: 'fire',
        periodicity: { kind: 'literal', value: 1, step: 'turn' },
      },
    ],
  },
  keywordIds: [],
  mechanics: [],
  createdAt: 1767225600,
};

const poisoning: Rule = {
  id: null,
  code: 'poisoning',
  type: 'state',
  name: 'Отравление',
  description: '',
  spaceId: 1,
  spec: {
    value_type: 'flag',
    aggregation: 'independent',
    effects: [],
    ticks: [
      {
        type: 'damage_over_time',
        damage: { kind: 'parameter', parameter: 'strength' },
        damage_type_code: 'poison-1',
        periodicity: { kind: 'literal', value: 2, step: 'turn' },
      },
    ],
  },
  keywordIds: [],
  mechanics: [],
  createdAt: 1767225600,
};

const accumulatedDamage: Rule = {
  id: null,
  code: 'accumulated-damage',
  type: 'state',
  name: 'Повреждения',
  description: '',
  spaceId: 1,
  spec: { value_type: 'dimensional', aggregation: 'sum', damage_remainder: true, effects: [] },
  keywordIds: [],
  mechanics: [],
  createdAt: 1767225600,
};

function versionOf(states: CharacterStateValue[]): CharacterVersion {
  return {
    name: 'Тест',
    shortDescription: null,
    fullDescription: null,
    spaceCode: 'x',
    rulesRevision: 1,
    raceRuleCode: null,
    characteristics: [],
    resources: [],
    abilities: [],
    points: { osSpent: 0, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: null },
    money: 0,
    ageYears: null,
    inventory: [],
    states,
    senses: [],
  };
}

function overlayOf(_states: CharacterStateValue[]): GameCombatOverlay {
  return {
    gameId: 1,
    entityKey: 'character:1',
    kind: 'character',
    updatedAt: 't',
  };
}

describe('applyEndOfTurnTicks', () => {
  afterEach(() => {
    registerGameApi(mockGameApi);
  });

  it('горение тикает каждый ход; яд period 2 на первом ходе только ждёт', async () => {
    const states: CharacterStateValue[] = [
      { stateRuleCode: 'burning', dimensionalValue: { base: 2, size: 0 } },
      {
        stateRuleCode: 'poisoning',
        sourceRuleCode: 'poison-scorpion',
        parameters: { strength: { base: 1, size: 0 }, decay: { kind: 'fixed', value: 1 } },
      },
      { stateRuleCode: 'accumulated-damage', dimensionalValue: { base: 3, size: 0 } },
    ];
    const api = {
      replaceCombatState: async (_g: number, _k: string, index: number, state: CharacterStateValue) => {
        states[index] = state;

        return overlayOf(states);
      },
      removeCombatState: async (_g: number, _k: string, index: number) => {
        states.splice(index, 1);

        return overlayOf(states);
      },
      addCombatState: async (_g: number, _k: string, state: CharacterStateValue) => {
        states.push(state);

        return overlayOf(states);
      },
      setCombatStateValue: async (_g: number, _k: string, index: number, value?: number) => {
        states[index] = { ...states[index], value };

        return overlayOf(states);
      },
    };
    registerGameApi(api as unknown as IGameApi);
    const chat: string[] = [];
    await endOfTurnDotsService.applyEndOfTurnTicks({
      version: versionOf(states),
      endurance: 99,
      rules: [burning, poisoning, accumulatedDamage],
      mechanics: [],
      gameId: 1,
      targetKey: 'character:1',
      targetName: 'Тест',
      chatId: 1,
      speaker: { kind: 'gm' },
      sendMessage: async (content: string) => {
        if (content) chat.push(content);

        return true;
      },
    });
    const burningState = states.find((state) => state.stateRuleCode === 'burning');
    const poisonState = states.find((state) => state.stateRuleCode === 'poisoning');
    const accumulated = states.find((state) => state.stateRuleCode === 'accumulated-damage');
    expect(burningState?.dimensionalValue).toEqual({ base: 2, size: 0 });
    expect(poisonState?.parameters?.period_left).toBe(1);
    expect(chat.some((line) => line.includes('получает'))).toBe(true);
    expect(chat.some((line) => line.includes('скорпиона'))).toBe(false);
    expect(accumulated?.dimensionalValue).toEqual({ base: 5, size: 0 });
  });

  it('тиковая проверка получает преимущество состояния из рабочей проекции', async () => {
    const wound: Rule = {
      id: null,
      code: 'wound',
      type: 'state',
      name: 'Рана',
      description: '',
      spaceId: 1,
      spec: {
        value_type: 'number',
        aggregation: 'independent',
        parameters: [{ code: 'clotting', type: 'int', default: 0 }],
        effects: [{ type: 'check_advantage', amount: 1, check_codes: ['check-blood-clotting'] }],
        ticks: [
          {
            type: 'parameter_check',
            check_code: 'check-blood-clotting',
            parameter: 'clotting',
            on_success: 'add_rating',
            clamp_max: 'value',
          },
        ],
      },
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
    };
    const clotting: Rule = {
      id: null,
      code: 'check-blood-clotting',
      type: 'check',
      name: 'Свёртывание',
      description: '',
      spaceId: 1,
      spec: {
        type: 'check',
        roll_pool: { dice_count: 1, die_faces: 6, size: 0 },
        difficulty_input: { kind: 'none' },
        allowed_modes: 'solo',
      },
      keywordIds: [],
      mechanics: [],
      createdAt: 1767225600,
    };
    const states: CharacterStateValue[] = [{ stateRuleCode: 'wound', value: 3, id: 1, parameters: { clotting: 1 } }];
    const payloads: unknown[][] = [];
    registerGameApi({
      replaceCombatState: async (_g: number, _k: string, index: number, state: CharacterStateValue) => {
        states[index] = state;

        return overlayOf(states);
      },
      removeCombatState: async () => overlayOf(states),
      addCombatState: async () => overlayOf(states),
      setCombatStateValue: async () => overlayOf(states),
    } as unknown as IGameApi);

    await endOfTurnDotsService.applyEndOfTurnTicks({
      version: versionOf(states),
      endurance: 99,
      rules: [wound, clotting],
      mechanics: [],
      gameId: 1,
      targetKey: 'character:1',
      targetName: 'Тест',
      chatId: 1,
      speaker: { kind: 'gm' },
      rng: () => 0.5,
      sendMessage: async (_content: string, sent?: unknown[]) => {
        if (sent) payloads.push(sent);

        return true;
      },
    });
    const advantages = payloads.flat().flatMap((entry) => {
      const attachment = entry as { payload?: { spec?: { advantages?: unknown[] } } };

      return attachment.payload?.spec?.advantages ?? [];
    });
    expect(advantages).toContainEqual({ source_code: 'wound', source_label: 'Состояние (Рана)', delta: 1 });
  });
});
