import type { CardForm } from '@/modules/Cards/Card/Enum/CardForm';
import type { JsonValue } from '@/modules/Cards/Card/Dto/JsonValue';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';

export interface CardDefinition {
  id: number;
  setId: number;
  ruleset: string;
  form: CardForm;
  types: string[];
  name: string;
  fields: Record<string, JsonValue>;
  imageId: number | null;
  active: boolean;
  createdAt: number;
  updatedAt: number;
  image?: CardFileSummary | null;
  files?: Record<string, CardFileSummary>;
}
