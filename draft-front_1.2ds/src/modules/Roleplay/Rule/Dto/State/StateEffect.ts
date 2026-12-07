import type { StatePeriodicity } from '@/modules/Roleplay/Rule/Dto/State/Periodicity';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';
import type { StateDamageSource } from '@/modules/Roleplay/Rule/Dto/State/StateDamageSource';
import type { StateModify } from '@/modules/Roleplay/Rule/Dto/State/StateModify';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

export type { StateDamageSource } from '@/modules/Roleplay/Rule/Dto/State/StateDamageSource';

/**
 * Пассивная проекция листа. Тики живут только в StateSpec.ticks;
 * `damage_over_time` в `effects` читается у старых ревизий, но новая
 * публикация его отклоняет.
 */
export type StateEffect =
  | {
      type: 'characteristic_modify';
      /** Целевая характеристика по коду. */
      characteristic_code: string;
      /** Применяется через modify(amount, range): ±3 = ±1 размер. */
      amount: number;
      /** true — умножается на текущее значение состояния (напр. Оглушение). */
      per_unit?: boolean;
      /** Ограничивает модификатор указанными проверками. */
      check_codes?: string[];
      /** Ограничивает модификатор проверками с этими признаками. */
      check_keywords?: string[];
      /** Ограничивает модификатор указанными кодами типов урона. */
      damage_type_codes?: string[];
      /** Ограничивает модификатор группами типов урона. */
      damage_type_groups?: string[];
    }
  | {
      type: 'damage_over_time';
      /** Откуда берётся урон за тик: значение состояния или фиксированное число. */
      damage: StateDamageSource;
      /** Тип урона тика. Нет кода — тик не наносит урон. */
      damage_type_code?: string;
      /** Периодичность: собственный период (значение + шаг). */
      periodicity?: StatePeriodicity;
      /** Затухание: на сколько урон уменьшается каждый тик. */
      decay?: StateDecay;
    }
  | {
      type: 'resource_limit_modify';
      resource_code: string;
      amount: number;
      per_unit?: boolean;
    }
  | {
      type: 'resource_limit_set';
      resource_code: string;
      value: number;
    }
  | {
      type: 'check_advantage';
      /** Отрицательное — помехи. */
      amount: number;
      per_unit?: boolean;
      /** ±amount по знаку значения состояния (0 при нуле). */
      scale?: 'sign';
      /** Проверки на попадание. */
      includes_hit?: boolean;
      /**
       * Коды характеристик и их производных (`formula` min/max).
       * Пусто и без `includes_hit` / `check_codes` — все проверки.
       */
      characteristic_codes?: string[];
      /** Коды правил проверки (убеждение, обольщение, …). */
      check_codes?: string[];
      source_code?: string;
      /** Модуль итогового преимущества/помехи (Неустойчивость: помех не больше 3). */
      max_abs?: number;
    }
  | {
      type: 'sense_status';
      /** Код чувства правила типа `sense`. */
      sense_code: string;
      /** Новый статус чувства; `absent` — лишение. */
      status?: 'precise' | 'imprecise' | 'vague' | 'absent';
    }
  | {
      type: 'resistance';
      /** Тип урона, против которого действует сопротивление. */
      damage_type_code: string;
      value: DimensionalNumberValue;
      /** Источник бафа: в его пределах берётся сильнейший бонус. */
      source_code: string;
      /** Сопротивление держит и внутренний урон. */
      protects_internal?: boolean;
      /** true — умножается на текущее значение состояния. */
      per_unit?: boolean;
    }
  | {
      type: 'defense';
      value: DimensionalNumberValue;
      /** `null` — слой не изнашивается; нет поля — умолчание движка. */
      durability?: number | null;
      /** Источник слоя: в его пределах берётся сильнейший бонус. */
      source_code: string;
      /** Слой держит и внутренний урон. */
      protects_internal?: boolean;
      /** true — умножается на текущее значение состояния. */
      per_unit?: boolean;
    }
  | {
      type: 'defense_slot';
      /** Предмет, к которому добавляется слот защиты. */
      target_item_code: string;
      value: DimensionalNumberValue;
      /** `null` — слой не изнашивается; нет поля — умолчание движка. */
      durability?: number | null;
      /** Источник слота. */
      source_code: string;
      /** Слот держит и внутренний урон. */
      protects_internal?: boolean;
      /** true — умножается на текущее значение состояния. */
      per_unit?: boolean;
    }
  | ({ type: 'state_modify' } & StateModify);
