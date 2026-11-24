/**
 * Источник урона для damage_over_time: значение самого состояния,
 * фиксированное число из спеки или параметр строки (например, strength яда).
 */
export type StateDamageSource =
  { kind: 'value' } | { kind: 'fixed'; amount: number } | { kind: 'parameter'; parameter: string };
