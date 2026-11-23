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
    expect(glsl).toContain('sin(time * 1.5 - outside * frequency');
  });

  it('выносит полосу пены за край основания', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamWidthIpari}`);
    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamGapIpari}`);
    expect(glsl).toContain('waterObstacleDistance(world) + gap');
  });

  it('оставляет у пены светлое ядро и зерно, а не гладкий градиент', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain('float waterObstacleFoam(vec2 world, float contact, float time)');
    expect(glsl).toContain('contact * (0.45 + 0.55 * grain)');
    expect(glsl).toContain('waterObstacleWash(world, outside, time)');
  });

  it('гасит пену внутри силуэта, чтобы плёнка не закрывала камень', () => {
    const glsl = waterObstacleGlsl();

    // Пена рисуется поверх затопленной копии декора: сплошная пена внутри
    // силуэта закрывала камень, и он читался синим пятном дна.
    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.foamInsideIpari}`);
    expect(glsl).toContain('float interior = 1.0 - smoothstep(');
    expect(glsl).toContain('* interior');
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
