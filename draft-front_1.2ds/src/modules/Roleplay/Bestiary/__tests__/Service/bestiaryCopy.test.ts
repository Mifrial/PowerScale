import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { BestiaryApi } from '@/modules/Roleplay/Bestiary/Service/BestiaryApi';
import { mockBestiaryApi, resetMockBestiaryApi } from '@/modules/Roleplay/Bestiary/Mock/mockBestiaryApi';
import { mockLogin } from '@/modules/Core/Auth/Mock/mockAuth';
import { bestiaryCopyAction } from '@/modules/Roleplay/Bestiary/Utils/bestiaryCopyAction';

beforeEach(async () => {
  await mockLogin('ivan_p', 'test');
  resetMockBestiaryApi();
});

describe('bestiary.copyTo', () => {
  it('транспорт отправляет тело и разбирает conflicts', async () => {
    const runAction = vi.fn().mockResolvedValue({
      success: true,
      data: {
        creature: null,
        conflicts: [{ code: 'RULE_GONE', message: 'Ability was removed', path: 'abilities[0].code' }],
        choices: { abilities: [] },
      },
    });
    const api = new BestiaryApi({ runAction } as unknown as Engine);

    const result = await api.copyTo({ creatureId: 1, targetScope: 'game', gameId: 7 });

    expect(runAction).toHaveBeenCalledWith(
      'bestiary.copyTo',
      { creatureId: 1, targetScope: 'game', gameId: 7 },
      undefined,
    );
    expect(result.creature).toBeNull();
    expect(result.conflicts[0]?.path).toBe('abilities[0].code');
    expect(result.choices).toEqual({ abilities: [] });
  });

  it('мок: конфликт блокирует создание, повтор с choices создаёт копию', async () => {
    const created = await mockBestiaryApi.create({
      name: 'Проблемный',
      scope: 'personal',
      choices: { mockConflict: true, raceCode: 'wolf' },
      spaceId: 3,
      revision: 2,
    });

    const conflict = await mockBestiaryApi.copyTo({ creatureId: created.id, targetScope: 'personal' });
    expect(bestiaryCopyAction(conflict.conflicts)).toBe('retry');
    expect(conflict.creature).toBeNull();
    expect(conflict.conflicts[0]?.code).toBe('MOCK_RULE_GONE');

    const fixed = await mockBestiaryApi.copyTo({
      creatureId: created.id,
      targetScope: 'personal',
      choices: conflict.choices,
    });
    expect(bestiaryCopyAction(fixed.conflicts)).toBe('create');
    expect(fixed.creature?.sourceCreatureId).toBe(created.id);
    expect((await mockBestiaryApi.get(created.id)).id).toBe(created.id);
  });

  it('мок: перенос в игру подставляет метки игры', async () => {
    const result = await mockBestiaryApi.copyTo({
      creatureId: 1,
      targetScope: 'game',
      gameId: 4,
    });

    expect(result.conflicts).toEqual([]);
    expect(result.creature?.scope).toBe('game');
    expect(result.creature?.gameId).toBe(4);
    expect(result.creature?.version.spaceId).toBe(2);
  });
});
