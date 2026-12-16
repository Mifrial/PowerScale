import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';

export interface ManifestField {
  code: string;
  title: string;
  type: CardFieldType;
  required: boolean;
  active: boolean;
  icon?: string | null;
  color?: string | null;
}
