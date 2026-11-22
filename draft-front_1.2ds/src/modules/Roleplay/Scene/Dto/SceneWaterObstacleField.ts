import type { Texture } from 'pixi.js';
import type { SceneBounds } from '@/modules/Roleplay/Scene/Dto/SceneBounds';

/**
 * Поле знакового расстояния до оснований предметов в воде.
 *
 * Повторяет сетку поля глубины, поэтому шейдер выборкой по мировым
 * координатам получает точное расстояние до полигона, а не до его описанной
 * окружности. В R — дистанция, в GB — направление наружу.
 */
export interface SceneWaterObstacleField {
  bounds: SceneBounds;
  /** Во сколько раз сжата дистанция при записи в текстуру. */
  distanceScale: number;
  data: Texture;
}
