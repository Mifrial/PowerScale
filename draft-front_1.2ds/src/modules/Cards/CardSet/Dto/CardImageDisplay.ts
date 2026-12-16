import type { CardImageMode } from '@/modules/Cards/Card/Enum/CardImageMode';
import type { CardImageTransforms } from '@/modules/Cards/CardSet/Dto/CardImageTransforms';

export interface CardImageDisplay {
  mode: CardImageMode;
  transforms: CardImageTransforms;
}
