import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbolMirror } from '@/modules/Roleplay/Map/Enum/MapSymbolMirror';

/** Данные потребителя из `asset_item.meta`. */
export interface MapSymbolMeta {
  code?: string;
  kind?: string;
  /** Мировая высота при масштабе 100 %, px. */
  size?: number;
  /** Зеркало, зашитое в ассет при подготовке. */
  mirror?: MapSymbolMirror;
  /** Рисовать ли контактную тень. */
  shadow?: boolean;
  /** Группа кисти-набора; пусто — группа совпадает с `kind`. */
  brush?: string;
  /**
   * Контур основания по умолчанию в локальных координатах спрайта: кисть
   * копирует его в новый штамп. Действующий контур всегда живёт в штампе.
   */
  footprint?: MapPoint[] | null;
  /** Контур переднего плана по умолчанию; у остальных штампов пусто. */
  front?: MapPoint[] | null;
  [key: string]: unknown;
}

/** Штамп на карте: сам ассет и его место. */
export interface MapSymbol {
  id: number;
  assetId: number;
  /** Адрес картинки; null, если файл пропал. */
  assetPublicId: string | null;
  assetMeta: MapSymbolMeta;
  /** Мировые координаты точки основания. */
  x: number;
  y: number;
  /** Масштаб, %. */
  scale: number;
  /** Поворот, градусы. */
  rotation: number;
  mirror: MapSymbolMirror;
  sortOrder: number;
  /** Узел, который изображает штамп: поселение-знак. */
  nodeId?: number | null;
  /**
   * Непроходимый контур в локальных координатах штампа: начало — основание,
   * x вправо, y вниз, единицы — пиксели при масштабе 100 %. Хранится вместе
   * со штампом и масштабируется вместе с ним; в просмотре не рисуется.
   *
   * У горы это основание: деревья с основанием внутри контура не рисуются,
   * чтобы с силуэта уходили кроны, торчащие над нижней кромкой.
   */
  footprint?: MapPoint[] | null;
  /**
   * Передний план горы в локальных координатах штампа: деревья с основанием
   * внутри рисуются поверх скалы. У остальных штампов пусто.
   */
  front?: MapPoint[] | null;
}

/**
 * Зона контура у штампа.
 *
 * `base` — основание горы (деревья не рисуются), `front` — передний план
 * (деревья поверх горы). У остальных штампов используется только `base`.
 */
export type MapSymbolZone = 'base' | 'front';
