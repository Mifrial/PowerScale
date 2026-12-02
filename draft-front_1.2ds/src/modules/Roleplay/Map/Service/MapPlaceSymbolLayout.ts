import type { MapPlaceSymbolHouse, MapPlaceSymbolLayout } from '@/modules/Roleplay/Map/Dto/MapPlaceSymbolLayout';
import type { MapPlaceKind } from '@/modules/Roleplay/Map/Constant/Map/MAP_PLACE_SYMBOL';
import { MAP_PLACE_SYMBOL, MAP_PLACE_WALL } from '@/modules/Roleplay/Map/Constant/Map/MAP_PLACE_SYMBOL';
import { seededRandom } from '@/modules/Roleplay/Map/Utils/seededRandom';

const TAU = Math.PI * 2;
/** Насколько контур стены уходит от эллипса: город не должен быть овалом. */
const WALL_WOBBLE = 0.055;
const WALL_GATE = 0.15;

export interface PlaceSymbolPoint {
  x: number;
  y: number;
}

/**
 * Точка контура стены в долях ширины знака.
 *
 * Радиус модулирован тремя гармониками, как у пятна: стена повторяет
 * неровный контур площадки, а не рисуется правильным овалом.
 */
export function wallPoint(
  wall: NonNullable<MapPlaceSymbolLayout['wall']>,
  angle: number,
  side: 'outer' | 'inner',
): PlaceSymbolPoint {
  const wobble =
    1 +
    wall.wobble *
      (Math.sin(angle * 3 + wall.phases[0]) * 0.55 +
        Math.sin(angle * 5 + wall.phases[1]) * 0.3 +
        Math.sin(angle * 9 + wall.phases[2]) * 0.15);
  const rx = side === 'outer' ? wall.rx : wall.rx - wall.thickness;
  const ry = side === 'outer' ? wall.ry : wall.ry - wall.thickness * 0.55;

  return { x: Math.cos(angle) * rx * wobble, y: Math.sin(angle) * ry * wobble };
}

/**
 * Раскладка знака: где стоят башни, дома и донжон.
 *
 * Числа — доли ширины знака, поэтому одна и та же раскладка годится для любого
 * размера. Дома стоят рядами-кварталами, а не россыпью: ровные ряды задают
 * улицы, джиттер убирает машинность. Улица от ворот остаётся свободной.
 */
export function placeSymbolLayout(kind: MapPlaceKind, seed: number): MapPlaceSymbolLayout {
  const info = MAP_PLACE_SYMBOL[kind];
  const random = seededRandom(seed || 1);
  const phases: [number, number, number] = [random() * TAU, random() * TAU, random() * TAU];
  const wall = info.wall
    ? {
        rx: MAP_PLACE_WALL.rx,
        ry: MAP_PLACE_WALL.ry,
        height: MAP_PLACE_WALL.height,
        thickness: MAP_PLACE_WALL.thickness,
        gate: WALL_GATE,
        wobble: WALL_WOBBLE,
        phases,
      }
    : null;
  const towers: MapPlaceSymbolLayout['towers'] = [];

  if (wall) {
    for (const side of [-1, 1]) {
      const point = wallPoint(wall, Math.PI / 2 + side * (wall.gate + 0.1), 'outer');
      towers.push({
        x: point.x,
        y: point.y,
        width: 0.08,
        height: 0.12,
        roof: true,
        gate: true,
      });
    }
    const back = Math.max(0, info.towers - 2);
    for (let index = 0; index < back; index += 1) {
      const angle = -Math.PI + ((index + 0.5) / back) * Math.PI;
      const point = wallPoint(wall, angle, 'outer');
      towers.push({
        x: point.x,
        y: point.y,
        width: 0.075,
        height: 0.1,
        roof: kind !== 'fort',
        gate: false,
      });
    }
  }

  const keep = info.keep ? { x: wall ? 0.15 : 0, y: -0.05, width: 0.15, height: 0.22 } : null;
  const inner = wall
    ? { rx: wall.rx - wall.thickness - 0.015, ry: wall.ry - wall.thickness * 0.55 - 0.01 }
    : { rx: 0.3, ry: 0.14 };
  const slots = houseSlots(inner, random, wall ? 4 : 2, wall ? 0.095 : 0.12).filter(
    (slot) =>
      !(Math.abs(slot.x) < 0.045 && slot.y > -0.02) &&
      !(keep && Math.abs(slot.x - keep.x) < 0.09 && Math.abs(slot.y - keep.y) < 0.12),
  );
  // Шаг по перемешанным слотам разносит дома по всему двору: выборка по
  // порядку ряда сбивалась в кучу у дальней стены.
  shuffle(slots, random);
  const stride = Math.max(1, Math.floor(slots.length / Math.max(1, info.houses)));
  const houses: MapPlaceSymbolHouse[] = [];
  for (let index = 0; index < slots.length && houses.length < info.houses; index += stride) {
    const slot = slots[index];
    const width = (wall ? 0.075 : 0.1) + random() * 0.018;
    houses.push({
      x: slot.x,
      y: slot.y,
      width,
      height: width * (1 + random() * 0.2),
      tone: Math.floor(random() * 3),
    });
  }
  houses.sort((left, right) => left.y - right.y);

  return { kind, wall, gate: wall ? wall.gate : null, keep, towers, houses };
}

function shuffle<T>(items: T[], random: () => number): void {
  for (let index = items.length - 1; index > 0; index -= 1) {
    const swap = Math.floor(random() * (index + 1));
    [items[index], items[swap]] = [items[swap], items[index]];
  }
}

/**
 * Слоты под дома: ряды поперёк улицы со сдвигом чётных рядов.
 *
 * Слот проверяется по эллипсу внутри стены: дом не залезает на кольцо.
 */
function houseSlots(
  inner: { rx: number; ry: number },
  random: () => number,
  rows: number,
  step: number,
): { x: number; y: number }[] {
  const slots: { x: number; y: number }[] = [];
  const columns = Math.max(2, Math.round((inner.rx * 1.7) / step));
  for (let row = 0; row < rows; row += 1) {
    const y = -inner.ry * 0.6 + (row / Math.max(1, rows - 1)) * inner.ry * 1.2;
    const offset = row % 2 === 0 ? 0 : step * 0.5;
    for (let column = 0; column < columns; column += 1) {
      const x = -inner.rx * 0.8 + column * step + offset + (random() - 0.5) * 0.012;
      if ((x / inner.rx) ** 2 + ((y - 0.01) / inner.ry) ** 2 > 0.95) continue;
      slots.push({ x, y: y + (random() - 0.5) * 0.008 });
    }
  }

  return slots;
}
