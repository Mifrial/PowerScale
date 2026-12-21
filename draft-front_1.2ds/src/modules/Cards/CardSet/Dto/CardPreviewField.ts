import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';
import type { TokenSpec } from '@/modules/Cards/Card/Dto/TokenSpec';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';

export interface CardPreviewField {
  code: string;
  title: string;
  type: CardFieldType;
  icon: string | null;
  color: string | null;
  text: string;
  tags: string[];
  tokens: TokenSpec[];
  booleanValue: boolean | null;
  html: string;
  isImage: boolean;
  fileId: number | null;
  summary: CardFileSummary | null;
}
