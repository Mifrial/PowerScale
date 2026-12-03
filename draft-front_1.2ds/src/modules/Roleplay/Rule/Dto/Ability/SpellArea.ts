import type { SpellEffectSource } from '@/modules/Roleplay/Rule/Dto/Ability/SpellEffect';

/** Площадь заклинания: форма и источник размера. */
export interface SpellArea {
  /** Форма площади; пока поддержан только конус. */
  shape: 'cone';
  /** Источник размера; по умолчанию — мощь заклинания. */
  size: SpellEffectSource;
}
