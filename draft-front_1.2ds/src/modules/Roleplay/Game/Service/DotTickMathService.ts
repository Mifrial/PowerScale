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

  decayStrength(strength: DimensionalNumberValue, decay: StateDecay | undefined): DimensionalNumberValue | null {
    if (!decay) return strength;
    if (decay.kind === 'fixed') {
      const next = strength.base - decay.value;
      if (next <= 0) return null;

      return { ...strength, base: next };
    }
    if (decay.kind === 'dimensional') {
      const result = new DimensionalNumber(strength).subtract(
        new DimensionalNumber({ base: decay.base, size: decay.size }),
      );
      if (result.toNumber() <= 0 || result.value.base <= 0) return null;

      return result.value;
    }

    return strength;
  }
}
