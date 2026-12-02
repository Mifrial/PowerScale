import type { MapAreaEdit } from '@/modules/Roleplay/Map/Dto/MapAreaEdit';
import type { MapCityArea } from '@/modules/Roleplay/Map/Dto/MapCityArea';
import type { MapCityDefaults } from '@/modules/Roleplay/Map/Dto/MapCityDefaults';
import type { MapCityShape } from '@/modules/Roleplay/Map/Dto/MapCityShape';
import type { MapCityStampInput } from '@/modules/Roleplay/Map/Dto/MapCityStampInput';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import { MAP_CITY } from '@/modules/Roleplay/Map/Constant/Map/MAP_CITY';
import { seededRandom } from '@/modules/Roleplay/Map/Utils/seededRandom';

const TAU = Math.PI * 2;

/**
 * Штамп города: одно пятно под знак места.
 *
 * Знак рисуется на клиенте по типу узла, поэтому в данных город — обычная
 * область с узлом, а не набор стен, цитаделей и застройки. План города живёт
 * на отдельной карте, куда ведёт ссылка узла.
 */
export class MapCityStampService {
  /** Стартовый размер пятна по иконке узла. */
  defaults(icon: string): MapCityDefaults {
    switch (icon) {
      case 'mdi-city':
        return { radius: 40, irregularity: 12 };
      case 'mdi-home-city-outline':
        return { radius: 26, irregularity: 14 };
      case 'mdi-home-group':
        return { radius: 20, irregularity: 18 };
      case 'mdi-castle':
        return { radius: 26, irregularity: 10 };
      case 'mdi-shield-home':
        return { radius: 22, irregularity: 10 };
      default:
        return { radius: 26, irregularity: 14 };
    }
  }

  /** Строит пятно; порядок массива задаёт порядок наложения. */
  build(input: MapCityStampInput): MapCityArea[] {
    const radius = clamp(input.radius, 12, 140);
    const irregularity = clamp(input.irregularity, 0, 40);
    const random = seededRandom(input.seed > 0 ? input.seed : Math.floor(Math.random() * 1_000_000));
    const shape: MapCityShape = {
      center: input.center,
      radius,
      irregularity,
      phases: [random() * TAU, random() * TAU, random() * TAU],
    };
    const edit: MapAreaEdit = {
      layer: 'object',
      color: MAP_CITY.ground,
      stroke: '',
      strokeWidth: 1,
      decor: { fillOpacity: MAP_CITY.fillOpacity },
      speed: MAP_CITY.speed,
      label: '',
      nodeId: input.nodeId,
      groupId: null,
      sortOrder: 0,
      place: null,
    };

    return [{ edit, path: contour(shape, 72) }];
  }
}

/** Контур пятна: радиус модулирован тремя гармониками, детерминированно. */
function contour(shape: MapCityShape, count: number): MapPoint[] {
  const points: MapPoint[] = [];
  for (let index = 0; index < count; index += 1) {
    points.push(pointAt(shape, (index / count) * TAU));
  }

  return points;
}

function pointAt(shape: MapCityShape, theta: number): MapPoint {
  const radius = shape.radius * radiusFactor(shape, theta);

  return [shape.center[0] + Math.cos(theta) * radius, shape.center[1] + Math.sin(theta) * radius];
}

function radiusFactor(shape: MapCityShape, theta: number): number {
  const irregularity = shape.irregularity / 100;
  const wave =
    Math.sin(theta * 3 + shape.phases[0]) * 0.55 +
    Math.sin(theta * 5 + shape.phases[1]) * 0.3 +
    Math.sin(theta * 9 + shape.phases[2]) * 0.15;

  return Math.max(0.62, 1 + irregularity * wave);
}

function clamp(value: number, min: number, max: number): number {
  if (!Number.isFinite(value)) return min;

  return Math.min(max, Math.max(min, value));
}
