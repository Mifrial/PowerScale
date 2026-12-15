/** Пороги последствий увечья: сколько граней броска нужно для флага. */
export interface MaimThresholds {
  lethal_sixes: number;
  permanent_sixes: number;
  permanent_fives: number;
  disfiguring_sixes: number;
  disfiguring_fours: number;
  /** Провал проверки, начиная с которого увечье смертельно; нет поля — по шестёркам. */
  lethal_failure?: number;
}

export type MaimThresholdKey =
  'lethal_sixes' | 'permanent_sixes' | 'permanent_fives' | 'disfiguring_sixes' | 'disfiguring_fours';

/** Поведение ревизий без поля `maim_thresholds`. */
export const MAIM_THRESHOLD_DEFAULTS: MaimThresholds = {
  lethal_sixes: 3,
  permanent_sixes: 2,
  permanent_fives: 1,
  disfiguring_sixes: 2,
  disfiguring_fours: 1,
};

export const MAIM_THRESHOLD_KEYS: MaimThresholdKey[] = [
  'lethal_sixes',
  'permanent_sixes',
  'permanent_fives',
  'disfiguring_sixes',
  'disfiguring_fours',
];

export const MAIM_THRESHOLD_LABELS: Record<MaimThresholdKey, string> = {
  lethal_sixes: 'шестёрок до смертельного',
  permanent_sixes: 'шестёрок до постоянного',
  permanent_fives: 'пятёрок до постоянного',
  disfiguring_sixes: 'шестёрок до обезображивающего',
  disfiguring_fours: 'четвёрок до обезображивающего',
};
