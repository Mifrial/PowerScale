import type { MapPlaceKind } from '@/modules/Roleplay/Map/Constant/Map/MAP_PLACE_SYMBOL';

/** Башня на стене или у ворот: стоит на точке основания, тянется вверх. */
export interface MapPlaceSymbolTower {
  /** Смещение основания, доли ширины знака. */
  x: number;
  y: number;
  width: number;
  height: number;
  /** Коническая крыша; иначе зубцы. */
  roof: boolean;
  /** Воротная башня: рисуется поверх стены. */
  gate: boolean;
}

/** Дом: фасад и двускатная крыша, якорь в основании. */
export interface MapPlaceSymbolHouse {
  x: number;
  y: number;
  width: number;
  /** Полная высота: фасад и крыша. */
  height: number;
  /** Вариант кровли, 0–2. */
  tone: number;
}

export interface MapPlaceSymbolWall {
  rx: number;
  ry: number;
  /** Высота передней плоскости. */
  height: number;
  /** Толщина кольца. */
  thickness: number;
  /** Полуугол ворот, радианы. */
  gate: number;
  /** Амплитуда неровности контура. */
  wobble: number;
  /** Фазы гармоник контура. */
  phases: [number, number, number];
}

export interface MapPlaceSymbolKeep {
  x: number;
  y: number;
  width: number;
  height: number;
}

/** Раскладка знака в долях его ширины; координаты от точки основания. */
export interface MapPlaceSymbolLayout {
  kind: MapPlaceKind;
  wall: MapPlaceSymbolWall | null;
  /** Полуугол ворот, радианы; null — стены нет. */
  gate: number | null;
  keep: MapPlaceSymbolKeep | null;
  towers: MapPlaceSymbolTower[];
  houses: MapPlaceSymbolHouse[];
}
