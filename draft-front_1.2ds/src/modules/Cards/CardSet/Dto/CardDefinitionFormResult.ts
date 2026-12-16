import type { CardDefinitionCreateRequest } from '@/modules/Cards/CardSet/Dto/CardDefinitionCreateRequest';
import type { CardDefinitionUpdateRequest } from '@/modules/Cards/CardSet/Dto/CardDefinitionUpdateRequest';

export interface CardDefinitionFormResult {
  create: CardDefinitionCreateRequest | null;
  update: CardDefinitionUpdateRequest | null;
  errors: Record<string, string>;
}
