import type { CardLayoutSlot } from '@/modules/Cards/Card/Enum/CardLayoutSlot';
import type { CardPreviewField } from '@/modules/Cards/CardSet/Dto/CardPreviewField';

export interface CardPreviewSlot {
  slot: CardLayoutSlot;
  fields: CardPreviewField[];
}
