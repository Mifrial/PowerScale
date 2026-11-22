import { describe, expect, it } from 'vitest';
import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';
import { waterObstacleGlsl } from '@/modules/Roleplay/Scene/Service/SceneWaterObstacleShaderSource';

describe('GLSL предметов в воде', () => {
  it('держит волны, но фазу берёт гладким шумом, а не хэшем по ячейкам', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain('sin(edgeDistance');
    // Ступенчатый hash(floor) давал мерцающие квадраты на границах ячеек.
    expect(glsl).not.toContain('hash21(floor(');
    expect(glsl).toContain('waterFbm(world / uObstacleScale');
  });

  it('выносит полосу пены за край основания', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamWidthIpari}`);
    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamGapIpari}`);
    expect(glsl).toContain('waterObstacleDistance(world) + gap');
  });

  it('оставляет у пены светлое ядро и зерно, а не гладкий градиент', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain('float waterObstacleFoam(vec2 world, float contact)');
    expect(glsl).toContain('contact * (0.45 + 0.55 * grain)');
  });
});
