import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';

export interface CardTableCardTileImage {
  fileId: number | null;
  summary: CardFileSummary | null;
  isFallback: boolean;
}
