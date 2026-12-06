import { describe, expect, it } from 'vitest';
import type { GameActiveTurn } from '@/modules/Roleplay/Game/Dto/GameActiveTurn';
import { GameTurnFocusGuard } from '@/modules/Roleplay/Game/Service/GameTurnFocusGuard';

function turn(overrides: Partial<GameActiveTurn> = {}): GameActiveTurn {
  return { key: 'character:5', battleId: 12, round: 1, activeIndex: 0, ...overrides };
}

describe('GameTurnFocusGuard', () => {
  const guard = new GameTurnFocusGuard();

  it('строит подпись хода по бою, раунду, индексу и ключу', () => {
    expect(guard.turnSignature(turn(), 3)).toBe('12|1|0|character:5');
  });

  it('без боя подставляет игру: mock не зависит от battleId', () => {
    expect(guard.turnSignature(turn({ battleId: null }), 3)).toBe('3|1|0|character:5');
  });

  it('без хода подписи нет', () => {
    expect(guard.turnSignature(null, 3)).toBeNull();
    expect(guard.focusSignature(null, 3, 7)).toBeNull();
  });

  it('без загруженной сцены фокус не строится', () => {
    expect(guard.focusSignature(turn(), 3, null)).toBeNull();
  });

  it('фокус различается сценой, а подпись хода — нет', () => {
    expect(guard.focusSignature(turn(), 3, 7)).toBe('12|1|0|character:5|7');
    expect(guard.focusSignature(turn(), 3, 8)).not.toBe(guard.focusSignature(turn(), 3, 7));
    expect(guard.turnSignature(turn(), 3)).toBe(guard.turnSignature({ ...turn() }, 3));
  });

  it('тот же ход и сцена — не ново, отсутствие хода фокуса не требует', () => {
    expect(guard.isNew('12|1|0|character:5|7', '12|1|0|character:5|7')).toBe(false);
    expect(guard.isNew('12|1|0|character:5|7', '12|1|1|character:6|7')).toBe(true);
    expect(guard.isNew('12|1|0|character:5|7', null)).toBe(false);
  });

  it('смена раунда при том же участнике — новый ход', () => {
    const first = guard.focusSignature(turn({ round: 1 }), 3, 7);
    const nextRound = guard.focusSignature(turn({ round: 2 }), 3, 7);

    expect(guard.isNew(first, nextRound)).toBe(true);
  });

  it('смена сцены при том же ходе — ровно одна новая попытка', () => {
    const first = guard.focusSignature(turn(), 3, 7);
    const nextScene = guard.focusSignature(turn(), 3, 8);

    expect(guard.isNew(first, nextScene)).toBe(true);
    expect(guard.isNew(nextScene, guard.focusSignature(turn(), 3, 8))).toBe(false);
  });
});
