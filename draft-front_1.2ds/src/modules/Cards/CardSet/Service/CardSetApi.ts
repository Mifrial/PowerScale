import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import type { ICardSetsApi } from '@/modules/Cards/CardSet/Interface/ICardSetsApi';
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

/**
 * Транспорт наборов и определений карт.
 */
export class CardSetApi implements ICardSetsApi {
  constructor(private readonly engine: Engine) {}

  async findSets(query: CardSetQuery = {}, signal?: AbortSignal): Promise<CardSetPage> {
    return this.requireData(await this.engine.runAction<CardSetPage>('cardSet.findPage', query, signal));
  }

  async getSet(setId: number, signal?: AbortSignal): Promise<CardSet> {
    return this.requireData(await this.engine.runAction<CardSet>('cardSet.get', { setId }, signal));
  }

  async createSet(request: CardSetCreateRequest, signal?: AbortSignal): Promise<CardSet> {
    return this.requireData(await this.engine.runAction<CardSet>('cardSet.create', request, signal));
  }

  async updateSet(request: CardSetUpdateRequest, signal?: AbortSignal): Promise<CardSet> {
    return this.requireData(await this.engine.runAction<CardSet>('cardSet.update', request, signal));
  }

  async deactivateSet(setId: number, signal?: AbortSignal): Promise<void> {
    const res = await this.engine.runAction<null>('cardSet.deactivate', { setId }, signal);
    this.requireSuccess(res);
  }

  async findCards(query: CardDefinitionQuery = {}, signal?: AbortSignal): Promise<CardDefinitionPage> {
    return this.requireData(await this.engine.runAction<CardDefinitionPage>('card.findPage', query, signal));
  }

  async getCard(id: number, signal?: AbortSignal): Promise<CardDefinition> {
    return this.requireData(await this.engine.runAction<CardDefinition>('card.get', { id }, signal));
  }

  async createCard(request: CardDefinitionCreateRequest, signal?: AbortSignal): Promise<CardDefinition> {
    return this.requireData(await this.engine.runAction<CardDefinition>('card.create', request, signal));
  }

  async updateCard(request: CardDefinitionUpdateRequest, signal?: AbortSignal): Promise<CardDefinition> {
    return this.requireData(await this.engine.runAction<CardDefinition>('card.update', request, signal));
  }

  async deactivateCard(id: number, signal?: AbortSignal): Promise<void> {
    const res = await this.engine.runAction<null>('card.deactivate', { id }, signal);
    this.requireSuccess(res);
  }

  getCardImageUrl(fileId: number): string {
    return `${this.engine.getBaseUrl()}/cards/image/${fileId}`;
  }

  private requireData<T>(response: ActionResponse<T>): T {
    if (response.success === true && response.data !== null) return response.data;

    throw new ActionFailure(
      response.error?.code ?? 'INTERNAL',
      response.error?.message ?? 'Не удалось выполнить запрос наборов карт',
      response.error?.details,
    );
  }

  private requireSuccess(response: ActionResponse<unknown>): void {
    if (response.success === true) return;

    throw new ActionFailure(
      response.error?.code ?? 'INTERNAL',
      response.error?.message ?? 'Не удалось выполнить запрос наборов карт',
      response.error?.details,
    );
  }
}
