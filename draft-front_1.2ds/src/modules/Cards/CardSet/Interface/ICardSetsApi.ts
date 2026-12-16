import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardDefinitionCreateRequest } from '@/modules/Cards/CardSet/Dto/CardDefinitionCreateRequest';
import type { CardDefinitionPage } from '@/modules/Cards/CardSet/Dto/CardDefinitionPage';
import type { CardDefinitionQuery } from '@/modules/Cards/CardSet/Dto/CardDefinitionQuery';
import type { CardDefinitionUpdateRequest } from '@/modules/Cards/CardSet/Dto/CardDefinitionUpdateRequest';
import type { CardSet } from '@/modules/Cards/CardSet/Dto/CardSet';
import type { CardSetCreateRequest } from '@/modules/Cards/CardSet/Dto/CardSetCreateRequest';
import type { CardSetPage } from '@/modules/Cards/CardSet/Dto/CardSetPage';
import type { CardSetQuery } from '@/modules/Cards/CardSet/Dto/CardSetQuery';
import type { CardSetUpdateRequest } from '@/modules/Cards/CardSet/Dto/CardSetUpdateRequest';

export interface ICardSetsApi {
  findSets(query?: CardSetQuery, signal?: AbortSignal): Promise<CardSetPage>;
  getSet(setId: number, signal?: AbortSignal): Promise<CardSet>;
  createSet(request: CardSetCreateRequest, signal?: AbortSignal): Promise<CardSet>;
  updateSet(request: CardSetUpdateRequest, signal?: AbortSignal): Promise<CardSet>;
  deactivateSet(setId: number, signal?: AbortSignal): Promise<void>;
  findCards(query?: CardDefinitionQuery, signal?: AbortSignal): Promise<CardDefinitionPage>;
  getCard(id: number, signal?: AbortSignal): Promise<CardDefinition>;
  createCard(request: CardDefinitionCreateRequest, signal?: AbortSignal): Promise<CardDefinition>;
  updateCard(request: CardDefinitionUpdateRequest, signal?: AbortSignal): Promise<CardDefinition>;
  deactivateCard(id: number, signal?: AbortSignal): Promise<void>;
  getCardImageUrl(fileId: number): string;
}
