import type { GameBattleSheets } from '@/modules/Roleplay/Game/Dto/GameBattleSheets';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import type { IGameApi } from '@/modules/Roleplay/Game/Interface/IGameApi';
import { getGameApi } from '@/modules/Roleplay/Game/init';

/** Обновление карточки игры и боевых листов после завершения заклинания. */
export class GameCombatRefreshService {
  /** Возвращает свежие данные; вызывающий сам применяет их к стору и локальным ref. */
  async refreshAfterSpellCast(
    gameId: number,
    battleId: number | null,
    api: IGameApi = getGameApi(),
  ): Promise<{ detail: GameDetail | null; sheets: GameBattleSheets | null }> {
    if (battleId === null) {
      return { detail: await this.refreshGameCard(gameId, api), sheets: null };
    }

    // Карточка и листы независимы: два запроса экономят один round-trip.
    const [detail, sheets] = await Promise.all([
      this.refreshGameCard(gameId, api),
      api.getBattleSheets({ gameId, battleId }),
    ]);

    return { detail, sheets };
  }

  async refreshGameCard(gameId: number, api: IGameApi = getGameApi()): Promise<GameDetail | null> {
    try {
      return await api.getGame(gameId);
    } catch {
      return null;
    }
  }
}
