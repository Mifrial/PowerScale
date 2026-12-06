import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';

/**
 * Подножие штампа в мировых координатах.
 *
 * Нужно общему порядку по глубине: дерево ниже этой линии стоит перед скалой,
 * даже если его основание выше точки установки штампа.
 */
export interface MapGroundLine {
  /** Y основания штампа: глубина самого штампа. */
  anchorY: number;
  /** Точки подножия, отсортированы по X. */
  points: MapPoint[];
}
