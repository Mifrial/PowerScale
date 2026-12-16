import type { CardForm } from '@/modules/Cards/Card/Enum/CardForm';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { CardImageDisplay } from '@/modules/Cards/CardSet/Dto/CardImageDisplay';
import type { CardPreviewSlot } from '@/modules/Cards/CardSet/Dto/CardPreviewSlot';

export interface CardPreviewModel {
  name: string;
  form: CardForm;
  types: string[];
  image: CardFileSummary | null;
  imageId: number | null;
  imageDisplay: CardImageDisplay;
  slots: CardPreviewSlot[];
}
