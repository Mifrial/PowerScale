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

describe('GamePhpBattleContext.sceneId', () => {
  it('реактивен и не затирается без аргумента', () => {
    gamePhpBattleContext.clear();
    const seen: (number | null)[] = [];
    const runner = effect(() => {
      seen.push(gamePhpBattleContext.sceneId);
    });

    gamePhpBattleContext.rememberBattle(5, 8, 12);
    gamePhpBattleContext.rememberBattle(5, 9);
    gamePhpBattleContext.rememberBattle(6, 10, null);
    runner.effect.stop();
    gamePhpBattleContext.clear();

    expect(seen).toEqual([null, 12, null]);
  });
});

describe('GamePhpBattleContext версия боя', () => {
  it('не откатывается запоздавшим ответом', () => {
    gamePhpBattleContext.clear();
    gamePhpBattleContext.rememberBattle(5, 8);
    gamePhpBattleContext.rememberBattle(5, 7);

    expect(gamePhpBattleContext.battleVersion).toBe(8);
    gamePhpBattleContext.clear();
  });

  it('не воскрешает закрытый удар старой версией', () => {
    gamePhpBattleContext.clear();
    gamePhpBattleContext.rememberBattle(5, 8);
    gamePhpBattleContext.rememberOpenStrike(null);

    gamePhpBattleContext.rememberOpenStrike(
      {
        strikeId: 3,
        attackerKind: 'character',
        attackerId: 1,
        defenderKind: 'character',
        defenderId: 2,
        actionRuleCode: 'swing',
        itemInventoryId: 1,
        itemRuleCode: 'sword',
        profileType: 'strike',
        profileIndex: 0,
      },
      7,
    );

    expect(gamePhpBattleContext.openStrike).toBeNull();
    gamePhpBattleContext.clear();
  });
});
