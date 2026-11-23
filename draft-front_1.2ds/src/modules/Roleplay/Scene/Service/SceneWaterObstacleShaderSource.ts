import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';

/**
 * Общий GLSL для предметов в воде.
 *
 * Основания запекаются в SDF-текстуру на сетке поля глубины: один запрос даёт
 * точное расстояние до полигона и направление его кромки. Пена идёт по
 * реальной непроходимой площадке, а волны расходятся от неё кольцами.
 *
 * Рябь двух масштабов: мелкая у самой кромки и крупный накат, который
 * рождается у предмета и уходит наружу, как волна у берега. Фаза обеих берётся
 * гладким шумом, чтобы не было ступенчатых мерцающих квадратов.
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

    /**
     * Дистанция, направление наружу и признак поля за одну выборку.
     *
     * R — знаковое расстояние до ближайшего основания, GB — направление
     * градиента наружу, A — 1 внутри поля. Вне поля дистанция — глубокий
     * минус, направления нет.
     */
    vec4 waterObstacleSample(vec2 world) {
      if (uObstacleEnabled < 0.5) return vec4(-1.0e3, 0.0, 0.0, 0.0);
      vec2 uv = waterObstacleUv(world);
      if (uv.x < 0.0 || uv.x > 1.0 || uv.y < 0.0 || uv.y > 1.0) return vec4(-1.0e3, 0.0, 0.0, 0.0);
      vec4 sample = texture2D(uObstacleField, uv);

      return vec4((sample.r - 0.5) * 2.0 * uObstacleDistanceScale, (sample.gb - 0.5) * 2.0, 1.0);
    }

    /** Знаковое расстояние до ближайшего основания; вне поля — глубокий минус. */
    float waterObstacleDistance(vec2 world) {
      return waterObstacleSample(world).r;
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
     * Крупный накат: волна родится у кромки и уходит наружу.
     *
     * Возвращает высоту гребня 0…1. Без наката у предмета была только мелкая
     * рябь, и он читался стоящим в луже, а не в текущей воде.
     */
    float waterObstacleWash(vec2 world, float outside, float time) {
      if (uObstacleEnabled < 0.5) return 0.0;
      float reach = uObstacleScale * ${literal(settings.washReachIpari)};
      if (outside > reach) return 0.0;

      float frequency = ${literal(settings.washFreqIpari)} / uObstacleScale;
      // Фаза наката — одна октава: двухоктавный fbm здесь не виден, а стоит
      // вдвое дороже на каждом пикселе воды.
      float phase = valueNoise(world / uObstacleScale * ${literal(settings.washPhaseIpari)} + 13.7) * 6.2831853;
      float crest = 0.5 + 0.5 * sin(time * ${literal(settings.washRate)} - outside * frequency + phase);
      float surge = smoothstep(0.55, 0.95, crest);
      float fall = exp(-outside / (uObstacleScale * ${literal(settings.washDecayIpari)}));

      return surge * fall;
    }

    /**
     * Пена у основания: постоянное ядро у кромки и пласт наката поверх.
     *
     * Ядро держит полосу сплошной: у предмета в воде пена есть всегда, поэтому
     * кромка не мигает при смене фаз. Накат не обводит предмет кольцом —
     * радиальный синус давал ровный нарисованный ободок. Вместо него пена
     * вздувается на месте и сносится вдоль течения хлопьями.
     */
    float waterObstacleFoam(vec2 world, float contact, float time) {
      vec4 sample = waterObstacleSample(world);
      float distance = sample.r;
      float outside = max(-distance, 0.0);
      float reach = uObstacleScale * ${literal(settings.washReachIpari)};
      // Большая часть реки далеко от предмета: не считаем хлопья и накат,
      // если ни контакта, ни волны здесь быть не может.
      if (contact <= 0.001 && outside > reach) return 0.0;

      vec2 point = world / uObstacleScale * ${literal(settings.foamFreqIpari)};
      float flakes = smoothstep(0.3, 0.55, waterFbm(point));
      float grit = smoothstep(0.35, 0.6, valueNoise(point * 4.4 + 11.1));
      float grain = flakes * 0.65 + grit * 0.35;

      // Кромка неровная: без дрожи полоса обводит полигон ровным контуром.
      float jitter = (valueNoise(point * 0.4 + 5.3) - 0.5) * uObstacleScale * ${literal(settings.foamEdgeJitterIpari)};

      float coreWidth = uObstacleScale * ${literal(settings.foamCoreIpari)};
      float gap = uObstacleScale * ${literal(settings.foamGapIpari)};
      float edge = distance + gap + jitter;
      float core =
        smoothstep(-0.5 * coreWidth, 0.25 * coreWidth, edge) *
        (1.0 - smoothstep(0.35 * coreWidth, 1.15 * coreWidth, edge));

      // Ближняя к камере сторона плотнее: вода наваливается на предмет с нашей
      // стороны, а дальняя кромка спрятана за спрайтом. Замкнутое кольцо пены
      // читалось нарисованным ободком.
      float near = 0.12 + 0.88 * smoothstep(0.5, -0.5, sample.b);

      // Пласт наката: крупные хлопья плывут вдоль течения, пласт вздувается и
      // опадает. Фаза — та же шумовая, что у ряби, поэтому всплеск приходит
      // вместе с волной, но пятнами, а не кольцом.
      float lace = smoothstep(0.3, 0.62, valueNoise(point * 0.35 - vec2(time * 0.18, 0.0) + 2.7));
      float swell =
        0.5 + 0.5 * sin(time * ${literal(settings.washRate)} + waterFbm(world / uObstacleScale * ${literal(settings.phaseIpari)}) * 6.2831853);
      float apron = contact * (0.2 + 0.8 * lace) * (0.4 + 0.6 * swell) * near * 1.3;

      float rim = core * (0.6 + 0.4 * grain) * (0.55 + 0.45 * near);

      return clamp(rim + apron * ${literal(settings.washFoam)}, 0.0, 1.0);
    }

    /** Расходящиеся волны: мелкая рябь у кромки и крупный накат дальше. */
    vec2 waterObstacleSlope(vec2 world, float time) {
      if (uObstacleEnabled < 0.5) return vec2(0.0);
      vec2 uv = waterObstacleUv(world);
      if (uv.x < 0.0 || uv.x > 1.0 || uv.y < 0.0 || uv.y > 1.0) return vec2(0.0);
      vec3 sample = texture2D(uObstacleField, uv).rgb;
      float edgeDistance = (sample.r - 0.5) * 2.0 * uObstacleDistanceScale;
      vec2 direction = (sample.gb - 0.5) * 2.0;
      // Снаружи основания дистанция отрицательна; волны считаем по
      // расстоянию наружу, иначе гребни бегут к предмету, а не от него.
      float outside = max(-edgeDistance, 0.0);
      // Дальше затухания волн нет: шум фазы и синус на всей остальной воде
      // считались бы впустую. Порог с плавным окном, чтобы не было ступеньки.
      float reach = uObstacleScale * ${literal(settings.rippleDecayIpari)} * 3.0;
      if (outside > reach) return vec2(0.0);

      // Плавный шум вместо hash(floor): та же нерегулярность фазы, но без
      // ступенек на границах ячеек, которые давали мерцающие квадраты.
      float phase = waterFbm(world / uObstacleScale * ${literal(settings.phaseIpari)}) * 6.2831853;
      float fall = exp(-outside / (uObstacleScale * ${literal(settings.rippleDecayIpari)}));
      float fade = 1.0 - smoothstep(0.6 * reach, reach, outside);
      float frequency = ${literal(settings.rippleFreqIpari)} / uObstacleScale;
      float ripple = sin(outside * frequency - time * ${literal(settings.rippleSpeed)} + phase) * fall * fade;
      float wash = waterObstacleWash(world, outside, time) * fade;
      return direction * (ripple * ${literal(settings.rippleSlope)} + wash * ${literal(settings.washSlope)});
    }

    /** Мокрый мениск у основания: дно под водой чуть темнее. */
    vec3 waterObstacleShade(vec3 color, float contact) {
      return color * (1.0 - contact * ${literal(settings.wetShade)});
    }
  `;
}
