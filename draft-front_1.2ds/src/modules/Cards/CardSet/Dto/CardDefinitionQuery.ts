import type { CardForm } from '@/modules/Cards/Card/Enum/CardForm';

export interface CardDefinitionQuery {
  q?: string;
  form?: CardForm;
  setId?: number;
  ruleset?: string;
  limit?: number;
  offset?: number;
}
