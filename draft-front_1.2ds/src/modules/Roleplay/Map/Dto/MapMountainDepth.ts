import type { MapGroundLine } from '@/modules/Roleplay/Map/Dto/MapGroundLine';

/**
 * Слои горы для общего порядка по глубине.
 *
 * Тело и передний гребень — один спрайт, но деревья в ущелье должны оказаться
 * между ними: крона над гребнем, ствол под ним.
 */
export interface MapMountainDepth {
  /** Штамп-гора: по нему строится передний слой. */
  symbolId: number;
  /** Y основания штампа. */
  anchorY: number;
  /** Доля высоты переднего гребня. */
  frontDepth: number;
  /** Нижний контур спрайта. */
  ground: MapGroundLine;
  /** Верхняя кромка переднего гребня; null — контур ещё не измерен. */
  front: MapGroundLine | null;
}
