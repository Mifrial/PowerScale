import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { HorizontalMovementDirection } from '@/modules/Roleplay/Rule/Dto/Ability/MovementOperation';

/**
 * Возможность движения из ревизии: карточка действия или шаг процесса.
 *
 * Дистанции хранятся в ипари, как их вернула формула карточки. Планировщик
 * переводит их в единицы сцены через `SceneUnits` и режет маршрут на действия.
 */
export interface SceneMovementCapability {
  /** Ключ возможности: код карточки или `код:шаг` для шага процесса. */
  key: string;
  ruleCode: string;
  name: string;
  kind: 'action' | 'process-step';
  processRuleCode?: string;
  processStepCode?: string;
  /** Стоимость одного действия в ОД. */
  odCost: number;
  /** Разрешённые стороны: front, flank, rear. */
  directions: HorizontalMovementDirection[];
  /** Минимальная дистанция действия в ипари. */
  minDistance: DimensionalNumberValue;
  /** Максимальная дистанция действия в ипари. */
  maxDistance: DimensionalNumberValue;
  /**
   * Предельный перепад высоты, который карточка перешагивает, в ипари.
   *
   * Берётся из `stepHeight` операции движения; без поля — `H/4`, как раньше.
   */
  maxStep: DimensionalNumberValue;
  /** Бесплатный поворот перед движением; 0 — карточка его не даёт. */
  freeTurnDegrees: number;
  /** Сдвиг габарита движения в размерах; `-1` — осторожное движение. */
  clearanceShift: number;
  /** Максимальный угол отдельного действия «Поворот»; null — это не поворот. */
  turnDegrees: number | null;
  /** Карточка требует предыдущей скорости (спринт). */
  requiresPreviousSpeed: boolean;
  /** Шаг является стартовым шагом процесса. */
  processStart?: boolean;
  /** Процесс можно продолжать этим же шагом (self-edge). */
  processRepeatable?: boolean;
  /** Требования карточки сейчас не выполнены. */
  disabled: boolean;
}
