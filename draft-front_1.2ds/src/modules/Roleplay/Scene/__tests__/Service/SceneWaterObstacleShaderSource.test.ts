import { describe, expect, it } from 'vitest';
import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';
import { waterObstacleGlsl } from '@/modules/Roleplay/Scene/Service/SceneWaterObstacleShaderSource';

describe('GLSL предметов в воде', () => {
  it('не квантует фазу ряби по ячейкам: иначе видна сетка квадратов', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).not.toContain('hash21(floor(');
    expect(glsl).toContain('waterFbm(phasePoint)');
  });

  it('выносит полосу пены за край основания', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamWidthIpari}`);
    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamGapIpari}`);
    expect(glsl).toContain('waterObstacleDistance(world) + gap');
  });
});
