import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';

/**
 * Основание предмета в воде: полигон в мировых координатах сцены.
 *
 * Это тот же контур, что хранится в `props.footprint` декора, поэтому пена
 * идёт по реальной непроходимой площадке, а не по описанной окружности.
 */
export interface SceneWaterObstacle {
  points: readonly ScenePoint[];
}
