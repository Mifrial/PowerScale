import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { IGameApi } from '@/modules/Roleplay/Game/Interface/IGameApi';
import type { GameLifecycleCommand } from '@/modules/Roleplay/Game/Dto/GameLifecycleCommand';
import type { GameLifecycleResult } from '@/modules/Roleplay/Game/Dto/GameLifecycleResult';
import { gameInitiativeLaunchService } from '@/modules/Roleplay/Game/Service/Instance/gameInitiativeLaunchService';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';

function api(overrides: Partial<IGameApi>): IGameApi {
  return overrides as unknown as IGameApi;
}

function lifecycleResult(): GameLifecycleResult {
  return {
    kind: 'transition',
    commandId: 'test-command',
    status: 'created',
    snapshot: { gameId: 3, session: null, battle: null },
    transition: {
      type: 'session_created',
      sessionId: 'session-1',
      battleId: null,
      endedBattleId: null,
      cleanup: null,
    },
  };
}

describe('gameInitiativeLaunchService', () => {
  beforeEach(() => {
    gamePhpBattleContext.battleId = null;
    gamePhpBattleContext.battleVersion = 1;
    gamePhpBattleContext.lastOrder = null;
  });

  it('не бросает, если бой уже открыт', async () => {
    gamePhpBattleContext.rememberBattle(9, 1);
    await expect(
      gameInitiativeLaunchService.launch(
        api({}),
        1,
        true,
        [{ type: 'character', id: 1, method: 'characteristic' }],
        new Map(),
      ),
    ).rejects.toThrow('Бой уже открыт');
  });

  it('стартует сессию только если её нет, затем бой с порядком', async () => {
    const startGameSession = vi.fn(async (_command: GameLifecycleCommand): Promise<GameLifecycleResult> =>
      lifecycleResult(),
    );
    const startGameBattle = vi.fn(async (_command: GameLifecycleCommand): Promise<GameLifecycleResult> => {
      gamePhpBattleContext.rememberBattle(4, 2);
      gamePhpBattleContext.rememberOrder([
        { type: 'character', id: 10, difficulty: null, roll: { base: 5, size: 0 }, success: true, rating: 5 },
      ]);

      return lifecycleResult();
    });
    const rollInitiative = vi.fn();

    const launched = await gameInitiativeLaunchService.launch(
      api({ startGameSession, startGameBattle, rollInitiative }),
      3,
      false,
      [{ type: 'character', id: 10, method: 'characteristic' }],
      new Map([['character:10', 'Герой']]),
    );

    expect(startGameSession).toHaveBeenCalledOnce();
    expect(startGameBattle).toHaveBeenCalledOnce();
    expect(startGameBattle.mock.calls[0]?.[0]).toMatchObject({
      rolls: [{ type: 'character', id: 10, method: 'characteristic' }],
    });
    expect(rollInitiative).not.toHaveBeenCalled();
    expect(launched.scale.participants[0]?.name).toBe('Герой');
    expect(launched.orderMessage).toContain('Герой');
  });

  it('привязывает бой к сцене, если она передана', async () => {
    const startGameBattle = vi.fn(async (_command: GameLifecycleCommand): Promise<GameLifecycleResult> => {
      gamePhpBattleContext.rememberBattle(7, 1);
      gamePhpBattleContext.rememberOrder([
        { type: 'character', id: 10, difficulty: null, roll: { base: 5, size: 0 }, success: true, rating: 5 },
      ]);

      return lifecycleResult();
    });

    await gameInitiativeLaunchService.launch(
      api({ startGameBattle }),
      3,
      true,
      [{ type: 'character', id: 10, method: 'characteristic' }],
      new Map([['character:10', 'Герой']]),
      42,
    );

    expect(startGameBattle.mock.calls[0]?.[0]).toMatchObject({ sceneId: 42 });
  });

  it('берёт имя из записи порядка, если сервер его прислал', () => {
    const participants = gameInitiativeLaunchService.participantsOf(
      [
        { type: 'npc', id: 8, name: 'Стражник', difficulty: null, roll: null, success: null, rating: null },
        { type: 'character', id: 10, difficulty: null, roll: null, success: null, rating: null },
      ],
      new Map(),
    );

    expect(participants.map((participant) => participant.name)).toEqual(['Стражник', 'character:10']);
  });

  it('не передаёт сцену, если её нет', async () => {
    const startGameBattle = vi.fn(async (_command: GameLifecycleCommand): Promise<GameLifecycleResult> => {
      gamePhpBattleContext.rememberBattle(7, 1);
      gamePhpBattleContext.rememberOrder([
        { type: 'character', id: 10, difficulty: null, roll: { base: 5, size: 0 }, success: true, rating: 5 },
      ]);

      return lifecycleResult();
    });

    await gameInitiativeLaunchService.launch(
      api({ startGameBattle }),
      3,
      true,
      [{ type: 'character', id: 10, method: 'characteristic' }],
      new Map([['character:10', 'Герой']]),
    );

    expect(startGameBattle.mock.calls[0]?.[0]).not.toHaveProperty('sceneId');
  });
});
