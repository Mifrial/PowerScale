import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import type { StateParameter } from '@/modules/Roleplay/Rule/Dto/State/StateParameter';
import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';
import type { MaimThresholds } from '@/modules/Roleplay/Rule/Dto/State/MaimThresholds';

export type StateValueType = 'flag' | 'number' | 'dimensional';

/** Как объединяются повторы одного правила в списке состояний персонажа. */
export type StateAggregation = 'sum' | 'max' | 'independent' | 'set';

/**
 * Спека состояния (type='state'): как хранится текущее значение на персонаже
 * (value_type) и какие эффекты состояние оказывает. Источник истины для карточки
 * и для применения эффектов в Обзоре (Phase 2).
 */
export interface StateSpec {
  /** mdi-иконка для ориентации в блоке «Состояния» и списках правил. */
  icon_code?: string | null;
  /**
   * flag        — наличие (есть/нет)
   * number      — целое число
   * dimensional — одно размерное число
   */
  value_type: StateValueType;
  /**
   * Повторы одного правила в списке состояний объединяются по aggregation:
   * sum        — значения суммируются (Горение)
   * max        — берётся наибольшее (Слабость)
   * independent— каждая запись действует отдельно (Раны, каждая со своим значением)
   * set        — последнее применение заменяет значение (стадия Транса)
   */
  aggregation: StateAggregation;
  /**
   * Коды способностей-действий, которые попап записи состояния предлагает открыть
   * в диалоге «Действие» (цель и индекс записи подставляются).
   */
  action_codes?: string[];
  /** Проверка, которую бросает процедура этого состояния. Нет поля — проверки нет. */
  check_code?: string | null;
  /** Размер сложности проверки `check_code`; нет поля — 0. */
  check_difficulty_size?: number | null;
  /**
   * Проверка при получении или увеличении состояния. Сложность — значение
   * состояния после прироста, исход задаёт карточка проверки. Нет поля — проверки нет.
   */
  increase_check_code?: string | null;
  /** Остаток повреждений, не добравший целую стойкость. Нет флага — запись не ведётся. */
  damage_remainder?: boolean;
  /** Куда писать истощение от повреждений. Нет флага — истощение не пишется. */
  damage_exhaustion?: boolean;
  /** Куда писать силу увечья. Нет флага — запись не ведётся. */
  maim?: boolean;
  /** Пороги последствий увечья. Нет поля — умолчания движка. */
  maim_thresholds?: MaimThresholds | null;
  /** Маркер «мёртв». */
  death?: boolean;
  /** Проверка смерти строки увечья; нет поля — проверок нет. */
  death_check_code?: string | null;
  /** Выключает все чувства листа: они получают статус «отсутствует». */
  senses_disabled?: boolean;
  /** Лежачее положение. Нет флага — поза его не читает и не пишет. */
  lying?: boolean;
  /** Шкала неустойчивости. Нет флага — прирост и снятие не ведутся. */
  unstable?: boolean;
  /**
   * Коды состояний, которые это состояние снимает при получении и не даёт получить,
   * пока активно. Пусто — подавления нет.
   */
  suppressed_state_codes?: string[];
  effects?: StateEffect[];
  /**
   * Каталог эффектов по кодам для состояния с параметром типа `code`.
   * Активные эффекты = `effects` + выбранные записи каталога.
   */
  effects_by_code?: Record<string, StateEffect[]>;
  /** Диапазон числа состояния; клампится при записи. Только для number. */
  value_min?: number | null;
  value_max?: number | null;
  /** Схема параметров экземпляра. */
  parameters?: StateParameter[];
  /** Упорядоченный список тиков. */
  ticks?: StateTickEffect[];
  /**
   * Каталог тиков по кодам выбора для состояния с параметром типа `code`.
   * Сейчас несёт только `state_remove`; активные тики берутся по выбранным кодам строки.
   */
  ticks_by_code?: Record<string, StateTickEffect[]>;
}
