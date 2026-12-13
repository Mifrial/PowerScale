import type { SceneAuraId } from '@/modules/Roleplay/Scene/Enum/SceneAuraId';

/**
 * Аура состояния на фигуре.
 *
 * Сейчас это только электрозаряд: зацикленный шар, который кружит вокруг
 * стендалки. `strength` — число зарядов; вид от него пока не зависит, но
 * данные уже есть, чтобы усилить ауру без переделки модели.
 */
export interface SceneActorAura {
  id: SceneAuraId;
  /** Сколько единиц состояния накоплено. */
  strength: number;
}
