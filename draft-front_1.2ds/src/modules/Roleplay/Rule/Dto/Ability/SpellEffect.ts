import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { SenseStatus } from '@/modules/Roleplay/Rule/Enum/SenseStatus';

/** Источник величины эффекта заклинания. */
export interface SpellEffectSource {
  from: 'power' | 'sustain_power' | 'control' | 'parameter';
  parameter_code?: string;
  reference?: DimensionalNumberValue;
}

/** Временное чувство или слой от поддерживаемого заклинания. */
export interface SpellSenseEffectDto {
  type: 'sense';
  sense_code: string;
  status?: SenseStatus;
  radius?: SpellEffectSource;
  value?: SpellEffectSource;
}

/** Наложенное на цель состояние. */
export interface SpellStateEffectDto {
  type: 'state';
  state_code: string;
  value?: SpellEffectSource;
  max?: number;
  parameters?: Record<string, unknown>;
  source_rule_code?: string;
}

/** Временный слой защиты кастера (Магическое укрепление). */
export interface SpellDefenseEffectDto {
  type: 'defense';
  source_code: string;
  value: SpellEffectSource;
  /** Предмет, чьи слоты защиты усиливаются; нет — отдельный слой. */
  target_item_code?: string;
}

export type SpellEffectDto = SpellSenseEffectDto | SpellStateEffectDto | SpellDefenseEffectDto;
