import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Узел token_spend: трата жетона ресурса на улучшение проверки атаки. */
export interface TokenSpendSpec {
  resource_code: string;
  check: string;
  bonus: { target: string; amount: number };
  min_mastery?: DimensionalNumberValue;
  source?: string;
}
