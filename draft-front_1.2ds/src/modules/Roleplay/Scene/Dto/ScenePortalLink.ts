import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneWorldPoint } from '@/modules/Roleplay/Scene/Dto/SceneWorldPoint';

/** Вид проёма, связывающего два корня. */
export type ScenePortalKind = 'teleport' | 'door' | 'gate' | 'stairs' | 'other';

/**
 * Парный проём между разными корнями.
 *
 * Вход и выход лежат в своих мирах корня: общего преобразования между ними
 * нет, поэтому дистанция через переход считается суммой двух отрезков.
 */
export interface ScenePortalLink {
  /** Поле входа. */
  fromBoardId: number;
  /** Поле выхода. */
  toBoardId: number;
  /** Вид проёма: телепорт, дверь, ворота, лестница или прочее. */
  kind: ScenePortalKind;
  /** Вход в мире корня источника. */
  from: SceneWorldPoint;
  /** Выход в мире корня цели. */
  to: SceneWorldPoint;
  /** Центр входа в координатах своего поля: нужен для проверки линии. */
  fromPoint: ScenePoint;
  /** Центр выхода в координатах своего поля. */
  toPoint: ScenePoint;
}
