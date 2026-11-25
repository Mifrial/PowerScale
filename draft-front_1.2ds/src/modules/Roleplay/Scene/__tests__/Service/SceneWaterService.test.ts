import type { Mesh } from 'pixi.js';
import { Container } from 'pixi.js';
import { describe, expect, it } from 'vitest';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import { SCENE_LIGHTING_PRESETS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_LIGHTING_PRESETS';
import { SCENE_WATER_LIGHT } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_LIGHT';
import { RIVER_WATER_MOODS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_RIVER';
import { SCENE_WEATHER_PRESETS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WEATHER_PRESETS';
import type { RiverWaterMood } from '@/modules/Roleplay/Scene/Enum/RiverWaterMood';
import { SceneCurveService } from '@/modules/Roleplay/Scene/Service/SceneCurveService';
import { SceneRibbonService } from '@/modules/Roleplay/Scene/Service/SceneRibbonService';
import { SceneWaterService } from '@/modules/Roleplay/Scene/Service/SceneWaterService';

interface RibbonWaterGeometry {
  positions: Float32Array;
  along: Float32Array;
  across: Float32Array;
  indices: Uint32Array;
}

const curves = new SceneCurveService();
const ribbons = new SceneRibbonService(curves);
const water = new SceneWaterService({} as never);
const geometryOf = (
  water as unknown as {
    ribbonGeometry(shape: SceneShape, zoom: number, expand: number, endPads: [number, number]): RibbonWaterGeometry;
  }
).ribbonGeometry.bind(water);
const riverMoodOf = (
  water as unknown as {
    riverMoodOf(element: SceneElement): RiverWaterMood;
  }
).riverMoodOf.bind(water);

/** Дуга окружности: ровная кривизна заданного радиуса. */
function arc(radius: number, width: number, steps = 64): { points: ScenePoint[]; widths: number[] } {
  const points: ScenePoint[] = [];
  const widths: number[] = [];
  for (let index = 0; index <= steps; index += 1) {
    const angle = (Math.PI / 2) * (index / steps);
    points.push([radius * Math.cos(angle), radius * Math.sin(angle)]);
    widths.push(width);
  }

  return { points, widths };
}

describe('SceneWaterService ribbon geometry', () => {
  it('делит полосу на колонки поперёк русла', () => {
    const { points, widths } = arc(50, 150);
    const shape: SceneShape = { type: 'path', points, widths };
    const geometry = geometryOf(shape, 0.8, 0, [0, 0]);
    const ribbon = ribbons.geometry(points, [], widths, 0.5);
    const stride = geometry.across.length / ribbon.center.length;

    // Полоса из двух вершин на ряд даёт квады шириной во всю реку: их
    // диагонали идут через всё русло и читаются переломом узора.
    expect(stride).toBeGreaterThan(4);
    expect(geometry.positions.length).toBe(ribbon.center.length * stride * 2);
    expect(geometry.indices.length).toBe((ribbon.center.length - 1) * (stride - 1) * 6);
  });

  it('берёт поперечную координату по фактическому выносу кромки, а не по полуширине', () => {
    // Дуга радиусом 50 при полуширине 75: внутренний край ограничен
    // кривизной, и полная полуширина к нему уже не относится.
    const radius = 50;
    const width = 150;
    const expand = 25;
    const { points, widths } = arc(radius, width);
    const shape: SceneShape = { type: 'path', points, widths };
    const geometry = geometryOf(shape, 0.8, expand, [0, 0]);
    const ribbon = ribbons.geometry(points, [], widths, 0.5);
    const stride = geometry.across.length / ribbon.center.length;

    // Инвариант: `across` — это расстояние от точки до осевой в мире.
    // Совпадение масштаба важно шейдеру: по этой координате считаются волны,
    // каустика и профиль течения, и ошибка на изгибе даёт поперечные полосы.
    for (let row = 0; row < ribbon.center.length; row += 1) {
      const center = ribbon.center[row];
      for (let column = 0; column < stride; column += 1) {
        const vertex = row * stride + column;
        const offset = Math.hypot(
          geometry.positions[vertex * 2] - center[0],
          geometry.positions[vertex * 2 + 1] - center[1],
        );
        expect(Math.abs(geometry.across[vertex])).toBeCloseTo(offset, 4);
      }
    }

    const middle = Math.floor(ribbon.center.length / 2) * stride;
    const inner = Math.abs(geometry.across[middle]);
    const outer = Math.abs(geometry.across[middle + stride - 1]);
    // Полуширина плюс запас — 100. Внутренний край ближе: иначе узор воды
    // сжимался бы вдвое на внутренней половине поворота.
    expect(outer).toBeGreaterThan(width / 2 + expand - 1);
    expect(inner).toBeLessThan(width / 2);
  });

  it('держит длину по осевой одинаковой для обоих берегов', () => {
    const points: ScenePoint[] = [
      [0, 0],
      [40, 0],
      [40, 60],
    ];
    const widths = [200, 200, 200];
    const geometry = geometryOf({ type: 'path', points, widths }, 0.8, 0, [0, 0]);
    const ribbon = ribbons.geometry(points, [], widths, 0.5);
    const stride = geometry.along.length / ribbon.center.length;

    for (let row = 0; row < ribbon.center.length; row += 1) {
      const first = geometry.along[row * stride];
      for (let column = 1; column < stride; column += 1) {
        expect(geometry.along[row * stride + column]).toBeCloseTo(first, 6);
      }
    }
  });
});

describe('SceneWaterService: кипение у кромки', () => {
  const foam = { width: 64, height: 64, source: { resource: {} } } as never;

  it('без слоя воды полосы нет', () => {
    const service = new SceneWaterService({ texture: () => foam } as never);

    expect(
      service.paintEdgeFoam(undefined, { left: -10, right: 10, lineAt: () => 0, seed: 1, resolution: 64 }),
    ).toBeNull();
  });

  it('идёт по линии воды и сужается к бокам камня', () => {
    const service = new SceneWaterService({ texture: () => foam } as never);
    const layer = new Container();
    const node = service.paintEdgeFoam(layer, {
      left: -20,
      right: 20,
      lineAt: (x) => Math.sin(x * 0.4) * 2,
      seed: 7,
      resolution: 64,
    });

    expect(node).not.toBeNull();
    const mesh = layer.children[0] as Mesh;
    const positions = mesh.geometry.positions;
    const steps = positions.length / 4;
    // Верх полосы лежит на волнистой линии, низ — ниже неё.
    const middle = Math.floor(steps / 2);
    expect(positions[1]).toBeCloseTo(Math.sin(-20 * 0.4) * 2, 4);
    expect(positions[middle * 4 + 1]).toBeCloseTo(Math.sin(positions[middle * 4] * 0.4) * 2, 4);
    expect(positions[middle * 4 + 3]).toBeGreaterThan(positions[middle * 4 + 1]);
    // У краёв полоса сходит на нет: кипение не обрывается ровной стенкой.
    const lastTop = positions[(steps - 1) * 4 + 1];
    const lastBottom = positions[(steps - 1) * 4 + 3];
    expect(Math.abs(lastBottom - lastTop)).toBeLessThan(0.01);
  });

  it('сдвигает узор вдоль кромки со временем', () => {
    const service = new SceneWaterService({ texture: () => foam } as never);
    const layer = new Container();
    const node = service.paintEdgeFoam(layer, {
      left: -20,
      right: 20,
      lineAt: () => 0,
      seed: 7,
      resolution: 64,
    });
    const mesh = layer.children[0] as Mesh;
    const before = mesh.geometry.uvs[0];

    node?.update(1.5);

    expect(mesh.geometry.uvs[0]).not.toBeCloseTo(before, 4);
  });
});

describe('SceneWaterService: настроение реки', () => {
  it('берёт пресет из свойства элемента воды', () => {
    const element = { props: { riverMood: 'calm' } } as SceneElement;

    expect(riverMoodOf(element)).toBe('calm');
  });

  it('без свойства остаётся бурной, как в старых сценах', () => {
    const element = { props: {} } as SceneElement;

    expect(riverMoodOf(element)).toBe('storm');
  });

  it('сохраняет пятна в спокойной воде, но замедляет их', () => {
    expect(RIVER_WATER_MOODS.calm.patchShare).toBe(1);
    expect(RIVER_WATER_MOODS.calm.patchSpeedScale).toBeLessThan(RIVER_WATER_MOODS.storm.patchSpeedScale);
    expect(RIVER_WATER_MOODS.calm.patchLifeShare).toBeGreaterThan(RIVER_WATER_MOODS.storm.patchLifeShare);
    expect(RIVER_WATER_MOODS.calm.patchLayers).toBeLessThan(RIVER_WATER_MOODS.storm.patchLayers);
    expect(RIVER_WATER_MOODS.calm.patchScaleShare).toBeLessThan(RIVER_WATER_MOODS.storm.patchScaleShare);
    expect(RIVER_WATER_MOODS.calm.sparkleGlintShare).toBeGreaterThan(RIVER_WATER_MOODS.storm.sparkleGlintShare);
    expect(RIVER_WATER_MOODS.calm.ambientShare).toBeLessThan(RIVER_WATER_MOODS.storm.ambientShare);
  });

  it('оставляет дневной свет прежним, а сумерки и ночь делают темнее', () => {
    expect(SCENE_LIGHTING_PRESETS.day.sun).toEqual(SCENE_WATER_LIGHT.sun);
    expect(SCENE_LIGHTING_PRESETS.day.sunColor).toEqual(SCENE_WATER_LIGHT.sunColor);
    expect(SCENE_LIGHTING_PRESETS.day.skyColor).toEqual(SCENE_WATER_LIGHT.skyColor);
    expect(SCENE_LIGHTING_PRESETS.dusk.glintShare).toBeLessThan(SCENE_LIGHTING_PRESETS.day.glintShare);
    expect(SCENE_LIGHTING_PRESETS.night.glintShare).toBeLessThan(SCENE_LIGHTING_PRESETS.dusk.glintShare);
    expect(SCENE_LIGHTING_PRESETS.night.worldBrightness).toBeLessThan(SCENE_LIGHTING_PRESETS.dusk.worldBrightness);
  });

  it('сумерки темнее дня, а не насыщеннее', () => {
    expect(SCENE_LIGHTING_PRESETS.dusk.worldBrightness).toBeLessThan(SCENE_LIGHTING_PRESETS.day.worldBrightness);
    expect(SCENE_LIGHTING_PRESETS.dusk.worldSaturation).toBeLessThan(SCENE_LIGHTING_PRESETS.day.worldSaturation);
    expect(SCENE_LIGHTING_PRESETS.dusk.rainAlphaShare).toBeLessThan(SCENE_LIGHTING_PRESETS.day.rainAlphaShare);
  });

  it('сумерки не уходят в красный: тон мира близок к нейтральному', () => {
    const tint = SCENE_LIGHTING_PRESETS.dusk.worldTint;
    const red = (tint >> 16) & 0xff;
    const blue = tint & 0xff;

    expect(red - blue).toBeLessThan(40);
  });

  it('дождь приглушает блики и включает рябь с кругами, а без эффекта их нет', () => {
    expect(SCENE_WEATHER_PRESETS.rain.glintShare).toBeLessThan(SCENE_WEATHER_PRESETS.none.glintShare);
    expect(SCENE_WEATHER_PRESETS.rain.rippleBump).toBeGreaterThan(0);
    expect(SCENE_WEATHER_PRESETS.rain.ringBump).toBeGreaterThan(0);
    expect(SCENE_WEATHER_PRESETS.rain.ringGlint).toBeGreaterThan(0);
    expect(SCENE_WEATHER_PRESETS.none.rippleBump).toBe(0);
    expect(SCENE_WEATHER_PRESETS.none.ringBump).toBe(0);
    expect(SCENE_WEATHER_PRESETS.none.ringGlint).toBe(0);
    expect(SCENE_WEATHER_PRESETS.none.dropCount).toBe(0);
    expect(SCENE_WEATHER_PRESETS.rain.dropCount).toBeGreaterThan(0);
    expect(SCENE_WEATHER_PRESETS.rain.dropAlpha).toBeLessThan(0.2);
  });
});
