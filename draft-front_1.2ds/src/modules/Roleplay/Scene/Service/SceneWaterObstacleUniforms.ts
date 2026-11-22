import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';
import type { SceneWaterObstacle } from '@/modules/Roleplay/Scene/Dto/SceneWaterObstacle';

/** Упаковывает круги в юниформу фиксированного размера: по vec4 на предмет. */
export function waterObstacleUniforms(obstacles: readonly SceneWaterObstacle[]): Float32Array {
  const packed = new Float32Array(SCENE_WATER_OBSTACLES.limit * 4);
  const count = Math.min(obstacles.length, SCENE_WATER_OBSTACLES.limit);
  for (let i = 0; i < count; i++) {
    const obstacle = obstacles[i];
    packed[i * 4] = obstacle.center[0];
    packed[i * 4 + 1] = obstacle.center[1];
    packed[i * 4 + 2] = obstacle.radius;
    packed[i * 4 + 3] = obstacle.phase;
  }

  return packed;
}
