import { describe, expect, it, vi } from 'vitest';
import type { GameBattleSheets } from '@/modules/Roleplay/Game/Dto/GameBattleSheets';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import type { IGameApi } from '@/modules/Roleplay/Game/Interface/IGameApi';
import { GameCombatRefreshService } from '@/modules/Roleplay/Game/Service/GameCombatRefreshService';

const detail = { game: { id: 1 } } as unknown as GameDetail;
const sheets: GameBattleSheets = { battleId: 2, characters: [], npcs: [], sheets: [] };

describe('GameCombatRefreshService', () => {
  it('запрашивает карточку и листы параллельно', async () => {
    const service = new GameCombatRefreshService();
    const calls: string[] = [];
    let resolveGame: (value: GameDetail) => void = () => undefined;
    const getGame = vi.fn(
      () =>
        new Promise<GameDetail>((resolve) => {
          calls.push('game');
          resolveGame = resolve;
        }),
    );
    const getBattleSheets = vi.fn(async () => {
      calls.push('sheets');

      return sheets;
    });
    const api = { getGame, getBattleSheets } as unknown as IGameApi;

    const pending = service.refreshAfterSpellCast(1, 2, api);

    // Оба запроса стартуют до первого await — иначе второй ждал бы первый.
    expect(calls).toEqual(['game', 'sheets']);

    resolveGame(detail);
    await expect(pending).resolves.toEqual({ detail, sheets });
  });

  it('без боя листы не запрашивает', async () => {
    const service = new GameCombatRefreshService();
    const getGame = vi.fn(async () => detail);
    const getBattleSheets = vi.fn(async () => sheets);
    const api = { getGame, getBattleSheets } as unknown as IGameApi;

    const result = await service.refreshAfterSpellCast(1, null, api);

    expect(getBattleSheets).not.toHaveBeenCalled();
    expect(result).toEqual({ detail, sheets: null });
  });
});
