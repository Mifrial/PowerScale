import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { GameApi } from '@/modules/Roleplay/Game/Service/GameApi';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';

describe('GameApi: старт боя со сценой', () => {
  const runAction = vi.fn();
  let api: GameApi;

  beforeEach(() => {
    runAction.mockReset();
    gamePhpBattleContext.clear();
    api = new GameApi({ runAction } as unknown as Engine);
    runAction.mockResolvedValue({
      data: { battleId: 5, version: 2, ended: false, order: [] },
    });
  });

  it('передаёт sceneId в game.startBattle', async () => {
    await api.startGameBattle({
      commandId: 'battle-1',
      commandType: 'startBattle',
      gameId: 3,
      sessionId: 'php',
      battleId: null,
      expectedSessionStateVersion: 1,
      payload: {},
      participants: [{ type: 'character', id: 10 }],
      sceneId: 42,
    });

    expect(runAction.mock.calls[0]?.[0]).toBe('game.startBattle');
    expect(runAction.mock.calls[0]?.[1]).toMatchObject({
      gameId: 3,
      participants: [{ type: 'character', id: 10 }],
      sceneId: 42,
    });
  });

  it('не отправляет sceneId без сцены', async () => {
    await api.startGameBattle({
      commandId: 'battle-2',
      commandType: 'startBattle',
      gameId: 3,
      sessionId: 'php',
      battleId: null,
      expectedSessionStateVersion: 1,
      payload: {},
      participants: [{ type: 'character', id: 10 }],
    });

    expect(runAction.mock.calls[0]?.[1]).not.toHaveProperty('sceneId');
  });

  it('запоминает сцену боя из команды', async () => {
    await api.startGameBattle({
      commandId: 'battle-3',
      commandType: 'startBattle',
      gameId: 3,
      sessionId: 'php',
      battleId: null,
      expectedSessionStateVersion: 1,
      payload: {},
      participants: [{ type: 'character', id: 10 }],
      sceneId: 42,
    });

    expect(gamePhpBattleContext.sceneId).toBe(42);
  });

  it('новый бой без сцены не наследует сцену прошлого боя', async () => {
    gamePhpBattleContext.rememberBattle(1, 1, 42);

    await api.startGameBattle({
      commandId: 'battle-4',
      commandType: 'startBattle',
      gameId: 3,
      sessionId: 'php',
      battleId: null,
      expectedSessionStateVersion: 1,
      payload: {},
      participants: [{ type: 'character', id: 10 }],
    });

    expect(gamePhpBattleContext.sceneId).toBeNull();
  });
});
