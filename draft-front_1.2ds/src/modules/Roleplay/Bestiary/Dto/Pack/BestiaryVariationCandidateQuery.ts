/** Фильтр кандидатов на вхождение в вариацию пака. */
export interface BestiaryVariationCandidateQuery {
  variationId: number;
  query?: string;
  tags?: string[];
  limit?: number;
}
