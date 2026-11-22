import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';

/**
 * Препятствие в воде для шейдера: круг в мировых координатах сцены.
 *
 * Радиус берётся из основания декора, поэтому пена и рябь идут по той же
 * площадке, которая непроходима в навмеше. Фаза разводит рябь у разных камней.
 */
export interface SceneWaterObstacle {
  center: ScenePoint;
  radius: number;
  phase: number;
}
