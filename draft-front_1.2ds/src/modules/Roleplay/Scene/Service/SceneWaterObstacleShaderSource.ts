import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';

/**
 * Общий GLSL для предметов в воде.
 *
 * Основания запекаются в SDF-текстуру на сетке поля глубины: один запрос даёт
 * точное расстояние до полигона. Пена идёт по реальной непроходимой площадке,
 * а возмущение воды — хаотичным шумом, без концентрических колец от дистанции.
 */
export function waterObstacleGlsl(): string {
  const settings = SCENE_WATER_OBSTACLES;
  const literal = (value: number): string => (Number.isInteger(value) ? `${value}.0` : `${value}`);

  return `
    uniform sampler2D uObstacleField;
    uniform vec4 uObstacleRect;
    uniform float uObstacleDistanceScale;
    uniform float uObstacleScale;
    uniform float uObstacleEnabled;

    vec2 waterObstacleUv(vec2 world) {
      return (world - uObstacleRect.xy) / uObstacleRect.zw;
    }

    /** Знаковое расстояние до ближайшего основания; вне поля — глубокий минус. */
    float waterObstacleDistance(vec2 world) {
      if (uObstacleEnabled < 0.5) return -1.0e3;
      vec2 uv = waterObstacleUv(world);
      if (uv.x < 0.0 || uv.x > 1.0 || uv.y < 0.0 || uv.y > 1.0) return -1.0e3;
      return (texture2D(uObstacleField, uv).r - 0.5) * 2.0 * uObstacleDistanceScale;
    }

    /**
     * Полоса пены снаружи основания.
     *
     * Дистанция плюс сдвиг: пик полосы лежит за кромкой полигона, куда край
     * спрайта часто заходит. Без отступа пена остаётся под предметом.
     */
    float waterObstacleContact(vec2 world) {
      float width = uObstacleScale * ${literal(settings.foamWidthIpari)};
      float gap = uObstacleScale * ${literal(settings.foamGapIpari)};
      float edgeDistance = waterObstacleDistance(world) + gap;
      return smoothstep(-width, 0.35 * width, edgeDistance) * (1.0 - smoothstep(0.0, width, edgeDistance));
    }

    /**
     * Пена у основания: хлопья пузырей, а не гладкий градиент.
     *
     * Без зерна полоса читается туманом; крупные хлопья и мелкая крупа
     * рвут её на клочья, как у берега.
     */
    float waterObstacleFoam(vec2 world, float contact) {
      if (contact <= 0.001) return 0.0;
      vec2 point = world / uObstacleScale * ${literal(settings.foamFreqIpari)};
      float flakes = smoothstep(0.34, 0.58, waterFbm(point));
      float grit = smoothstep(0.38, 0.62, waterFbm(point * 2.6 + 11.1));
      float grain = flakes * 0.65 + grit * 0.35;
      float torn = smoothstep(0.18, 0.72, waterFbm(point * 0.55 + 4.3));
      return contact * (0.3 + 0.7 * grain) * (0.35 + 0.65 * torn);
    }

    /**
     * Хаотичное возмущение воды у основания.
     *
     * Производная шума, а не синус от дистанции: концентрические кольца
     * ловили блики в одних и тех же местах и вскрывали швы поля.
     */
    vec2 waterObstacleSlope(vec2 world, float time) {
      if (uObstacleEnabled < 0.5) return vec2(0.0);
      vec2 uv = waterObstacleUv(world);
      if (uv.x < 0.0 || uv.x > 1.0 || uv.y < 0.0 || uv.y > 1.0) return vec2(0.0);
      float edgeDistance = (texture2D(uObstacleField, uv).r - 0.5) * 2.0 * uObstacleDistanceScale;
      float fall = exp(-max(edgeDistance, 0.0) / (uObstacleScale * ${literal(settings.churnDecayIpari)}));
      if (fall < 0.02) return vec2(0.0);
      vec2 point = world / uObstacleScale * ${literal(settings.churnFreqIpari)}
        + vec2(time * ${literal(settings.churnDrift)}, time * ${literal(settings.churnDrift)} * 0.6);
      float delta = 0.4;
      float base = waterFbm(point);
      vec2 slope = vec2(
        waterFbm(point + vec2(delta, 0.0)) - base,
        waterFbm(point + vec2(0.0, delta)) - base
      ) / delta;
      return slope * fall * ${literal(settings.churnAmp)};
    }

    /** Мокрый мениск у основания: дно под водой чуть темнее. */
    vec3 waterObstacleShade(vec3 color, float contact) {
      return color * (1.0 - contact * ${literal(settings.wetShade)});
    }
  `;
}
