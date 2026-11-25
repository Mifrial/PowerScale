import { Shader, UniformGroup, compileHighShaderGlProgram, localUniformBitGl, roundPixelsBitGl } from 'pixi.js';
import type { Texture } from 'pixi.js';
import type { SceneStyle } from '@/modules/Roleplay/Scene/Dto/SceneStyle';
import type { SceneWaterObstacleField } from '@/modules/Roleplay/Scene/Dto/SceneWaterObstacleField';
import { SCENE_LIGHTING_PRESETS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_LIGHTING_PRESETS';
import { SCENE_WEATHER_PRESETS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WEATHER_PRESETS';
import { waterObstacleGlsl } from '@/modules/Roleplay/Scene/Service/SceneWaterObstacleShaderSource';
import { WATER_NOISE_GLSL } from '@/modules/Roleplay/Scene/Service/SceneWaterShaderSource';

/**
 * Бит поверхности реки.
 *
 * Рябь — не раскраска, а процедурная карта нормалей: три направленные волны
 * дают наклон, по нему считается блик Блинна-Фонга и преломление дна в теле.
 * Скорость волн зависит от расстояния до осевой: центр русла быстрее, у
 * берегов вода тормозит. Пена — текстура `water_foam` вдоль уреза, которую
 * рвёт шумовая маска; наката на берег у реки нет.
 */
const SURFACE_BIT = {
  name: 'water-river-surface-bit',
  vertex: {
    header: `
      out highp vec2 vWorld;
      out highp vec2 vChannel;
    `,
    main: `
      vWorld = position;
      vChannel = uv;
    `,
  },
  fragment: {
    header: `
      precision highp float;

      in highp vec2 vWorld;
      in highp vec2 vChannel;

      uniform sampler2D uField;
      uniform vec4 uFieldRect;
      uniform float uDepthScale;

      uniform float uEdgeScale;
      uniform float uEdgeSpeed;
      uniform float uEdgeAmp;
      uniform float uEdgeFineAmp;
      uniform float uEdgeSoft;

      uniform vec2 uSeed;
      uniform float uTime;

      uniform float uFlowBank;
      uniform float uFlowCenter;
      uniform vec4 uWaveA;
      uniform vec4 uWaveB;
      uniform vec4 uWaveC;
      uniform float uWaveEps;
      uniform float uWaveBump;
      uniform float uWaveLod;
      uniform float uNoiseScaleA;
      uniform float uNoiseSpeedA;
      uniform float uNoiseStretchA;
      uniform float uNoiseWeightA;
      uniform float uNoiseScaleB;
      uniform float uNoiseSpeedB;
      uniform float uNoiseStretchB;
      uniform float uNoiseWeightB;

      uniform float uSparkleScale;
      uniform float uSparkleSpeed;
      uniform float uSparklePulse;
      uniform float uSparkleIntensity;
      uniform float uGlintShine;
      uniform float uGlintIntensity;
      uniform float uSparkleGlintShare;
      uniform float uPatchShare;
      uniform float uPatchLife;
      uniform float uPatchStretch;
      uniform float uPatchSpeedScale;
      uniform float uPatchMix;
      uniform float uPatchScaleShare;
      uniform float uPatchLayers;
      uniform vec3 uPatchColor;


      uniform sampler2D uFoam;
      uniform float uFoamPeriod;
      uniform float uFoamDrift;
      uniform float uFoamMaskScale;
      uniform float uFoamMaskSpeed;
      uniform float uFoamWidth;
      uniform float uFoamAlpha;
      uniform float uFoamLine;
      uniform float uFoamLineAlpha;
      uniform vec3 uFoamColor;

      uniform vec3 uSun;
      uniform vec3 uSunColor;
      uniform vec3 uSkyColor;
      uniform float uSkyIntensity;
      uniform float uRain;
      uniform float uRainScale;
      uniform float uRainSpeed;
      uniform float uRainBump;
      uniform float uRingScale;
      uniform float uRingSpeed;
      uniform float uRingBump;
      uniform float uRingGlint;
      uniform float uBaseAlpha;

      ${WATER_NOISE_GLSL}
      ${waterObstacleGlsl()}

      /**
       * Псевдослучайное число из номера генерации.
       *
       * Номер сначала заворачивается по модулю: синус от больших аргументов
       * теряет точность, и через час работы генерации становились почти
       * одинаковыми — их наложение давало длинные полосы.
       */
      float glintHash(float value) {
        float x = fract(mod(value, 4096.0) * 0.1031);
        x *= x + 33.33;
        x *= x + x;

        return fract(x);
      }

      /**
       * Узор одной генерации пятен: две маски разного масштаба и широкая
       * модуляция.
       *
       * Масштаб, скорость и сид берутся из номера генерации, поэтому каждый
       * раз рисунок новый, а не повтор одного узора.
       */
      float patchGeneration(float slot, vec2 channel, float age) {
        float place = glintHash(slot);
        float lift = glintHash(slot + 7.31);
        float turn = glintHash(slot + 13.7);
        float scale = uSparkleScale * uPatchScaleShare * (0.75 + 0.6 * place);
        float speed = uSparkleSpeed * (0.5 + 0.7 * lift) * uPatchSpeedScale;
        vec2 shift = vec2(place * 31.0, lift * 23.0);
        // Узор вытянут вдоль русла: пятна на воде длиннее, чем шире.
        vec2 flow = vec2(channel.x * uPatchStretch, channel.y);
        // Снос считается от рождения генерации, а не от начала сцены: смещение
        // остаётся маленьким, и через час работы точность не разъезжается.
        float drift = age * speed;
        float sparkleA = smoothstep(0.4, 0.6, waterFbm(flow * scale + shift - vec2(drift, 0.0)));
        float sparkleB = smoothstep(
          0.4,
          0.6,
          waterFbm(flow * scale * 1.7 + shift - vec2(drift * 1.6, 7.1))
        );
        float wide = 0.55 + 0.45 * waterFbm(
          flow * scale * 0.22 + shift + vec2(turn * 11.0, 3.7) - vec2(drift * 0.35, 0.0)
        );

        return max(sparkleA, sparkleB) * wide;
      }
    `,
    main: `
      vec2 fieldUv = (vWorld - uFieldRect.xy) / uFieldRect.zw;
      vec4 field = texture2D(uField, fieldUv);
      float shore = (field.r - 0.5) * 2.0 * uDepthScale;

      // Урез без наката: река не прибивает волну к берегу.
      float wobble = waterEdgeShift(vChannel, uSeed, uTime, uEdgeScale, uEdgeSpeed, uEdgeAmp, uEdgeFineAmp);
      float edgeDist = shore + wobble;
      float waterMask = smoothstep(-uEdgeSoft, uEdgeSoft, edgeDist);
      if (waterMask < 0.004) discard;

      // Волны сносит одной скоростью по всей ширине. Профиль течения
      // (быстрее в центре, медленнее у берегов) заставлял гребни ехать с
      // разной скоростью и растягивал полосы по мере работы сцены.
      float flow = mix(uFlowBank, uFlowCenter, 0.5);
      // Нормаль поверхности из суммы направленных волн. В бурной воде волны
      // выключены (uWaveLod 0), и вся эта арифметика — девять fbm на пиксель —
      // умножалась бы на ноль. Ветка по юниформе однородна для всех пикселей,
      // поэтому стоит дешевле, чем сами выборки шума.
      vec2 gradient = vec2(0.0);
      if (uWaveLod > 0.001) {
        gradient = riverGradient(vChannel, uTime, uSeed, flow, uWaveA, uWaveB, uWaveC, uWaveEps)
          * uWaveLod * uWaveBump;
        gradient += waterNoiseGradient(
          vChannel, uSeed + 3.1, uTime, flow, uNoiseScaleA, uNoiseStretchA, uNoiseSpeedA
        ) * uNoiseWeightA * uWaveLod;
        gradient += waterNoiseGradient(
          vChannel, uSeed + 17.3, uTime, flow, uNoiseScaleB, uNoiseStretchB, uNoiseSpeedB
        ) * uNoiseWeightB * uWaveLod;
      }
      gradient += waterObstacleSlope(vWorld, uTime);
      // Дождь: прежняя шумовая рябь по всей воде плюс круги от капель.
      // Обе ветки включает один юниформ, поэтому в ясную погоду они не считаются.
      vec3 rainRing = vec3(0.0);
      if (uRain > 0.001) {
        gradient += waterSlope(vChannel, uSeed + 51.7, uTime, uRainScale, 1.0, uRainSpeed) * uRain * uRainBump;
        rainRing = waterRainRipples(vChannel, uTime, uRingScale, uRingSpeed, uSeed + 91.3);
        gradient += rainRing.xy * uRain * uRingBump;
      }
      vec3 normal = normalize(vec3(-gradient, 1.0));

      // Три генерации со сдвигом в треть жизни: пока одна держится яркой,
      // следующая разгорается, а предыдущая гаснет. Берём ярчайшее из трёх, а
      // не среднее: среднее двух независимых рисунков мельче и бледнее
      // каждого, и река синхронно тускнеет на каждом переходе.
      // В спокойной воде пятен нет (uPatchShare 0): три генерации по три fbm
      // на пиксель — самая дорогая часть шейдера, и считать её незачем.
      float patches = 1.0;
      if (uPatchShare > 0.001) {
        float patchStep = max(0.001, uPatchLife / max(1.0, uPatchLayers));
        float patchSlot = floor(uTime / patchStep);
        float patchAge = uTime - patchSlot * patchStep;
        float patchRise = patchAge / patchStep;
        float patchFall = 1.0 - patchRise;
        float current = patchGeneration(patchSlot, vChannel, patchAge);
        if (uPatchLayers > 2.5) {
          patches = max(
            max(current * patchRise, patchGeneration(patchSlot - 1.0, vChannel, patchAge + patchStep)),
            patchGeneration(patchSlot - 2.0, vChannel, patchAge + 2.0 * patchStep) * patchFall
          );
        } else if (uPatchLayers > 1.5) {
          // Две генерации: пока новое пятно набирает силу, старое держится на
          // полной и только потом гаснет. Так рисунок не мерцает синхронно.
          float rise = smoothstep(0.0, 0.25 * uPatchLife, patchAge);
          float fall = 1.0 - smoothstep(0.55 * uPatchLife, 0.95 * uPatchLife, patchAge + patchStep);
          patches = max(current * rise, patchGeneration(patchSlot - 1.0, vChannel, patchAge + patchStep) * fall);
        } else {
          // Один слой: пятно плавно разгорается и гаснет, не перекрываясь соседями.
          patches = current * 4.0 * patchRise * patchFall;
        }
      }
      // Пятна работают в две стороны: где узор в силе — солнечный блик, где
      // узор слабый — мягкая тень. Так контраст есть, а перебора ярких слоёв,
      // который засвечивал реку, нет: тень гасит то, что блик добавил.
      vec3 halfDir = normalize(normalize(uSun) + vec3(0.0, 0.0, 1.0));
      float facing = max(dot(normal, halfDir), 0.0);
      // Слой рваных бликов из ранней воды: две шумовые маски разного масштаба
      // и широкая модуляция. В спокойной воде он заменяет блик по пятнам;
      // пятна остаются мягкой крупной тенью.
      float sparkleA = smoothstep(
        0.4,
        0.6,
        waterFbm(vChannel * uSparkleScale + uSeed - vec2(uTime * uSparkleSpeed, 0.0))
      );
      float sparkleB = smoothstep(
        0.4,
        0.6,
        waterFbm(vChannel * uSparkleScale * 1.7 + uSeed - vec2(uTime * uSparkleSpeed * 1.6, 7.1))
      );
      float glintFlicker = 0.55 + 0.45 * waterFbm(
        vChannel * uSparkleScale * 0.6 + uSeed - vec2(uTime * uSparkleSpeed * 2.0, 0.0) + vec2(0.0, 3.7)
      );
      float sparkleGlint = max(sparkleA, sparkleB) * glintFlicker;
      float glint = pow(facing, uGlintShine) * uGlintIntensity * mix(patches, sparkleGlint, uSparkleGlintShare);
      float patchAlpha = (1.0 - patches) * uPatchMix;
      vec3 patchShade = uPatchColor * patchAlpha;

      // Широкая маска пятен плёнки: масштаб и скорость намеренно не совпадают
      // с бликом, иначе пятна вспыхивают в одних и тех же кусках воды.
      float flicker = 0.55 + 0.45 * waterFbm(
        vChannel * uSparkleScale * 0.22
          + uSeed
          - vec2(mod(uTime * uSparkleSpeed, 4096.0) * 0.35, 0.0)
          + vec2(0.0, 3.7)
      );

      // Мелкие искры: независимые вспышки в ячейках. Сетку сносит течением,
      // поэтому искра не мигает на одном и том же месте.
      vec2 sparklePoint = vChannel * uSparkleScale - vec2(mod(uTime * uSparkleSpeed, 4096.0), 0.0);
      float sparkleFine = sparkleCells(sparklePoint, uTime, uSparklePulse, 0.982);
      float sparks = sparkleFine * uSparkleIntensity;

      // Пена: текстура вдоль уреза. Маска рвёт полосу на пятна, поэтому она
      // не читается приклеенной «мочалкой».
      float foamV = clamp(edgeDist / uFoamWidth, -1.0, 1.0) * 0.5 + 0.5;
      float foamTex = texture2D(
        uFoam,
        vec2(vChannel.x / uFoamPeriod - uTime * uFoamDrift, foamV)
      ).a;
      float foamMask = smoothstep(
        0.45,
        0.65,
        waterFbm(vChannel * uFoamMaskScale + uSeed - vec2(uTime * uFoamMaskSpeed, 0.0))
      );
      float foamBand = 1.0 - smoothstep(0.0, uFoamWidth, abs(edgeDist));
      float foamLine = 1.0 - smoothstep(0.0, uFoamLine, abs(edgeDist));
      float foam = foamTex * foamBand * (0.15 + 0.85 * foamMask) * uFoamAlpha
        + foamLine * uFoamLineAlpha;
      // Дождь сбивает пену и гасит её яркость.
      foam = clamp(foam * mix(1.0, 0.72, uRain), 0.0, 1.0);

      // Фейковое небо: слабое, чтобы река не превращалась в морскую гладь.
      float fresnel = pow(1.0 - normal.z, 3.0);
      float sky = uSkyIntensity * (0.25 + 0.75 * fresnel);
      // Мерцание широких пятен: быстрая маска меняет яркость плёнки, поэтому
      // пятна не ползут ровной волной. Модуляция внутри альфы — иначе у уреза
      // появился бы светящийся ореол.
      vec3 film = uSkyColor * sky * (0.3 + 0.9 * flicker);
      film *= mix(vec3(1.0), vec3(0.9, 0.96, 1.0), uRain);
      float alpha = clamp(uBaseAlpha + fresnel * 0.1, 0.0, 1.0) * waterMask;
      vec3 foamColor = uFoamColor * foam;
      // Светлый гребень круга идёт вне альфы, как блик: в альфе он стал бы
      // непрозрачной пеной, а не светом на воде.
      vec3 ringColor = uSunColor * min(rainRing.z, 1.0) * uRain * uRingGlint;
      outColor = vec4(
        film * alpha + uSunColor * (glint + sparks) + foamColor + patchShade + ringColor,
        clamp(alpha + foam + patchAlpha, 0.0, 1.0)
      );
    `,
  },
};

/** Параметры поверхности реки. */
export interface SceneRiverSurfaceOptions {
  /** Поле глубины: R — знаковая дистанция, G — силуэт. */
  field: Texture;
  /** Прямоугольник поля в единицах сцены. */
  fieldRect: [number, number, number, number];
  /** Масштаб знаковой дистанции в единицах сцены. */
  depthScale: number;
  /** Сколько ячеек шума кромки на единицу сцены. */
  edgeScale: number;
  /** Снос кромки вдоль русла, ячеек в секунду. */
  edgeSpeed: number;
  /** Крупная амплитуда кромки в единицах сцены. */
  edgeAmp: number;
  /** Мелкая амплитуда кромки в единицах сцены. */
  edgeFineAmp: number;
  /** Мягкость кромки в единицах сцены. */
  edgeSoft: number;
  /** Сдвиг узоров: разводит водоёмы между собой. */
  seed: [number, number];
  /** Скорость у берега и в центре. */
  flowBank: number;
  flowCenter: number;
  /** Волны нормалей: (масштаб, скорость, угол, амплитуда). */
  waveA: [number, number, number, number];
  waveB: [number, number, number, number];
  waveC: [number, number, number, number];
  /** Шаг конечных разностей градиента в единицах сцены. */
  waveEps: number;
  /** Наклон нормалей. */
  waveBump: number;
  /** 0…1: насколько мелкая волна видна на текущем зуме. */
  waveLod: number;
  /** Шумовые слои ряби: масштаб, скорость, сжатие и вес. */
  noiseScaleA: number;
  noiseSpeedA: number;
  noiseStretchA: number;
  noiseWeightA: number;
  noiseScaleB: number;
  noiseSpeedB: number;
  noiseStretchB: number;
  noiseWeightB: number;
  /** Сколько ячеек маски искр на единицу сцены. */
  sparkleScale: number;
  /** Снос маски искр, ячеек в секунду. */
  sparkleSpeed: number;
  /** Частота вспышек ячеек искр, герц. */
  sparklePulse: number;
  /** Яркость мелких искр. */
  sparkleIntensity: number;
  /** Резкость солнечного блика. */
  glintShine: number;
  /** Яркость солнечного блика. */
  glintIntensity: number;
  /** Доля старого слоя рваных бликов вместо блика по пятнам. */
  sparkleGlintShare: number;
  /**
   * Доля пятен в блике: 1 — узор пятен, 0 — блик по нормалям волн.
   *
   * Бурная вода живёт пятнами при выключенных волнах, спокойная — волнами
   * и более редкими пятнами.
   */
  patchShare: number;
  /** Сколько живёт одна генерация пятен, секунды. */
  patchLife: number;
  /** Растяжение узора вдоль русла: меньше единицы — пятна длиннее. */
  patchStretch: number;
  /** Во сколько раз быстрее узор едет вдоль русла. */
  patchSpeedScale: number;
  /** Плотность тёмного пятна: доля тени в самой тёмной точке. */
  patchMix: number;
  /** Во сколько раз крупнее узор пятен: меньше единицы — пятна крупнее. */
  patchScaleShare: number;
  /** Сколько генераций накладывается: 1 — одно, 2 — пара с перекрёстным гашением, 3 — плотный рисунок. */
  patchLayers: number;
  /** Цвет тени пятна. */
  patchColor: readonly [number, number, number];
  /** Текстура пены. */
  foam: Texture;
  /** Тайл пены вдоль русла, единицы сцены. */
  foamPeriod: number;
  /** Снос пены вдоль русла, доли тайла в секунду. */
  foamDrift: number;
  /** Сколько ячеек маски пены на единицу сцены. */
  foamMaskScale: number;
  /** Снос маски пены, ячеек в секунду. */
  foamMaskSpeed: number;
  /** Ширина пенной полосы от уреза, единицы сцены. */
  foamWidth: number;
  /** Плотность пены. */
  foamAlpha: number;
  /** Ширина слабой линии у уреза, единицы сцены. */
  foamLine: number;
  /** Плотность слабой линии. */
  foamLineAlpha: number;
  /** Цвет пены. */
  foamColor: readonly [number, number, number];
  /** Направление на солнце. */
  sun: readonly [number, number, number];
  /** Цвет блика. */
  sunColor: readonly [number, number, number];
  /** Цвет неба в отражении. */
  skyColor: readonly [number, number, number];
  /** Доля неба в поверхности. */
  skyIntensity: number;
  /** Сколько ячеек шумовой ряби дождя на единицу сцены. */
  rainScale: number;
  /** Снос шумовой ряби, ячеек в секунду. */
  rainSpeed: number;
  /** Наклон нормалей от шумовой ряби. */
  rainBump: number;
  /** Сколько ячеек сетки кругов на единицу сцены. */
  ringScale: number;
  /** Частота ударов капель, циклов в секунду. */
  ringSpeed: number;
  /** Наклон нормалей от кругов на воде. */
  ringBump: number;
  /** Яркость светлого гребня круга. */
  ringGlint: number;
  /** Базовая прозрачность плёнки воды. */
  baseAlpha: number;
  /** SDF оснований предметов: пена и рябь по форме их непроходимой площадки. */
  obstacleField: SceneWaterObstacleField;
  /** Единиц сцены на ипари. */
  obstacleScale: number;
  /** Есть ли хоть одно основание. */
  obstacleEnabled: boolean;
}

/** Шейдер поверхности реки. */
export class SceneRiverSurfaceShader {
  private readonly program = compileHighShaderGlProgram({
    name: 'water-river-surface',
    bits: [localUniformBitGl, roundPixelsBitGl, SURFACE_BIT],
  });

  /** Поверхность реки: шейдер, обновление времени и применение стиля. */
  create(options: SceneRiverSurfaceOptions): {
    shader: Shader;
    update(seconds: number): void;
    applyStyle(style: SceneStyle): void;
  } {
    const uniforms = new UniformGroup({
      uFieldRect: { value: new Float32Array(options.fieldRect), type: 'vec4<f32>' },
      uDepthScale: { value: options.depthScale, type: 'f32' },
      uEdgeScale: { value: options.edgeScale, type: 'f32' },
      uEdgeSpeed: { value: options.edgeSpeed, type: 'f32' },
      uEdgeAmp: { value: options.edgeAmp, type: 'f32' },
      uEdgeFineAmp: { value: options.edgeFineAmp, type: 'f32' },
      uEdgeSoft: { value: options.edgeSoft, type: 'f32' },
      uSeed: { value: new Float32Array(options.seed), type: 'vec2<f32>' },
      uTime: { value: 0, type: 'f32' },
      uFlowBank: { value: options.flowBank, type: 'f32' },
      uFlowCenter: { value: options.flowCenter, type: 'f32' },
      uWaveA: { value: new Float32Array(options.waveA), type: 'vec4<f32>' },
      uWaveB: { value: new Float32Array(options.waveB), type: 'vec4<f32>' },
      uWaveC: { value: new Float32Array(options.waveC), type: 'vec4<f32>' },
      uWaveEps: { value: options.waveEps, type: 'f32' },
      uWaveBump: { value: options.waveBump, type: 'f32' },
      uWaveLod: { value: options.waveLod, type: 'f32' },
      uNoiseScaleA: { value: options.noiseScaleA, type: 'f32' },
      uNoiseSpeedA: { value: options.noiseSpeedA, type: 'f32' },
      uNoiseStretchA: { value: options.noiseStretchA, type: 'f32' },
      uNoiseWeightA: { value: options.noiseWeightA, type: 'f32' },
      uNoiseScaleB: { value: options.noiseScaleB, type: 'f32' },
      uNoiseSpeedB: { value: options.noiseSpeedB, type: 'f32' },
      uNoiseStretchB: { value: options.noiseStretchB, type: 'f32' },
      uNoiseWeightB: { value: options.noiseWeightB, type: 'f32' },
      uSparkleScale: { value: options.sparkleScale, type: 'f32' },
      uSparkleSpeed: { value: options.sparkleSpeed, type: 'f32' },
      uSparklePulse: { value: options.sparklePulse, type: 'f32' },
      uSparkleIntensity: { value: options.sparkleIntensity, type: 'f32' },
      uGlintShine: { value: options.glintShine, type: 'f32' },
      uGlintIntensity: { value: options.glintIntensity, type: 'f32' },
      uSparkleGlintShare: { value: options.sparkleGlintShare, type: 'f32' },
      uPatchShare: { value: options.patchShare, type: 'f32' },
      uPatchLife: { value: options.patchLife, type: 'f32' },
      uPatchStretch: { value: options.patchStretch, type: 'f32' },
      uPatchSpeedScale: { value: options.patchSpeedScale, type: 'f32' },
      uPatchMix: { value: options.patchMix, type: 'f32' },
      uPatchScaleShare: { value: options.patchScaleShare, type: 'f32' },
      uPatchLayers: { value: options.patchLayers, type: 'f32' },
      uPatchColor: { value: new Float32Array(options.patchColor), type: 'vec3<f32>' },
      uFoamPeriod: { value: options.foamPeriod, type: 'f32' },
      uFoamDrift: { value: options.foamDrift, type: 'f32' },
      uFoamMaskScale: { value: options.foamMaskScale, type: 'f32' },
      uFoamMaskSpeed: { value: options.foamMaskSpeed, type: 'f32' },
      uFoamWidth: { value: options.foamWidth, type: 'f32' },
      uFoamAlpha: { value: options.foamAlpha, type: 'f32' },
      uFoamLine: { value: options.foamLine, type: 'f32' },
      uFoamLineAlpha: { value: options.foamLineAlpha, type: 'f32' },
      uFoamColor: { value: new Float32Array(options.foamColor), type: 'vec3<f32>' },
      uSun: { value: new Float32Array(options.sun), type: 'vec3<f32>' },
      uSunColor: { value: new Float32Array(options.sunColor), type: 'vec3<f32>' },
      uSkyColor: { value: new Float32Array(options.skyColor), type: 'vec3<f32>' },
      uSkyIntensity: { value: options.skyIntensity, type: 'f32' },
      uRain: { value: 0, type: 'f32' },
      uRainScale: { value: options.rainScale, type: 'f32' },
      uRainSpeed: { value: options.rainSpeed, type: 'f32' },
      uRainBump: { value: options.rainBump, type: 'f32' },
      uRingScale: { value: options.ringScale, type: 'f32' },
      uRingSpeed: { value: options.ringSpeed, type: 'f32' },
      uRingBump: { value: options.ringBump, type: 'f32' },
      uRingGlint: { value: options.ringGlint, type: 'f32' },
      uBaseAlpha: { value: options.baseAlpha, type: 'f32' },
      uObstacleRect: {
        value: new Float32Array([
          options.obstacleField.bounds.x,
          options.obstacleField.bounds.y,
          options.obstacleField.bounds.width,
          options.obstacleField.bounds.height,
        ]),
        type: 'vec4<f32>',
      },
      uObstacleDistanceScale: { value: options.obstacleField.distanceScale, type: 'f32' },
      uObstacleScale: { value: options.obstacleScale, type: 'f32' },
      uObstacleEnabled: { value: options.obstacleEnabled ? 1 : 0, type: 'f32' },
    });
    const shader = new Shader({
      glProgram: this.program,
      resources: {
        surfaceUniforms: uniforms,
        uField: options.field.source,
        uFoam: options.foam.source,
        uObstacleField: options.obstacleField.data.source,
      },
    });

    const baseGlint = options.glintIntensity;
    const baseSky = options.skyIntensity;

    return {
      shader,
      update: (seconds: number): void => {
        uniforms.uniforms.uTime = seconds;
      },
      applyStyle: (style: SceneStyle): void => {
        const lighting = SCENE_LIGHTING_PRESETS[style.lighting] ?? SCENE_LIGHTING_PRESETS.day;
        const weather = SCENE_WEATHER_PRESETS[style.weather] ?? SCENE_WEATHER_PRESETS.none;
        uniforms.uniforms.uSun = new Float32Array(lighting.sun);
        uniforms.uniforms.uSunColor = new Float32Array(lighting.sunColor);
        uniforms.uniforms.uSkyColor = new Float32Array(lighting.skyColor);
        uniforms.uniforms.uSkyIntensity = baseSky * lighting.skyIntensityShare;
        uniforms.uniforms.uGlintIntensity = baseGlint * lighting.glintShare * weather.glintShare;
        uniforms.uniforms.uRain = style.weather === 'rain' ? 1 : 0;
        uniforms.uniforms.uRainBump = weather.rippleBump;
        uniforms.uniforms.uRingBump = weather.ringBump;
        uniforms.uniforms.uRingGlint = weather.ringGlint;
      },
    };
  }
}
