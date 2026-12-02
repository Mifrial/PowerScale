import type { MapAreaEdit } from '@/modules/Roleplay/Map/Dto/MapAreaEdit';
import type { MapCityArea } from '@/modules/Roleplay/Map/Dto/MapCityArea';
import type { MapCityShape } from '@/modules/Roleplay/Map/Dto/MapCityShape';
import type { MapCityDefaults } from '@/modules/Roleplay/Map/Dto/MapCityDefaults';
import type { MapCityStampInput } from '@/modules/Roleplay/Map/Dto/MapCityStampInput';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import { MAP_CITY } from '@/modules/Roleplay/Map/Constant/Map/MAP_CITY';
import { decorFromSet } from '@/modules/Roleplay/Map/Constant/Map/MAP_DECOR';

const TAU = Math.PI * 2;

/**
 * Штамп города: строит обычные области, а не отдельный тип сущности.
 *
 * Пятно живёт в мировых координатах, стены — кольцевые ленты с разрывами
 * ворот. Всё можно править полигоном после вставки; повторный штамп — один
 * шаг истории.
 */
export class MapCityStampService {
  /** Стартовый размер и состав города по иконке узла. */
  defaults(icon: string): MapCityDefaults {
    switch (icon) {
      case 'mdi-city':
        return { radius: 55, irregularity: 12, rings: 1, gates: 4, citadel: true, suburb: true, density: 150 };
      case 'mdi-home-city-outline':
        return { radius: 38, irregularity: 14, rings: 1, gates: 3, citadel: false, suburb: true, density: 130 };
      case 'mdi-home-group':
        return { radius: 24, irregularity: 18, rings: 0, gates: 2, citadel: false, suburb: false, density: 90 };
      case 'mdi-castle':
        return { radius: 32, irregularity: 10, rings: 1, gates: 2, citadel: true, suburb: false, density: 110 };
      case 'mdi-shield-home':
        return { radius: 26, irregularity: 10, rings: 1, gates: 2, citadel: false, suburb: false, density: 80 };
      default:
        return { radius: 45, irregularity: 14, rings: 1, gates: 3, citadel: false, suburb: true, density: 110 };
    }
  }

  /** Строит области города; порядок массива задаёт порядок наложения. */
  build(input: MapCityStampInput): MapCityArea[] {
    const radius = clamp(input.radius, 16, 240);
    const irregularity = clamp(input.irregularity, 0, 40);
    const rings = Math.round(clamp(input.rings, 0, 2));
    const gates = Math.round(clamp(input.gates, 0, 6));
    const density = clamp(input.density, 0, 200);
    const random = seededRandom(input.seed > 0 ? input.seed : Math.floor(Math.random() * 1_000_000));
    const shape: MapCityShape = {
      center: input.center,
      radius,
      irregularity,
      phases: [random() * TAU, random() * TAU, random() * TAU],
    };
    const wallShare = clamp(
      MAP_CITY.wallShare + random() * MAP_CITY.wallShareJitter,
      MAP_CITY.wallShare,
      MAP_CITY.wallShare + MAP_CITY.wallShareJitter,
    );
    const footprintScale = Math.max(0.35, 1 - wallShare);
    const areas: MapCityArea[] = [];

    // Посад — поверхность: дороги проходят поверх, дома вырезаются из-под лент.
    if (input.suburb) {
      const suburbShape: MapCityShape = {
        ...shape,
        radius: radius * 1.3,
        irregularity: clamp(irregularity + 6, 0, 40),
        phases: [random() * TAU, random() * TAU, random() * TAU],
      };
      areas.push(
        area(
          {
            layer: 'surface',
            color: MAP_CITY.colors.suburb,
            decor: decorFromSet('city', { density: Math.max(20, Math.round(density * 0.4)), fillOpacity: 40 }),
            speed: 5000,
            label: '',
          },
          contour(suburbShape, 1, 96),
        ),
      );
    }

    // Пятно внутри стены: на нём живёт узел места и вся подпись.
    areas.push(
      area(
        {
          layer: 'object',
          color: MAP_CITY.colors.ground,
          stroke: MAP_CITY.colors.groundStroke,
          strokeWidth: 2,
          decor: decorFromSet('city', { density, fillOpacity: 92 }),
          speed: 8000,
          label: input.name,
          nodeId: input.nodeId,
        },
        contour(shape, footprintScale, 96),
      ),
    );

    for (const path of ringBands(shape, footprintScale, 1, gates, random)) {
      areas.push(wallArea(path));
    }

    if (rings >= 2) {
      for (const path of ringBands(shape, 0.55, 0.63, gates, random)) {
        areas.push(wallArea(path));
      }
    }

    if (input.citadel) {
      const angle = random() * TAU;
      const citadelRadius = radius * 0.32;
      const citadel: MapCityShape = {
        center: [shape.center[0] + Math.cos(angle) * radius * 0.34, shape.center[1] + Math.sin(angle) * radius * 0.34],
        radius: citadelRadius,
        irregularity: clamp(irregularity * 0.7, 0, 25),
        phases: [random() * TAU, random() * TAU, random() * TAU],
      };
      for (const path of ringBands(citadel, 0.84, 1, 1, random)) {
        areas.push(wallArea(path));
      }
      areas.push(
        area(
          {
            layer: 'object',
            color: MAP_CITY.colors.citadelGround,
            stroke: MAP_CITY.colors.groundStroke,
            strokeWidth: 2,
            decor: decorFromSet('city', {
              density: clamp(Math.round(density * 1.2), 0, 200),
              fillOpacity: 100,
            }),
            speed: 8000,
            label: '',
          },
          contour(citadel, 0.84, 64),
        ),
      );
    }

    return areas;
  }
}

