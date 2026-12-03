import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSize } from '@/modules/Roleplay/Map/Dto/MapSize';
import { MAP_CANVAS_CONFIG } from '@/modules/Roleplay/Map/Constant/Canvas/MAP_CANVAS_CONFIG';

/**
 * Пределы редактирования геометрии области или ленты.
 *
 * Мир остаётся `[0..width] × [0..height]`, а запас нужен лишь для того, чтобы
 * увести край массива или реки за границу карты: в просмотре этот запас
 * обрезается, и линия края проходит через плотную сцену, а не по кромке.
 */
export interface MapEditBounds {
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
}

/** Запас за краем мира в мировых пикселях. */
export function mapEditOverflow(size: MapSize): number {
  return Math.round(Math.max(size.width, size.height) * MAP_CANVAS_CONFIG.editOverflow);
}

/** Прямоугольник, в котором разрешено двигать области и ленты. */
export function mapEditBounds(size: MapSize): MapEditBounds {
  const overflow = mapEditOverflow(size);

  return {
    minX: -overflow,
    minY: -overflow,
    maxX: size.width + overflow,
    maxY: size.height + overflow,
  };
}

/** Прижимает точку к запасу редактирования, округляя до целых. */
export function clampToEditBounds(point: MapPoint, size: MapSize): MapPoint {
  const bounds = mapEditBounds(size);

  return [clampCoordinate(point[0], bounds.minX, bounds.maxX), clampCoordinate(point[1], bounds.minY, bounds.maxY)];
}

/** Число в диапазоне; нечисло — в ноль, чтобы битая точка не улетала за край. */
function clampCoordinate(value: number, min: number, max: number): number {
  if (!Number.isFinite(value)) return Math.min(max, Math.max(min, 0));

  return Math.min(max, Math.max(min, Math.round(value)));
}
