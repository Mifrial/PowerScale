import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import type { CardDeckCandidateQuery } from '@/modules/Cards/CardDeck/Dto/CardDeckCandidateQuery';
import type { CardDeckCreateRequest } from '@/modules/Cards/CardDeck/Dto/CardDeckCreateRequest';
import type { CardDeckDetail } from '@/modules/Cards/CardDeck/Dto/CardDeckDetail';
import type { CardDeckEntriesUpdateRequest } from '@/modules/Cards/CardDeck/Dto/CardDeckEntriesUpdateRequest';
import type { CardDeckPage } from '@/modules/Cards/CardDeck/Dto/CardDeckPage';
import type { CardDeckQuery } from '@/modules/Cards/CardDeck/Dto/CardDeckQuery';
import type { CardDefinitionPage } from '@/modules/Cards/CardSet/Dto/CardDefinitionPage';
import type { CardDeckUpdateRequest } from '@/modules/Cards/CardDeck/Dto/CardDeckUpdateRequest';

export interface ICardDecksApi {
  findDecks(query?: CardDeckQuery, signal?: AbortSignal): Promise<CardDeckPage>;
  findCandidates(query: CardDeckCandidateQuery, signal?: AbortSignal): Promise<CardDefinitionPage>;
  getDeck(id: number, signal?: AbortSignal): Promise<CardDeckDetail>;
  createDeck(request: CardDeckCreateRequest, signal?: AbortSignal): Promise<CardDeck>;
  updateDeck(request: CardDeckUpdateRequest, signal?: AbortSignal): Promise<CardDeck>;
  deactivateDeck(id: number, signal?: AbortSignal): Promise<void>;
  updateDeckEntries(request: CardDeckEntriesUpdateRequest, signal?: AbortSignal): Promise<CardDeckDetail>;
}
