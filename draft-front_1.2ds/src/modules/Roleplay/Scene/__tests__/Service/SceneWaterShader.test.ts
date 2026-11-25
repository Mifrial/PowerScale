import { Texture, TextureSource } from 'pixi.js';
import { describe, expect, it } from 'vitest';
import { SceneWaterBodyShader } from '@/modules/Roleplay/Scene/Service/SceneWaterBodyShader';
import type { SceneWaterBodyOptions } from '@/modules/Roleplay/Scene/Service/SceneWaterBodyShader';
import { SceneWaterSurfaceShader } from '@/modules/Roleplay/Scene/Service/SceneWaterSurfaceShader';
import { SceneRiverBodyShader } from '@/modules/Roleplay/Scene/Service/SceneRiverBodyShader';
import type { SceneRiverBodyOptions } from '@/modules/Roleplay/Scene/Service/SceneRiverBodyShader';
import { SceneRiverSurfaceShader } from '@/modules/Roleplay/Scene/Service/SceneRiverSurfaceShader';
import type { SceneRiverSurfaceOptions } from '@/modules/Roleplay/Scene/Service/SceneRiverSurfaceShader';
import type { SceneWaterSurfaceOptions } from '@/modules/Roleplay/Scene/Service/SceneWaterSurfaceShader';
import type { SceneWaterObstacleField } from '@/modules/Roleplay/Scene/Dto/SceneWaterObstacleField';

const obstacleField = (): SceneWaterObstacleField => ({
  bounds: { x: 0, y: 0, width: 1, height: 1 },
  distanceScale: 1,
  data: Texture.WHITE,
});

const bodyOptions = (): SceneWaterBodyOptions => ({
  field: Texture.WHITE,
  fieldRect: [0, 0, 100, 100],
  depthScale: 50,
  edgeScale: 0.02,
  edgeSpeed: 0.03,
  edgeAmp: 8,
  edgeFineAmp: 2,
  edgeSoft: 1,
  washAmp: 5,
  washRate: 0.8,
  washFreq: 0.05,
  wetWidth: 14,
  wetScale: 0.03,
  wetColor: [0.4, 0.4, 0.4],
  wetAlpha: 0.35,
  spillColor: [0.3, 0.5, 0.55],
  spillMix: 0.9,
  bed: Texture.WHITE,
  bedPeriod: 96,
  bedShift: [0, 0],
  bedTint: [1, 1, 1],
  sand: Texture.WHITE,
  sandPeriod: 64,
  sandShift: [0, 0],
  pebbleScale: 0.02,
  pebbleBase: 0.2,
  pebbleMix: 0.8,
  bedFade: 10,
  shallowColor: [1, 1, 1],
  shallowMix: 0.5,
  deepColor: [0, 0, 0],
  absorb: 70,
  refraction: 10,
  noiseScale: 0.01,
  noiseStretch: 2,
  noiseSpeed: 0.1,
  lod: 1,
  swellScale: 0.002,
  swellSpeed: 0.02,
  swellLod: 1,
  rippleScale: 0.03,
  rippleSpeed: 0.1,
  rippleLod: 1,
  seed: [1, 2],
  causticsScale: 0.1,
  causticsLine: 0.2,
  causticsAlpha: 0.5,
  causticsLod: 1,
  causticsColor: [1, 1, 1],
  causticsFlow: [0.1, 0],
  causticsShift: 1,
  causticsScale2: 0.01,
  causticsLine2: 0.2,
  causticsAlpha2: 0.1,
  causticsLod2: 1,
  causticsFlow2: [0.05, 0.01],
  causticsAngle2: 0.6,
  causticsDetail: 0.25,
  causticsLens: 0.08,
  deepMix: 0.88,
  poolScale: 0.01,
  poolMix: 0.2,
  toneScale: 0.01,
  toneSpeed: 0.02,
  toneMix: 0.06,
  obstacleField: obstacleField(),
  obstacleScale: 64,
  obstacleEnabled: false,
});

