import type { SceneActorAppearanceVariant } from '@/modules/Roleplay/Scene/Enum/SceneActorAppearanceVariant';

/**
 * Внешний вид актора: манекен с цветом или готовый набор кадров.
 *
 * Цвет задаёт только тело манекена; у набора его нет и не должно быть —
 * painted-кадр многоцветный, и умножение на цвет превращает его в пятно.
 */
export interface SceneActorAppearance {
  variant: SceneActorAppearanceVariant;
  /** Цвет тела манекена, 0xRRGGBB; у набора null. */
  color: number | null;
  /** Код набора при `variant === 'pack'`. */
  packCode: string | null;
}
