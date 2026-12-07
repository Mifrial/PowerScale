import type { MapAreaSeeding } from '@/modules/Roleplay/Map/Dto/MapAreaDecor';
import type { MapSeedingShadow } from '@/modules/Roleplay/Map/Enum/MapSeedingShadow';

/** Границы полей засева области. */
export const MAP_SEEDING_LIMITS = {
  density: { min: 1, max: 200 },
  scale: { min: 40, max: 250 },
  clump: { min: 0, max: 100 },
  jitter: { min: 0, max: 100 },
  seed: { min: 0, max: 1000000 },
  sprites: { min: 1, max: 8 },
} as const;

/** Стартовые значения засева. */
export const MAP_SEEDING_DEFAULTS: {
  density: number;
  scaleMin: number;
  scaleMax: number;
  clump: number;
  jitter: number;
  seed: number;
  shadow: MapSeedingShadow;
  avoidLines: boolean;
} = {
  density: 115,
  scaleMin: 45,
  scaleMax: 85,
  clump: 65,
  jitter: 90,
  seed: 0,
  shadow: 'edge',
  avoidLines: true,
};

/**
 * Отступ деревьев от дорог и рек, px мира.
 *
 * Блокер строится по живой кромке ленты; базовый отступ закрывает видимое
 * затухание узкой дороги, а коэффициент — широкую ленту, где затухание
 * уходит дальше от осевой.
 */
export const MAP_SEEDING_LINE_CLEARANCE = 4;

/** Доля полуширины ленты, добавляемая к отступу деревьев. */
export const MAP_SEEDING_LINE_CLEARANCE_RATIO = 0.55;

/** Варианты теней деревьев для выпадающего списка. */
export const MAP_SEEDING_SHADOW_OPTIONS: { value: MapSeedingShadow; title: string }[] = [
  { value: 'edge', title: 'У открытого края' },
  { value: 'all', title: 'У всех деревьев' },
  { value: 'none', title: 'Без теней' },
];

/** Верхняя граница спрайтов на одну область: защита от гигантских полигонов. */
export const MAP_SEEDING_MAX = 6000;

/** Готовый набор засева: быстрый старт, коды которого есть в библиотеке. */
export interface MapSeedingPreset {
  title: string;
  codes: string[];
  density: number;
  scaleMin: number;
  scaleMax: number;
  clump: number;
}

/**
 * Пресеты засева.
 *
 * Пресет подставляет коды и плотность; смесь можно менять вручную. Коды,
 * которых нет в библиотеке, просто не участвуют в раскладке.
 */
export const MAP_SEEDING_PRESETS: Record<string, MapSeedingPreset> = {
  grove: {
    title: 'Роща',
    codes: ['tree.broadleaf-03', 'tree.broadleaf-04', 'tree.broadleaf-01', 'tree.broadleaf-02', 'tree.olive-02'],
    density: 30,
    scaleMin: 70,
    scaleMax: 115,
    clump: 35,
  },
  forest: {
    title: 'Лес',
    codes: [
      'tree.broadleaf-01',
      'tree.broadleaf-02',
      'tree.broadleaf-03',
      'tree.broadleaf-04',
      'tree.cypress-01',
      'tree.cypress-02',
      'tree.olive-02',
      'tree.bush-01',
    ],
    density: 115,
    scaleMin: 45,
    scaleMax: 85,
    clump: 65,
  },
  thicket: {
    title: 'Чаща',
    codes: [
      'tree.broadleaf-01',
      'tree.broadleaf-02',
      'tree.broadleaf-03',
      'tree.broadleaf-04',
      'tree.cypress-01',
      'tree.cypress-02',
      'tree.olive-02',
      'tree.bush-01',
    ],
    density: 190,
    scaleMin: 45,
    scaleMax: 85,
    clump: 75,
  },
};

/** Варианты для выпадающего списка. */
export const MAP_SEEDING_OPTIONS = (Object.keys(MAP_SEEDING_PRESETS) as string[]).map((value) => ({
  value,
  title: MAP_SEEDING_PRESETS[value].title,
}));

/** Проверяет, что код пресета известен. */
export function isMapSeedingPreset(value: unknown): value is string {
  return typeof value === 'string' && value in MAP_SEEDING_PRESETS;
}

/** Делит коды поровну: ручная смесь не хранит отдельные доли. */
export function seedingShares(codes: string[]): { code: string; share: number }[] {
  if (codes.length === 0) return [];

  const share = Math.floor(100 / codes.length);

  return codes.map((code) => ({ code, share: Math.max(1, share) }));
}

/** Настройки засева из пресета: доли делятся поровну. */
export function seedingFromPreset(code: string): MapAreaSeeding {
  const preset = MAP_SEEDING_PRESETS[code] ?? MAP_SEEDING_PRESETS.forest;

  return {
    sprites: seedingShares(preset.codes),
    density: preset.density,
    scaleMin: preset.scaleMin,
    scaleMax: preset.scaleMax,
    clump: preset.clump,
    jitter: 90,
    seed: 0,
  };
}
