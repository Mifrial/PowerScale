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

  it('не рисует пену по силуэту основания: она читалась светящимся контуром', () => {
    const glsl = waterObstacleGlsl();

    // Пена шла по непроходимому полигону основания, а он шире видимой кромки
    // спрайта: вокруг камня светился его контур, а не вода у линии.
    expect(glsl).not.toContain('waterObstacleFoam');
  });

  it('оставляет крупный накат, который родится у предмета и уходит наружу', () => {
    const glsl = waterObstacleGlsl();

    expect(glsl).toContain('float waterObstacleWash(vec2 world, float outside, float time)');
    expect(glsl).toContain('surge * fall');
    expect(glsl).toContain(`uObstacleScale * ${SCENE_WATER_OBSTACLES.washReachIpari}`);
    // Дальше своей дальности накат не считается вовсе.
    expect(glsl).toContain('if (outside > reach) return 0.0;');
  });
});
