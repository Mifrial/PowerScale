import type { MapSeedingShadow } from '@/modules/Roleplay/Map/Enum/MapSeedingShadow';

/** Набор символов декора области. */
export type MapDecorSet = 'grass' | 'tree' | 'pine' | 'field' | 'meadow' | 'mixed' | 'thicket' | 'felling' | 'burnt';

/** Одиночный символ, из которого собраны наборы. */
export type MapDecorSymbol = 'grass' | 'tree' | 'pine' | 'field' | 'stump' | 'dead';

/** Слой засева: код ассета и его доля в смеси, %. */
export interface MapAreaSeedingSprite {
  code: string;
  share: number;
}

/**
 * Засев области спрайтами.
 *
 * Раскладка производная: хранятся только настройки, а деревья считаются из
 * полигона, зерна и смеси. Поэтому смена плотности или зерна не плодит
 * тысячи строк штампов.
 */
export interface MapAreaSeeding {
  /** Коды ассетов и их доли; пусто — засев не рисуется. */
  sprites: MapAreaSeedingSprite[];
  /** Спрайтов на 10 000 px². */
  density: number;
  /** Нижняя граница размера, %. */
  scaleMin: number;
  /** Верхняя граница размера, %. */
  scaleMax: number;
  /** Скучкованность, 0–100: 0 — ровная сетка, 100 — плотные сгустки. */
  clump: number;
  /** Разброс позиции, 0–100. */
  jitter: number;
  /** Зерно раскладки; 0 — id области. */
  seed: number;
  /** Тени деревьев; нет — как у края открытого массива. */
  shadow?: MapSeedingShadow;
  /** Не сажать деревья на дороги и реки; нет — как раньше, только по ядру. */
  avoidLines?: boolean;
}

/** Визуальный декор области; пусто — без декора. */
export interface MapAreaDecor {
  /** Плотность заливки, 0–100; нет — наследовать настройку карты. */
  fillOpacity?: number;
  /** Набор символов; нет — область без декора. */
  set?: MapDecorSet;
  /** Символов на 10 000 px². */
  density?: number;
  /** Масштаб символа, %. */
  scale?: number;
  /** Разброс позиции, 0–100. */
  jitter?: number;
  /** Зерно раскладки; 0 — id области. */
  seed?: number;
  /** Засев спрайтами; нет — область без засева. */
  seeding?: MapAreaSeeding;
}
