import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';
import type { StatePeriodicity } from '@/modules/Roleplay/Rule/Dto/State/Periodicity';

/**
 * Арифметика периода и затухания DOT.
 *
 * Выбор строки и порядок тиков делает `StateTickMathService`; здесь только
 * чистые расчёты, общие с ним и с тестами.
 */
export class DotTickMathService {
  turnPeriod(periodicity: StatePeriodicity | undefined): number | null {
    if (!periodicity || periodicity.step !== 'turn') return null;
    const value = Math.floor(periodicity.value);

    return value >= 1 ? value : null;
  }

  nextDotTurnsLeft(current: number | undefined, period: number): { fire: boolean; left: number } {
    const effective = current ?? period;
    const after = effective - 1;
    if (after <= 0) return { fire: true, left: period };

    return { fire: false, left: after };
  }

  /**
   * Сколько концов хода осталось до ближайшего тика DOT.
   *
   * Задержка откладывает первый тик: на каждом своём конце хода она
   * уменьшается на единицу, и на нуле тик идёт сразу. Поэтому `delay` —
   * это и есть число ходов до первого тика. Без задержки считается
   * обычный период: `period_left`, а если счётчик ещё не заведён — период.
   *
   * @param delay Задержка до первого тика.
   * @param periodLeft Остаток периода из параметров строки.
   * @param period Период тика.
   * @returns Число концов хода до тика; 0 — тик в конце текущего хода.
   */
  nextTickTurns(delay: number, periodLeft: number | undefined, period: number): number {
    const wait = Number.isFinite(delay) ? Math.max(0, Math.trunc(delay)) : 0;
    if (wait > 0) return wait;

    const left = periodLeft === undefined || !Number.isFinite(periodLeft) ? period : periodLeft;

    return Math.max(0, Math.trunc(left));
  }

  decayStrength(strength: DimensionalNumberValue, decay: StateDecay | undefined): DimensionalNumberValue | null {
    if (!decay) return strength;
    if (decay.kind === 'fixed') return this.subtract(strength, { base: decay.value, size: 0 });
    if (decay.kind === 'dimensional') return this.subtract(strength, { base: decay.base, size: decay.size });

    return strength;
  }

  private subtract(strength: DimensionalNumberValue, step: DimensionalNumberValue): DimensionalNumberValue | null {
    const result = new DimensionalNumber(strength).subtract(new DimensionalNumber(step));
    if (result.toNumber() <= 0 || result.value.base <= 0) return null;

    return result.value;
  }
}