const surfaceOptions = (): SceneWaterSurfaceOptions => ({
  field: Texture.WHITE,
  fieldRect: [0, 0, 100, 100],
  depthScale: 50,
  edgeScale: 0.02,
  edgeSpeed: 0.03,
  edgeAmp: 8,
  edgeFineAmp: 2,
  edgeSoft: 1,
  washAmp: 5,
  washRate: 0.8,
  washFreq: 0.05,
  seed: [1, 2],
  noiseScale: 0.01,
  noiseStretch: 2,
  noiseSpeed: 0.1,
  lod: 1,
  swellScale: 0.002,
  swellSpeed: 0.02,
  swellLod: 1,
  rippleScale: 0.03,
  rippleSpeed: 0.1,
  rippleLod: 1,
  rippleBump: 0.4,
  bump: 0.5,
  glintScale: 0.01,
  glintSpeed: 0.1,
  foamScale: 0.03,
  foamSpeed: 0.1,
  foamWidth: 12,
  foamAlpha: 0.7,
  foamLine: 1.3,
  foamLineAlpha: 0.35,
  foamColor: [1, 1, 1],
  sun: [0, 0, 1],
  sunColor: [1, 1, 1],
  sheenShine: 18,
  sheenIntensity: 0.3,
  glintShine: 110,
  glintIntensity: 0.9,
  skyColor: [1, 1, 1],
  skyIntensity: 0.5,
  rainScale: 0.06,
  rainSpeed: 2.4,
  rainBump: 0.35,
  ringScale: 0.08,
  ringSpeed: 1.1,
  ringBump: 0.12,
  ringGlint: 0.12,
  baseAlpha: 0.1,
  obstacleField: obstacleField(),
  obstacleScale: 64,
  obstacleEnabled: false,
});

const riverBodyOptions = (): SceneRiverBodyOptions => ({
  field: Texture.WHITE,
  fieldRect: [0, 0, 100, 100],
  depthScale: 50,
  edgeScale: 0.02,
  edgeSpeed: 0.03,
  edgeAmp: 8,
  edgeFineAmp: 0,
  edgeSoft: 1,
  wetWidth: 14,
  wetScale: 0.03,
  wetColor: [0.4, 0.4, 0.4],
  wetAlpha: 0.5,
  spillColor: [0.3, 0.5, 0.55],
  spillMix: 1,
  bed: Texture.WHITE,
  bedPeriod: 96,
  bedShift: [0, 0],
  bedTint: [1, 1, 1],
  sand: Texture.WHITE,
  sandPeriod: 64,
  sandShift: [0, 0],
  pebbleScale: 0.02,
  pebbleBase: 0.2,
  pebbleMix: 0.8,
  bedFade: 10,
  shallowColor: [1, 1, 1],
  shallowMix: 0.5,
  deepColor: [0, 0, 0],
  absorb: 70,
  shoal: 10,
  refraction: 10,
  flowBank: 0.35,
  flowCenter: 1,
  waveA: [0.01, 0.1, 0.15, 0.6],
  waveB: [0.02, 0.2, -0.25, 0.4],
  waveC: [0.04, 0.3, 0.4, 0.25],
  waveEps: 1,
  waveBump: 0.9,
  waveShade: 0.05,
  waveLod: 1,
  noiseScaleA: 0.01,
  noiseSpeedA: 0.1,
  noiseStretchA: 2.4,
  noiseWeightA: 0.55,
  noiseScaleB: 0.02,
  noiseSpeedB: 0.2,
  noiseStretchB: 1.8,
  noiseWeightB: 0.4,
  shadeScale: 0.01,
  shadeSpeed: 0.1,
  flickerScale: 0.02,
  flickerSpeed: 0.1,
  flickerMix: 0.6,
  seed: [1, 2],
  causticsScale: 0.1,
  causticsLine: 0.2,
  causticsAlpha: 0.01,
  causticsLod: 1,
  causticsColor: [1, 1, 1],
  causticsFlow: [0.1, 0],
  causticsShift: 1,
  causticsStretch: 3,
  causticsScale2: 0.01,
  causticsLine2: 0.2,
  causticsAlpha2: 0.01,
  causticsLod2: 1,
  causticsFlow2: [0.05, 0.01],
  causticsAngle2: 0.6,
  causticsDetail: 0.25,
  causticsLens: 0.08,
  deepMix: 0.84,
  poolScale: 0.01,
  poolMix: 0.2,
  toneScale: 0.01,
  toneSpeed: 0.02,
  toneMix: 0.06,
  obstacleField: obstacleField(),
  obstacleScale: 64,
  obstacleEnabled: false,
});

