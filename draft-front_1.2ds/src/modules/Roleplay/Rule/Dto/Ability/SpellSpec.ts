import type { SpellDuration } from '@/modules/Roleplay/Rule/Dto/Ability/SpellDuration';
import type { SpellValue } from '@/modules/Roleplay/Rule/Dto/Ability/SpellValue';
import type { SpellDamage } from '@/modules/Roleplay/Rule/Dto/Ability/SpellDamage';
import type { SpellChargeSpec } from '@/modules/Roleplay/Rule/Dto/Ability/SpellChargeSpec';
import type { SpellEffectDto } from '@/modules/Roleplay/Rule/Dto/Ability/SpellEffect';
import type { SpellTargeting } from '@/modules/Roleplay/Rule/Enum/SpellTargeting';

export interface SpellSpec {
  power: SpellValue;
  control: SpellValue;
  duration: SpellDuration;
  /** Кого заклинание выбирает целью; отсутствие поля сохраняет прежнюю infer-модель. */
  targeting?: SpellTargeting;
  /** Сопротивление магии цели повышает Сложность сотворения. */
  resisted_by_magic?: boolean;
  damage?: SpellDamage;
  charge?: SpellChargeSpec;
  /** Временные эффекты: чувство, состояние цели, слой защиты. */
  effects?: SpellEffectDto[];
}
