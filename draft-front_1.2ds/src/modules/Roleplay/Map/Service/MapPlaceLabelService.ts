import { MAP_PLACE } from '@/modules/Roleplay/Map/Constant/Map/MAP_PLACE';

/** Кегль подписи площадного места по мировому размеру пятна. */
export class MapPlaceLabelService {
  /**
   * Крупный город подписан крупнее, но кегль не растёт с зумом: размер берётся
   * по мировому extent, а не по экранному.
   */
  labelSize(extent: number): number {
    if (extent >= 80) return MAP_PLACE.maxLabelSize;
    if (extent >= 50) return MAP_PLACE.maxLabelSize - 2;

    return MAP_PLACE.minLabelSize;
  }
}
