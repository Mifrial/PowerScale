import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

export interface AttackResistanceLayer {
  itemName: string;
  kind: 'defense' | 'resistance';
  value: number;
  /** Порог РУ. null — абсолютная применимость. */
  durability: number | null;
  sourceLabel: string | null;
  /** Источник слоя: source_code линии или код предмета. */
  sourceKey?: string;
  ignored: boolean;
  /** sr — надёжность ≤ РУ; defense_flag — тип игнорирует защиту; source — слабее того же источника; kept — вошло в сумму. */
  reason: 'sr' | 'defense_flag' | 'source' | 'kept';
}

export interface AttackCalcPayload {
  raw: number;
  damage: DimensionalNumberValue;
  damageTypeName: string;
  /** Сумма учтённых слоёв до пробития. */
  resistance: number;
  /** Пробитие оружия; в расчёте уменьшает защиту, не ниже 0. */
  penetration?: number;
  /** Смягчение уклона после (урон − сопротивление) × РУ. */
  dodgeSoak?: DimensionalNumberValue | number;
  durabilityShave?: number;
  /** Повреждение до деления на стойкость. */
  injury?: DimensionalNumberValue;
  endurance: DimensionalNumberValue;
  defenseIgnored: boolean;
  /** Дистанция заклинания в ипари; у ударов отсутствует. */
  distance?: DimensionalNumberValue | null;
  /** Правило falloff заклинания; null — снижения нет. */
  falloff?: {
    freeIpari: number;
    sizePerExtraIpari: number;
    min: DimensionalNumberValue | null;
  } | null;
  attackSrLabel: string;
  /** Подпись РУ: по умолчанию зависит от наличия толчка. */
  attackSrCaption?: string;
  /** РУ проверки на толчок. */
  pushSrLabel?: string | null;
  appliedSr: number | null;
  srCap: number | null;
  /** Устойчивость защитника. */
  stability?: DimensionalNumberValue | null;
  /** Неустойчивость. */
  unstable?: number | null;
  /** Отброс в ипари. */
  knockback?: DimensionalNumberValue | null;
  heading: string | null;
  stun: number | null;
  shock: number | null;
  exhaustion: number;
  remainingHpDamage?: DimensionalNumberValue | number;
  wound: number | null;
  knockout: boolean;
  cuttingWound: number | null;
  layers: AttackResistanceLayer[];
}
