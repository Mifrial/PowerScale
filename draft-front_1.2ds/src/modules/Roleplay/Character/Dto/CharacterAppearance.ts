import type { CharacterAppearanceVariant } from '@/modules/Roleplay/Character/Enum/CharacterAppearanceVariant';

/**
 * Выбор игрока: как персонаж выглядит на карте.
 *
 * Манекен красится в выбранный цвет, набор — готовые кадры; у набора цвета нет.
 * Хранится в `choices` листа, правилами не проверяется и на расчёты не влияет.
 */
export interface CharacterAppearance {
  variant: CharacterAppearanceVariant;
  /** Цвет тела манекена, 0xRRGGBB; у набора null. */
  color: number | null;
  /** Код набора при `variant === 'pack'`. */
  packCode: string | null;
}
