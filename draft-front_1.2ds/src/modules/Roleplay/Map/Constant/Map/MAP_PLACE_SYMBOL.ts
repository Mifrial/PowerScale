/**
 * Знак площадного места: город, городок, село, крепость, форт.
 *
 * На карте региона место — условный знак, как иконки поселений, а не план
 * застройки: деревья и дороги здесь тоже знаки. Поэтому знак рисуется в
 * экранных пикселях и не растёт вместе с картой; план города живёт на
 * отдельной карте, куда ведёт ссылка узла.
 */
export type MapPlaceKind = 'city' | 'town' | 'village' | 'castle' | 'fort';

/** Состав и размер знака для типа места. */
export interface MapPlaceSymbolInfo {
  /** Ширина знака на экране, CSS-пиксели. */
  width: number;
  /** Кегль подписи, CSS-пиксели. */
  labelSize: number;
  /** Кольцо стены. */
  wall: boolean;
  /** Всего башен, включая воротные. */
  towers: number;
  /** Домов внутри. */
  houses: number;
  /** Донжон с флажком. */
  keep: boolean;
}

export const MAP_PLACE_SYMBOL: Record<MapPlaceKind, MapPlaceSymbolInfo> = {
  city: { width: 68, labelSize: 13, wall: true, towers: 7, houses: 16, keep: true },
  town: { width: 54, labelSize: 12, wall: true, towers: 5, houses: 10, keep: false },
  village: { width: 40, labelSize: 12, wall: false, towers: 0, houses: 6, keep: false },
  castle: { width: 50, labelSize: 12, wall: true, towers: 4, houses: 0, keep: true },
  fort: { width: 44, labelSize: 12, wall: true, towers: 3, houses: 4, keep: false },
};

/** Кольцо стены: размеры в долях ширины знака. */
export const MAP_PLACE_WALL = { rx: 0.42, ry: 0.21, thickness: 0.075, height: 0.07 } as const;

/** Уровень детализации знака по экранному размеру пятна. */
export type MapPlaceLod = 'dot' | 'silhouette' | 'full';

/** Ниже — точка, дальше силуэт, с 30 экранных px — полный знак. */
const LOD_DOT = 14;
const LOD_FULL = 30;

export function placeLodOf(screenExtent: number): MapPlaceLod {
  if (screenExtent < LOD_DOT) return 'dot';
  if (screenExtent < LOD_FULL) return 'silhouette';

  return 'full';
}

/** Иконка узла задаёт тип места: от него зависит знак и кегль подписи. */
const ICON_KIND: Record<string, MapPlaceKind> = {
  'mdi-city': 'city',
  'mdi-home-city-outline': 'town',
  'mdi-home-group': 'village',
  'mdi-castle': 'castle',
  'mdi-shield-home': 'fort',
};

export function placeKindOfIcon(icon: string | null | undefined): MapPlaceKind {
  const name = typeof icon === 'string' ? icon.trim() : '';

  return ICON_KIND[name] ?? 'town';
}

/** Экранный размер пятна, при котором знак рисуется в базовом размере. */
const REFERENCE_SCREEN = 56;

/**
 * Ширина знака на экране.
 *
 * Знак привязан к экранному размеру пятна, а не к мировому: вблизи он чуть
 * подрастает вместе с площадкой, но в узком коридоре. Пропорциональный рост
 * превратил бы знак в план, а неподвижный — потерялся бы на крупном пятне.
 */
export function placeSymbolWidth(kind: MapPlaceKind, screenExtent: number): number {
  const factor = Math.min(1.2, Math.max(0.9, Math.max(1, screenExtent) / REFERENCE_SCREEN));

  return Math.round(MAP_PLACE_SYMBOL[kind].width * factor);
}
