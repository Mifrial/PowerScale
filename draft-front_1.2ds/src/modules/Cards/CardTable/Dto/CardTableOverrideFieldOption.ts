import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';

export interface CardTableOverrideFieldOption {
  code: string;
  title: string;
  type: CardFieldType | null;
  isMarker: boolean;
}