const riverSurfaceOptions = (): SceneRiverSurfaceOptions => ({
  field: Texture.WHITE,
  fieldRect: [0, 0, 100, 100],
  depthScale: 50,
  edgeScale: 0.02,
  edgeSpeed: 0.03,
  edgeAmp: 8,
  edgeFineAmp: 0,
  edgeSoft: 1,
  seed: [1, 2],
  flowBank: 0.35,
  flowCenter: 1,
  waveA: [0.01, 0.1, 0.15, 0.6],
  waveB: [0.02, 0.2, -0.25, 0.4],
  waveC: [0.04, 0.3, 0.4, 0.25],
  waveEps: 1,
  waveBump: 0.9,
  waveLod: 1,
  noiseScaleA: 0.01,
  noiseSpeedA: 0.1,
  noiseStretchA: 2.4,
  noiseWeightA: 0.55,
  noiseScaleB: 0.02,
  noiseSpeedB: 0.2,
  noiseStretchB: 1.8,
  noiseWeightB: 0.4,
  sparkleScale: 0.03,
  sparkleSpeed: 0.1,
  sparklePulse: 6,
  sparkleIntensity: 1.2,
  glintShine: 44,
  glintIntensity: 0.55,
  sparkleGlintShare: 0,
  patchShare: 1,
  patchLife: 1.5,
  patchStretch: 0.72,
  patchSpeedScale: 5,
  patchMix: 0.22,
  patchScaleShare: 1,
  patchLayers: 3,
  patchColor: [0.05, 0.2, 0.28],
  foam: Texture.WHITE,
  foamPeriod: 160,
  foamDrift: 0.06,
  foamMaskScale: 0.01,
  foamMaskSpeed: 0.001,
  foamWidth: 22,
  foamAlpha: 0.75,
  foamLine: 2.5,
  foamLineAlpha: 0.25,
  foamColor: [1, 1, 1],
  sun: [0, 0, 1],
  sunColor: [1, 1, 1],
  skyColor: [1, 1, 1],
  skyIntensity: 0.2,
  rainScale: 0.06,
  rainSpeed: 2.4,
  rainBump: 0.35,
  ringScale: 0.08,
  ringSpeed: 1.1,
  ringBump: 0.12,
  ringGlint: 0.12,
  baseAlpha: 0.04,
  obstacleField: obstacleField(),
  obstacleScale: 64,
  obstacleEnabled: false,
});

