import { effect } from 'vue';
import { describe, expect, it } from 'vitest';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';

describe('GamePhpBattleContext.battleVersion', () => {
  it('остаётся реактивным для моста движения', () => {
    gamePhpBattleContext.clear();
    const seen: number[] = [];
    const runner = effect(() => {
      seen.push(gamePhpBattleContext.battleVersion);
    });

    gamePhpBattleContext.rememberBattle(5, 8);
    gamePhpBattleContext.rememberDebt(false, 9);
    runner.effect.stop();
    gamePhpBattleContext.clear();

    expect(seen).toEqual([1, 8, 9]);
  });
});
