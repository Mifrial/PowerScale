import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Контекст разрешения SpellValue и сопротивления цели. */
export interface SpellCastResolveInput {
  spellCode: string;
  usedPower: DimensionalNumberValue;
  /** Сдвиг используемой мощи от заёма ресурса. */
  usedPowerDelta?: number;
  /** Дополнительные шаги Требуемой мощи от модификатора каста. */
  requiredPowerDelta?: number;
  /** Добавка к Требуемому контролю от модификатора каста (дальность). */
  requiredControlDelta?: number;
  availableControl: DimensionalNumberValue;
  /** Сдвиг доступного контроля от заёма ресурса (обычно отрицательный). */
  availableControlDelta?: number;
  parameterValues: Record<string, DimensionalNumberValue>;
  hasTarget: boolean;
  /** Явный тип урона для resistance (тест); иначе из `spell.damage`. */
  damageTypeCode?: string | null;
  targetResistanceAmount?: number;
  /** Сопротивление, игнорируемое модификатором каста. */
  resistancePenetration?: number;
  /** Одноразовый модификатор сложности, уже разрешённый из pending-контекста. */
  trainingDifficultyDelta?: number;
  /** Путь без Контроля: броска нет, успех решает сравнение мощи. */
  noControl?: boolean;
}
