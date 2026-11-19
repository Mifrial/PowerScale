/**
 * Тег НПС в разрезе игры: код стабилен, подпись и цвет видны всем NPC игры.
 * Цвет — `#RRGGBB` в верхнем регистре.
 */
export interface GameNpcTag {
  code: string;
  label: string;
  color: string;
}
