import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { GameApi } from '@/modules/Roleplay/Game/Service/GameApi';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';

const strikeRow = {
  strikeId: 7,
  attackerKind: 'character',
  attackerId: 1,
  defenderKind: 'character',
  defenderId: 2,
  actionRuleCode: 'swing',
  itemInventoryId: 1,
  itemRuleCode: 'sword',
  profileType: 'strike',
  profileIndex: 0,
};

function gameRow(version: number, openStrike: unknown) {
  return {
    id: 1,
    name: 'Game',
    battle: {
      battleId: 9,
      version,
      sceneId: null,
      order: [],
      activeIndex: 0,
      round: 1,
      openStrike,
      pendingActionEffects: {},
      pendingSpellCast: null,
      marks: [],
    },
  };
}

describe('GameApi боевой контекст', () => {
  const runAction = vi.fn();
  let api: GameApi;

  beforeEach(() => {
    runAction.mockReset();
    gamePhpBattleContext.clear();
    api = new GameApi({ runAction } as unknown as Engine);
  });

  it('применяет openStrike и версию боя из getBattleSheets', async () => {
    gamePhpBattleContext.rememberBattle(9, 1);
    runAction.mockResolvedValue({
      success: true,
      data: {
        battleId: 9,
        battleVersion: 4,
        characters: [],
        npcs: [],
        sheets: [],
        openStrike: strikeRow,
      },
    });

    await api.getBattleSheets({ gameId: 1, battleId: 9 });

    expect(gamePhpBattleContext.battleVersion).toBe(4);
    expect(gamePhpBattleContext.openStrike?.strikeId).toBe(7);
  });

  it('не воскрешает закрытый удар запоздавшим боевым ответом', async () => {
    gamePhpBattleContext.rememberBattle(9, 5);
    gamePhpBattleContext.rememberOpenStrike(null);
    runAction.mockResolvedValue({
      success: true,
      data: {
        battleId: 9,
        battleVersion: 4,
        characters: [],
        npcs: [],
        sheets: [],
        openStrike: strikeRow,
      },
    });

    await api.getBattleSheets({ gameId: 1, battleId: 9 });

    expect(gamePhpBattleContext.battleVersion).toBe(5);
    expect(gamePhpBattleContext.openStrike).toBeNull();
  });

  it('применяет только последний ответ game.get', async () => {
    let resolveFirst!: (value: unknown) => void;
    let resolveSecond!: (value: unknown) => void;
    const first = new Promise((resolve) => {
      resolveFirst = resolve;
    });
    const second = new Promise((resolve) => {
      resolveSecond = resolve;
    });
    runAction
      .mockImplementationOnce(() => first)
      .mockImplementationOnce(() => second)
      .mockResolvedValue({ success: true, data: [] });

    const stale = api.getGame(1);
    const fresh = api.getGame(1);
    resolveSecond({ success: true, data: gameRow(6, null) });
    await fresh;
    resolveFirst({ success: true, data: gameRow(5, strikeRow) });
    await stale;

    expect(gamePhpBattleContext.battleVersion).toBe(6);
    expect(gamePhpBattleContext.openStrike).toBeNull();
  });
});
