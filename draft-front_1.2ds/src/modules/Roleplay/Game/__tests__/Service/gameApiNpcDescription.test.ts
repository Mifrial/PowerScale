import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import type { UpdateNpcData } from '@/modules/Roleplay/Game/Dto/UpdateNpcData';
import { GameApi } from '@/modules/Roleplay/Game/Service/GameApi';

function oldVersion(): CharacterVersion {
  return {
    name: 'Старый НПС',
    shortDescription: 'Старое краткое',
    fullDescription: 'Старое полное',
    spaceCode: 'fairy',
    rulesRevision: 1,
    raceRuleCode: null,
    characteristics: [],
    resources: [],
    abilities: [],
    points: { osSpent: 0, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: null },
    money: 0,
    ageYears: null,
    inventory: [],
    states: [],
    senses: [],
  };
}

function editorBuild(): CharacterBuild {
  return {
    name: 'НПС редактора',
    shortDescription: 'Краткое редактора',
    fullDescription: 'Полное редактора',
    spaceId: 1,
    spaceCode: 'fairy',
    rulesRevision: 1,
    raceRuleCode: null,
    characteristicPurchases: [],
    abilities: [],
    resources: [],
    inventory: [],
    states: [],
    money: 0,
    ageYears: null,
    olTotal: 0,
  };
}

function updateData(patch: Partial<UpdateNpcData> = {}): UpdateNpcData {
  return {
    gameId: 1,
    expectedNpcActualVersion: 1,
    name: 'НПС',
    shortDescription: 'Новое краткое',
    fullDescription: 'Новое полное',
    tags: [],
    visibility: [{ audience: 'all', sections: [] }],
    version: oldVersion(),
    ...patch,
  };
}

describe('GameApi.updateNpc: описания НПС', () => {
  const runAction = vi.fn();
  let api: GameApi;

  beforeEach(() => {
    runAction.mockReset();
    runAction.mockResolvedValue({
      success: true,
      data: {
        npcId: 1,
        gameId: 1,
        name: 'НПС',
        version: { choices: {}, sheet: {} },
        actualVersion: 2,
        visibility: {},
      },
    });
    api = new GameApi({ runAction } as unknown as Engine);
  });

  async function sentChoices(data: UpdateNpcData): Promise<Record<string, unknown>> {
    await api.updateNpc(1, data);

    expect(runAction.mock.calls[0]?.[0]).toBe('game.updateNpc');

    return (runAction.mock.calls[0]?.[1] as { choices: Record<string, unknown> }).choices;
  }

  it('отправляет описания из попапа внутри choices, а не из старой версии', async () => {
    const choices = await sentChoices(updateData());

    expect(choices.shortDescription).toBe('Новое краткое');
    expect(choices.fullDescription).toBe('Новое полное');
  });

  it('пустые описания попапа уходят пустыми строками', async () => {
    const choices = await sentChoices(updateData({ shortDescription: null, fullDescription: null }));

    expect(choices.shortDescription).toBe('');
    expect(choices.fullDescription).toBe('');
  });

  it('при явных choices редактора описания берутся из них', async () => {
    const choices = await sentChoices(updateData({ choices: editorBuild() }));

    expect(choices.shortDescription).toBe('Краткое редактора');
    expect(choices.fullDescription).toBe('Полное редактора');
  });
});
