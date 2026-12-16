import type { CardForm } from '@/modules/Cards/Card/Enum/CardForm';

export interface CardDeckCandidateQuery {
  ruleset: string;
  mode: string;
  sectionCode?: string | null;
  q?: string;
  form?: CardForm;
  setId?: number;
  presentDefinitionIds?: number[];
  limit?: number;
  offset?: number;
}
