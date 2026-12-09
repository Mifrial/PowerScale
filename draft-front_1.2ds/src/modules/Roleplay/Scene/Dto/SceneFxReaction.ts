import type { SceneFxHit } from '@/modules/Roleplay/Scene/Dto/SceneFxHit';

/** Играющаяся реакция цели: тайминг попадания и направление толчка. */
export interface SceneFxReaction {
  /** Фигура, которая получает удар. */
  actorId: number;
  /** Тайминг удара из `SCENE_FX_HITS`. */
  hit: SceneFxHit;
  /** Секунды от начала эффекта. */
  elapsed: number;
  /** Единичный вектор от точки удара к фигуре: направление толчка. */
  directionX: number;
  directionY: number;
}
