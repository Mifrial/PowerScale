import { describe, expect, it } from 'vitest';
import { dotTickMathService } from '@/modules/Roleplay/Game/Service/Instance/dotTickMathService';

describe('dotTickMath', () => {
  it('period turn: 1 тикает сразу, 2 пропускает первый ход', () => {
    expect(dotTickMathService.turnPeriod({ kind: 'literal', value: 1, step: 'turn' })).toBe(1);
    expect(dotTickMathService.turnPeriod({ kind: 'literal', value: 2, step: 'hour' })).toBeNull();
    expect(dotTickMathService.nextDotTurnsLeft(undefined, 1)).toEqual({ fire: true, left: 1 });
    expect(dotTickMathService.nextDotTurnsLeft(undefined, 2)).toEqual({ fire: false, left: 1 });
    expect(dotTickMathService.nextDotTurnsLeft(1, 2)).toEqual({ fire: true, left: 2 });
  });

  it('сколько ходов до тика: задержка важнее периода', () => {
    expect(dotTickMathService.nextTickTurns(0, undefined, 2)).toBe(2);
    expect(dotTickMathService.nextTickTurns(0, 1, 2)).toBe(1);
    expect(dotTickMathService.nextTickTurns(0, 0, 3)).toBe(0);
    expect(dotTickMathService.nextTickTurns(2, undefined, 1)).toBe(2);
    expect(dotTickMathService.nextTickTurns(1, 2, 3)).toBe(1);
    expect(dotTickMathService.nextTickTurns(-1, -2, 2)).toBe(0);
  });

  it('затухание fixed снимает яд при силе 1', () => {
    expect(dotTickMathService.decayStrength({ base: 3, size: 1 }, { kind: 'fixed', value: 1 })).toEqual({
      base: 5,
      size: 0,
    });
    expect(dotTickMathService.decayStrength({ base: 1, size: 0 }, { kind: 'fixed', value: 1 })).toBeNull();
  });

  it('размерное затухание вычитает базу и снимает при нуле', () => {
    expect(dotTickMathService.decayStrength({ base: 5, size: 1 }, { kind: 'dimensional', base: 2, size: 1 })).toEqual({
      base: 3,
      size: 1,
    });
    expect(
      dotTickMathService.decayStrength({ base: 2, size: 0 }, { kind: 'dimensional', base: 5, size: 0 }),
    ).toBeNull();
  });
});
