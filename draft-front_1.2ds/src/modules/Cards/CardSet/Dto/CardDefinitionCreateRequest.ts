import type { CardForm } from '@/modules/Cards/Card/Enum/CardForm';
import type { JsonValue } from '@/modules/Cards/Card/Dto/JsonValue';

export interface CardDefinitionCreateRequest {
  setId: number;
  form: CardForm;
  types: string[];
  name: string;
  fields: Record<string, JsonValue>;
  imageId: number | null;
}
