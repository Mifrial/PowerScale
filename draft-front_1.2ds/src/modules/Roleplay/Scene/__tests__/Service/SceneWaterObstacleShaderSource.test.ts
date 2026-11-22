import { describe, expect, it } from 'vitest';
import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';
import { waterObstacleGlsl } from '@/modules/Roleplay/Scene/Service/SceneWaterObstacleShaderSource';

describe('GLSL предметов в воде', () => {
  it('возмущает воду хаотичным шумом, а не кольцами от дистанции', () => {
    const glsl = waterObstacleGlsl();

    // Синус от дистанции давал концентрические кольца и вспышки бликов.
    expect(glsl).not.toContain('sin(edgeDistance');
    expect(glsl).not.toContain('hash21(floor(');
    expect(glsl).toContain('waterFbm(point)');
  });

  it('выносит полосу пены за край основания', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamWidthIpari}`);
    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamGapIpari}`);
    expect(glsl).toContain('waterObstacleDistance(world) + gap');
  });

  it('делает пену текстурной, а не гладким градиентом', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain('float waterObstacleFoam(vec2 world, float contact)');
    expect(glsl).toContain('waterFbm(point * 2.6 + 11.1)');
  });
});
