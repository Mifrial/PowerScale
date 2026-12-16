import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';

export interface CardImageValue {
  imageId: number | null;
  summary: CardFileSummary | null;
  previewUrl?: string;
}
