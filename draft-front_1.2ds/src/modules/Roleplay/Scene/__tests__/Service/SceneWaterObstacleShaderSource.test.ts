import { describe, expect, it } from 'vitest';
import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';
import { waterObstacleGlsl } from '@/modules/Roleplay/Scene/Service/SceneWaterObstacleShaderSource';

describe('GLSL предметов в воде', () => {
  it('держит волны, но фазу берёт гладким шумом, а не хэшем по ячейкам', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain('sin(outside * frequency');
    // Ступенчатый hash(floor) давал мерцающие квадраты на границах ячеек.
    expect(glsl).not.toContain('hash21(floor(');
    expect(glsl).toContain('waterFbm(world / uObstacleScale');
  });

  it('пускает волны от предмета наружу, а не внутрь', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain('float outside = max(-edgeDistance, 0.0)');
    expect(glsl).toContain(`sin(time * ${SCENE_WATER_OBSTACLES.washRate} - outside * frequency`);
  });

  it('выносит полосу пены за край основания', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamWidthIpari}`);
    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamGapIpari}`);
    expect(glsl).toContain('float edge = distance + gap + jitter;');
  });

  it('держит постоянное ядро у кромки и зерно, а не гладкий градиент', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain('float waterObstacleFoam(vec2 world, float contact, float time)');
    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamCoreIpari}`);
    expect(glsl).toContain('core * (0.6 + 0.4 * grain)');
    expect(glsl).toContain('valueNoise(point * 4.4 + 11.1)');
  });

  it('не обводит предмет кольцом: накат вздувается пластом и сносится хлопьями', () => {
    const glsl = waterObstacleGlsl();
    // Пена: радиальный синус давал вокруг предмета ровный нарисованный ободок.
    const foam = glsl.slice(glsl.indexOf('float waterObstacleFoam'), glsl.indexOf('vec2 waterObstacleSlope'));

    expect(foam).not.toContain('sin(outside');
    // Ближняя к камере кромка плотнее: замкнутое кольцо не читается.
    expect(foam).toContain('smoothstep(0.5, -0.5, sample.b)');
    expect(foam).toContain('valueNoise(point * 0.35 - vec2(time * 0.18, 0.0)');
  });

  it('добавляет крупный накат с барашками, как у берега', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain('float waterObstacleWash(vec2 world, float outside, float time)');
    expect(glsl).toContain('surge * fall');
    expect(glsl).toContain(`${SCENE_WATER_OBSTACLES.washFoam}`);
    // Хлопья и накат не считаются на всей реке: только у предмета.
    expect(glsl).toContain('if (contact <= 0.001 && outside > reach) return 0.0;');
  });
});
