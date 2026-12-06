import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import type { StateDamageSource } from '@/modules/Roleplay/Rule/Dto/State/StateDamageSource';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';
import type { StatePeriodicity } from '@/modules/Roleplay/Rule/Dto/State/Periodicity';

/**
 * Тиковый эффект состояния. Порядок массива — порядок внутри состояния;
 * `damage_over_time` всегда идёт отдельной фазой после state-эффектов.
 */
export type StateTickEffect =
  | {
      type: 'state_add';
      target_state_code: string;
      amount: ScalarFormula;
      /** Умножить на effective-значение строки источника. */
      per_unit?: boolean;
    }
  | {
      type: 'state_remove';
      target_state_code: string;
      amount: ScalarFormula;
      /** Умножить на effective-значение строки источника. */
      per_unit?: boolean;
    }
  | {
      type: 'state_raise';
      target_state_code: string;
      every: number;
      offset?: number;
    }
  | {
      type: 'state_value_step';
      field: 'value' | 'duration';
      amount: ScalarFormula;
      /** Снять строку при сыром результате <= 0 (только value). */
      remove_at_zero?: boolean;
    }
  | {
      type: 'parameter_check';
      check_code: string;
      parameter: string;
      on_success: 'add_rating';
      /** Потолок: effective-значение строки или число. */
      clamp_max: number | 'value';
      /** Сложность проверки; нет поля — 0. */
      difficulty?: ScalarFormula;
    }
  | {
      type: 'state_check';
      check_code: string;
      target_state_code: string;
      at_least: number;
      step: number;
      difficulty: { kind: 'exponential'; base: number };
      write: 'rating' | 'success' | 'failure';
      /** Нет поля — increased. */
      when?: 'increased' | 'always';
    }
  | {
      type: 'damage_over_time';
      damage: StateDamageSource;
      damage_type_code?: string;
      periodicity?: StatePeriodicity;
      decay?: StateDecay;
    };
