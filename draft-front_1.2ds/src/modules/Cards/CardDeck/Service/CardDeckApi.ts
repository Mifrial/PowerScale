import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import type { ICardDecksApi } from '@/modules/Cards/CardDeck/Interface/ICardDecksApi';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import type { CardDeckCandidateQuery } from '@/modules/Cards/CardDeck/Dto/CardDeckCandidateQuery';
import type { CardDeckCreateRequest } from '@/modules/Cards/CardDeck/Dto/CardDeckCreateRequest';
import type { CardDeckDetail } from '@/modules/Cards/CardDeck/Dto/CardDeckDetail';
import type { CardDeckEntriesUpdateRequest } from '@/modules/Cards/CardDeck/Dto/CardDeckEntriesUpdateRequest';
import type { CardDeckPage } from '@/modules/Cards/CardDeck/Dto/CardDeckPage';
import type { CardDeckQuery } from '@/modules/Cards/CardDeck/Dto/CardDeckQuery';
import type { CardDefinitionPage } from '@/modules/Cards/CardSet/Dto/CardDefinitionPage';
import type { CardDeckUpdateRequest } from '@/modules/Cards/CardDeck/Dto/CardDeckUpdateRequest';

/**
 * Транспорт колод карт.
 */
export class CardDeckApi implements ICardDecksApi {
  constructor(private readonly engine: Engine) {}

  async findDecks(query: CardDeckQuery = {}, signal?: AbortSignal): Promise<CardDeckPage> {
    return this.requireData(await this.engine.runAction<CardDeckPage>('cardDeck.findPage', query, signal));
  }

  async findCandidates(query: CardDeckCandidateQuery, signal?: AbortSignal): Promise<CardDefinitionPage> {
    return this.requireData(await this.engine.runAction<CardDefinitionPage>('cardDeck.findCandidates', query, signal));
  }

  async getDeck(id: number, signal?: AbortSignal): Promise<CardDeckDetail> {
    return this.requireData(await this.engine.runAction<CardDeckDetail>('cardDeck.get', { id }, signal));
  }

  async createDeck(request: CardDeckCreateRequest, signal?: AbortSignal): Promise<CardDeck> {
    return this.requireData(await this.engine.runAction<CardDeck>('cardDeck.create', request, signal));
  }

  async updateDeck(request: CardDeckUpdateRequest, signal?: AbortSignal): Promise<CardDeck> {
    return this.requireData(await this.engine.runAction<CardDeck>('cardDeck.update', request, signal));
  }

  async deactivateDeck(id: number, signal?: AbortSignal): Promise<void> {
    const response = await this.engine.runAction<null>('cardDeck.deactivate', { id }, signal);
    this.requireSuccess(response);
  }

  async updateDeckEntries(request: CardDeckEntriesUpdateRequest, signal?: AbortSignal): Promise<CardDeckDetail> {
    return this.requireData(await this.engine.runAction<CardDeckDetail>('cardDeck.updateEntries', request, signal));
  }

  private requireData<T>(response: ActionResponse<T>): T {
    if (response.success === true && response.data !== null) return response.data;

    throw new ActionFailure(
      response.error?.code ?? 'INTERNAL',
      response.error?.message ?? 'Не удалось выполнить запрос колод',
      response.error?.details,
    );
  }

  private requireSuccess(response: ActionResponse<unknown>): void {
    if (response.success === true) return;

    throw new ActionFailure(
      response.error?.code ?? 'INTERNAL',
      response.error?.message ?? 'Не удалось выполнить запрос колод',
      response.error?.details,
    );
  }
}
