import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Вход формулы Сложности сотворения (уже разрешённые мощь/контроль и сопротивление). */
export interface SpellCastDifficultyInput {
  requiredPower: DimensionalNumberValue;
  /** Дополнительные шаги Требуемой мощи от выбранного модификатора каста. */
  requiredPowerDelta?: number;
  usedPower: DimensionalNumberValue;
  /** Сдвиг используемой мощи от заёма ресурса. */
  usedPowerDelta?: number;
  requiredControl: DimensionalNumberValue;
  /** Добавка к Требуемому контролю от выбранного модификатора каста (дальность). */
  requiredControlDelta?: number;
  availableControl: DimensionalNumberValue;
  /** Сдвиг доступного контроля от заёма ресурса (обычно отрицательный). */
  availableControlDelta?: number;
  /** Итоговое сопротивление магии цели, если заклинание помечено `resisted_by_magic`. */
  resistanceModify?: number;
  /** Сколько единиц сопротивления игнорируется выбранным модификатором каста. */
  resistancePenetration?: number;
  /** Одноразовый бонус от тренировки следующего каста. */
  trainingDifficultyDelta?: number;
}
