import type { CardLayoutBlock } from '@/modules/Cards/Card/Enum/CardLayoutBlock';
import type { CardPreviewField } from '@/modules/Cards/CardSet/Dto/CardPreviewField';

export interface CardPreviewBlock {
  block: CardLayoutBlock;
  fields: CardPreviewField[];
}