function area(fields: Partial<MapAreaEdit>, path: MapPoint[]): MapCityArea {
  return {
    edit: {
      layer: 'object',
      color: MAP_CITY.colors.ground,
      stroke: '',
      strokeWidth: 2,
      decor: {},
      speed: 8000,
      label: '',
      nodeId: null,
      groupId: null,
      sortOrder: 0,
      place: null,
      ...fields,
    },
    path,
  };
}

/** Стена: плотная лента, непроходимая, без собственного декора. */
function wallArea(path: MapPoint[]): MapCityArea {
  return area(
    {
      layer: 'object',
      color: MAP_CITY.colors.wall,
      stroke: MAP_CITY.colors.wallStroke,
      strokeWidth: 2,
      decor: { fillOpacity: 100 },
      speed: 0,
      label: '',
    },
    path,
  );
}

/** Контур города: радиус модулирован тремя гармониками, детерминированно. */
function contour(shape: MapCityShape, scale: number, count: number): MapPoint[] {
  const points: MapPoint[] = [];
  for (let index = 0; index < count; index += 1) {
    points.push(pointAt(shape, (index / count) * TAU, scale));
  }

  return points;
}

function ringBands(
  shape: MapCityShape,
  innerScale: number,
  outerScale: number,
  gates: number,
  random: () => number,
): MapPoint[][] {
  const count = Math.round(clamp(gates, 0, 6));
  const phase = random() * TAU;
  if (count === 0) {
    return [bandSector(shape, 0, TAU - 1e-4, innerScale, outerScale, 96)];
  }

  const step = TAU / count;
  const gap = Math.min(MAP_CITY.gateAngle, step * 0.35);
  const bands: MapPoint[][] = [];
  for (let index = 0; index < count; index += 1) {
    const from = phase + index * step + gap / 2;
    const to = phase + (index + 1) * step - gap / 2;
    const segments = Math.max(6, Math.round(((to - from) / TAU) * 96));
    bands.push(bandSector(shape, from, to, innerScale, outerScale, segments));
  }

  return bands;
}

function bandSector(
  shape: MapCityShape,
  from: number,
  to: number,
  innerScale: number,
  outerScale: number,
  segments: number,
): MapPoint[] {
  const points: MapPoint[] = [];
  for (let index = 0; index <= segments; index += 1) {
    points.push(pointAt(shape, from + ((to - from) * index) / segments, outerScale));
  }
  for (let index = segments; index >= 0; index -= 1) {
    points.push(pointAt(shape, from + ((to - from) * index) / segments, innerScale));
  }

  return points;
}

function pointAt(shape: MapCityShape, theta: number, scale: number): MapPoint {
  const radius = shape.radius * scale * radiusFactor(shape, theta);

  return [shape.center[0] + Math.cos(theta) * radius, shape.center[1] + Math.sin(theta) * radius];
}

function radiusFactor(shape: MapCityShape, theta: number): number {
  const irregularity = shape.irregularity / 100;
  const wave =
    Math.sin(theta * 3 + shape.phases[0]) * 0.55 +
    Math.sin(theta * 5 + shape.phases[1]) * 0.3 +
    Math.sin(theta * 9 + shape.phases[2]) * 0.15;

  return Math.max(0.55, 1 + irregularity * wave);
}

/** Детерминированный генератор: одинаковое зерно — одинаковая карта. */
function seededRandom(seed: number): () => number {
  let state = seed >>> 0 || 0x9e3779b9;

  return () => {
    state = (state + 0x6d2b79f5) >>> 0;
    let value = state;
    value = Math.imul(value ^ (value >>> 15), value | 1);
    value ^= value + Math.imul(value ^ (value >>> 7), value | 61);

    return ((value ^ (value >>> 14)) >>> 0) / 4294967296;
  };
}

function clamp(value: number, min: number, max: number): number {
  if (!Number.isFinite(value)) return min;

  return Math.min(max, Math.max(min, value));
}
