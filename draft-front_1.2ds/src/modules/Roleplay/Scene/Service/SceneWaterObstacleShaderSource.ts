import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';

/**
 * Общий GLSL для предметов в воде.
 *
 * Основания запекаются в SDF-текстуру на сетке поля глубины: один запрос даёт
 * точное расстояние до полигона и направление его кромки. Пена идёт по
 * реальной непроходимой площадке, а рябь — расходящимися кольцами. Фаза колец
 * берётся гладким шумом, чтобы не было ступенчатых мерцающих квадратов.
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
     * Полоса у кромки основания: снаружи, без пятна внутри силуэта.
     *
     * Дистанция плюс сдвиг: пик полосы лежит за кромкой полигона, куда край
     * спрайта часто заходит. Без отступа пена остаётся под предметом.
     */
    float waterObstacleContact(vec2 world) {
      float width = uObstacleScale * ${literal(settings.foamWidthIpari)};
      float gap = uObstacleScale * ${literal(settings.foamGapIpari)};
      float edgeDistance = waterObstacleDistance(world) + gap;
      return smoothstep(-width, 0.4 * width, edgeDistance) * (1.0 - smoothstep(0.0, width, edgeDistance));
    }

    /**
     * Пена у основания: у кромки всегда есть светлое ядро, а зерно рвёт
     * полосу на хлопья. Без ядра получается туман, без зерна — гладкий ободок.
     */
    float waterObstacleFoam(vec2 world, float contact) {
      if (contact <= 0.001) return 0.0;
      vec2 point = world / uObstacleScale * ${literal(settings.foamFreqIpari)};
      float flakes = smoothstep(0.3, 0.55, waterFbm(point));
      float grit = smoothstep(0.35, 0.6, waterFbm(point * 2.6 + 11.1));
      float grain = flakes * 0.6 + grit * 0.4;
      return contact * (0.45 + 0.55 * grain);
    }

    /** Расходящаяся рябь: затухает от основания и идёт по своей фазе. */
    vec2 waterObstacleSlope(vec2 world, float time) {
      if (uObstacleEnabled < 0.5) return vec2(0.0);
      vec2 uv = waterObstacleUv(world);
      if (uv.x < 0.0 || uv.x > 1.0 || uv.y < 0.0 || uv.y > 1.0) return vec2(0.0);
      vec3 sample = texture2D(uObstacleField, uv).rgb;
      float edgeDistance = (sample.r - 0.5) * 2.0 * uObstacleDistanceScale;
      vec2 direction = (sample.gb - 0.5) * 2.0;
      // Плавный шум вместо hash(floor): та же нерегулярность фазы, но без
      // ступенек на границах ячеек, которые давали мерцающие квадраты.
      float phase = waterFbm(world / uObstacleScale * ${literal(settings.phaseIpari)}) * 6.2831853;
      float fall = exp(-max(edgeDistance, 0.0) / (uObstacleScale * ${literal(settings.rippleDecayIpari)}));
      float frequency = ${literal(settings.rippleFreqIpari)} / uObstacleScale;
      float ripple = sin(edgeDistance * frequency - time * ${literal(settings.rippleSpeed)} + phase) * fall;
      return direction * ripple * ${literal(settings.rippleSlope)};
    }

    /** Мокрый мениск у основания: дно под водой чуть темнее. */
    vec3 waterObstacleShade(vec3 color, float contact) {
      return color * (1.0 - contact * ${literal(settings.wetShade)});
    }
  `;
}
