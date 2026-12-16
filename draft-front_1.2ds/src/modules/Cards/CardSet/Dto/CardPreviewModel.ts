import type { CardForm } from '@/modules/Cards/Card/Enum/CardForm';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { CardPreviewBlock } from '@/modules/Cards/CardSet/Dto/CardPreviewBlock';

export interface CardPreviewModel {
  name: string;
  form: CardForm;
  types: string[];
  image: CardFileSummary | null;
  imageId: number | null;
  blocks: CardPreviewBlock[];
}