describe('шейдеры воды', () => {
  it('отдаёт сэмплеры как TextureSource, иначе Pixi их не привяжет', () => {
    const body = new SceneWaterBodyShader().create(bodyOptions());
    const surface = new SceneWaterSurfaceShader().create(surfaceOptions());

    // GL-синхронизация Pixi биндит только TextureSource и TextureView:
    // обёртка Texture молча пропускается, и сэмплер остаётся пустым.
    expect(body.shader.resources.uField).toBeInstanceOf(TextureSource);
    expect(body.shader.resources.uBed).toBeInstanceOf(TextureSource);
    expect(body.shader.resources.uSand).toBeInstanceOf(TextureSource);
    expect(surface.shader.resources.uField).toBeInstanceOf(TextureSource);
  });

  it('речные шейдеры отдают сэмплеры песка и пены', () => {
    const body = new SceneRiverBodyShader().create(riverBodyOptions());
    const surface = new SceneRiverSurfaceShader().create(riverSurfaceOptions());

    expect(body.shader.resources.uField).toBeInstanceOf(TextureSource);
    expect(body.shader.resources.uBed).toBeInstanceOf(TextureSource);
    expect(body.shader.resources.uSand).toBeInstanceOf(TextureSource);
    expect(surface.shader.resources.uField).toBeInstanceOf(TextureSource);
    expect(surface.shader.resources.uFoam).toBeInstanceOf(TextureSource);
  });

  it('пятна реки затемняют воду и сменяются тремя генерациями', () => {
    const surface = new SceneRiverSurfaceShader().create(riverSurfaceOptions());
    const program = (surface.shader as unknown as { glProgram: { fragment: unknown } }).glProgram;
    const source = String(program.fragment);

    // Три генерации со сдвигом в треть жизни: одно пятно в силе, одно
    // набирает, одно уходит. Смешивать по амплитуде нельзя — среднее рисунков
    // бледнее каждого, и река мерцает; берём ярчайшее из трёх. Узор работает в
    // две стороны: сильные места дают блик, слабые — мягкую тень.
    expect(source).toContain('patchGeneration');
    expect(source).toContain('uPatchLife');
    expect(source).toContain('patchRise');
    expect(source).toContain('patchFall');
    expect(source).toContain('patchAlpha');
    expect(source).toContain('glint');
    expect(source.match(/max\(/g)?.length ?? 0).toBeGreaterThanOrEqual(2);
  });

  it('держит искажение волн статичным и сносит их одной скоростью по ширине', () => {
    const surface = new SceneRiverSurfaceShader().create(riverSurfaceOptions());
    const body = new SceneRiverBodyShader().create(riverBodyOptions());
    const surfaceSource = String(
      (surface.shader as unknown as { glProgram: { fragment: unknown } }).glProgram.fragment,
    );
    const bodySource = String((body.shader as unknown as { glProgram: { fragment: unknown } }).glProgram.fragment);

    for (const source of [surfaceSource, bodySource]) {
      // Искажение фазы — фиксированная фаза шума, а не сдвиг по времени:
      // иначе рисунок полос прогрессировал и через полминуты выглядел иначе.
      expect(source).toContain('vec2(0.9, 0.0)');
      expect(source).not.toContain('time * 0.03');
      // Профиль течения не должен задавать скорость волн: иначе гребни у
      // берега и в центре едут по-разному и полосы растягиваются.
      expect(source).toContain('float flow = mix(uFlowBank, uFlowCenter, 0.5);');
    }
  });

  it('не деградирует на длинной дистанции: хеш по модулю и снос от рождения генерации', () => {
    const surface = new SceneRiverSurfaceShader().create(riverSurfaceOptions());
    const body = new SceneRiverBodyShader().create(riverBodyOptions());
    const surfaceSource = String(
      (surface.shader as unknown as { glProgram: { fragment: unknown } }).glProgram.fragment,
    );
    const bodySource = String((body.shader as unknown as { glProgram: { fragment: unknown } }).glProgram.fragment);

    // Синус от больших аргументов через час работы терял точность: генерации
    // становились почти одинаковыми и наложением давали длинные полосы.
    expect(surfaceSource).toContain('mod(value, 4096.0)');
    // Снос пятен считается от возраста генерации, а не от начала сцены.
    expect(surfaceSource).toContain('float drift = age * speed;');
    expect(surfaceSource).toContain('patchGeneration(patchSlot, vChannel, patchAge)');
    // Плёнка и искры тоже не тянут смещение от t=0.
    expect(surfaceSource).toContain('mod(uTime * uSparkleSpeed, 4096.0)');
    // Волны в бурной воде выключены: наклон не считается на каждом пикселе.
    expect(bodySource).toContain('if (uWaveLod > 0.001) {');
    expect(surfaceSource).toContain('if (uWaveLod > 0.001) {');
  });
});
