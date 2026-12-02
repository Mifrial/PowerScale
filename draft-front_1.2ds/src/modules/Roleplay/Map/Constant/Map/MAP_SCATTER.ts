/** Слой рассыпки: код ассета и его доля в смеси. */
export interface MapScatterLayer {
  /** `asset_item.meta.code`, например `tree.cypress-01`. */
  code: string;
  /** Доля в смеси, 0–1. */
  share: number;
}

/** Пресет рассыпки: что и как часто ставить внутри области. */
export interface MapScatterPreset {
  title: string;
  layers: MapScatterLayer[];
  /** Штампов на 10 000 px². */
  density: number;
  /** Разброс позиции, 0–100. */
  jitter: number;
  /** Масштаб штампа, %. */
  scale: number;
}

/** Коды пресетов рассыпки. */
export type MapScatterPresetCode = 'forest-cypress' | 'forest-olive' | 'forest-mixed' | 'thicket' | 'rocks' | 'ridges';

/**
 * Пресеты рассыпки по области.
 *
 * Коды ассетов, которых ещё нет в библиотеке, просто не участвуют: пресет
 * появится в палитре, когда спрайт импортируют.
 */
export const MAP_SCATTER_PRESETS: Record<MapScatterPresetCode, MapScatterPreset> = {
  'forest-cypress': {
    title: 'Кипарисовая роща',
    layers: [{ code: 'tree.cypress-01', share: 1 }],
    density: 14,
    jitter: 95,
    scale: 100,
  },
  'forest-olive': {
    title: 'Оливковая роща',
    layers: [{ code: 'tree.olive-01', share: 1 }],
    density: 12,
    jitter: 95,
    scale: 100,
  },
  'forest-mixed': {
    title: 'Смешанный лес',
    layers: [
      { code: 'tree.cypress-01', share: 0.5 },
      { code: 'tree.olive-01', share: 0.5 },
    ],
    density: 16,
    jitter: 95,
    scale: 100,
  },
  thicket: {
    title: 'Чаща',
    layers: [
      { code: 'tree.olive-01', share: 0.75 },
      { code: 'tree.cypress-01', share: 0.25 },
    ],
    density: 24,
    jitter: 92,
    scale: 100,
  },
  rocks: {
    title: 'Камни',
    layers: [{ code: 'rock.stone-01', share: 1 }],
    density: 5,
    jitter: 100,
    scale: 100,
  },
  ridges: {
    title: 'Горные гряды',
    layers: [{ code: 'mountain.ridge-01', share: 1 }],
    density: 3,
    jitter: 100,
    scale: 100,
  },
};

/** Варианты для выпадающего списка. */
export const MAP_SCATTER_OPTIONS = (Object.keys(MAP_SCATTER_PRESETS) as MapScatterPresetCode[]).map((value) => ({
  value,
  title: MAP_SCATTER_PRESETS[value].title,
}));

/** Границы полей рассыпки. */
export const MAP_SCATTER_LIMITS = {
  density: { min: 1, max: 60 },
  // Больше 100 % штампы рассыпки не растут: иначе лес снова превращается
  // в стену из перекрывающихся крон.
  scale: { min: 30, max: 100 },
  seed: { min: 0, max: 1000000 },
} as const;

/** Верхняя граница штампов за одну рассыпку: защита от гигантских полигонов. */
export const MAP_SCATTER_MAX = 3000;

/** Проверяет, что код пресета известен. */
export function isMapScatterPreset(value: unknown): value is MapScatterPresetCode {
  return typeof value === 'string' && value in MAP_SCATTER_PRESETS;
}
