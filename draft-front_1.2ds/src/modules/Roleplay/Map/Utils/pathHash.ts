import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';

/** Компактный хеш пути: правка геометрии меняет ключ кэша. */
export function pathHash(path: MapPoint[]): number {
  let hash = 0x811c9dc5;
  for (const [x, y] of path) {
    hash = Math.imul(hash ^ Math.round(x * 100), 0x01000193);
    hash = Math.imul(hash ^ Math.round(y * 100), 0x01000193);
  }

  return hash >>> 0;
}
