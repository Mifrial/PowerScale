import type { StateFieldOperation } from '@/modules/Roleplay/Character/Dto/State/StateFieldOperation';

/**
 * Композиция `state_modify`: умножение/деление → сложение/вычитание → `set` →
 * clamp → floor. Деление копится рационально, floor применяется один раз.
 */
export class StateFieldModifiersService {
  apply(operations: StateFieldOperation[], base: number, min: number | null, max: number | null): number {
    let numerator = base;
    let denominator = 1;
    let additions = 0;
    let set: number | null = null;
    for (const operation of operations) {
      switch (operation.operation) {
        case 'multiply':
          numerator *= operation.value;
          break;
        case 'divide':
          if (operation.value === 0) throw new Error('state_modify: деление на ноль');
          denominator *= operation.value;
          break;
        case 'add':
          additions += operation.value;
          break;
        case 'subtract':
          additions -= operation.value;
          break;
        case 'set':
          set = operation.value;
          break;
      }
    }
    let result = set === null ? Math.trunc((numerator + additions * denominator) / denominator) : set;
    if (min !== null) result = Math.max(result, min);
    if (max !== null) result = Math.min(result, max);

    return result;
  }
}
