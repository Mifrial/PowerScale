import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';
import type { IBestiaryApi } from '@/modules/Roleplay/Bestiary/Interface/IBestiaryApi';
import type { BestiaryCopyRequest } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCopyRequest';
import type { BestiaryCopyResult } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCopyResult';
import type { BestiaryCreateRequest } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreateRequest';
import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryPage } from '@/modules/Roleplay/Bestiary/Dto/BestiaryPage';
import type { BestiaryQuery } from '@/modules/Roleplay/Bestiary/Dto/BestiaryQuery';
import { BestiaryApiError } from '@/modules/Roleplay/Bestiary/Dto/BestiaryApiError';

/** HTTP-транспорт Roleplay/Bestiary: пять действий редактора. */
export class BestiaryApi implements IBestiaryApi {
  constructor(private readonly engine: Engine) {}

  async create(request: BestiaryCreateRequest, signal?: AbortSignal): Promise<BestiaryCreature> {
    const response = await this.engine.runAction<BestiaryCreature>('bestiary.create', request, signal);

    return this.requireData(response, 'Bestiary create returned no data');
  }

  async get(id: number, gameId?: number, signal?: AbortSignal): Promise<BestiaryCreature> {
    const payload = gameId === undefined ? { id } : { id, gameId };
    const response = await this.engine.runAction<BestiaryCreature>('bestiary.get', payload, signal);

    return this.requireData(response, 'Bestiary get returned no data');
  }

  async findPage(query: BestiaryQuery, signal?: AbortSignal): Promise<BestiaryPage> {
    const response = await this.engine.runAction<BestiaryPage>('bestiary.findPage', query, signal);

    return this.requireData(response, 'Bestiary page is empty');
  }

  async update(
    id: number,
    expectedVersion: number,
    choices: Record<string, unknown>,
    tags?: string[],
    signal?: AbortSignal,
  ): Promise<BestiaryCreature> {
    const payload = tags === undefined ? { id, expectedVersion, choices } : { id, expectedVersion, choices, tags };
    const response = await this.engine.runAction<BestiaryCreature>('bestiary.update', payload, signal);

    return this.requireData(response, 'Bestiary update returned no data');
  }

  async publish(id: number, targetScope: BestiaryScope, signal?: AbortSignal): Promise<BestiaryCreature> {
    const response = await this.engine.runAction<BestiaryCreature>('bestiary.publish', { id, targetScope }, signal);

    return this.requireData(response, 'Bestiary publish returned no data');
  }

  async copyTo(request: BestiaryCopyRequest, signal?: AbortSignal): Promise<BestiaryCopyResult> {
    const response = await this.engine.runAction<BestiaryCopyResult>('bestiary.copyTo', request, signal);

    return this.requireData(response, 'Bestiary copy returned no data');
  }

  private requireData<T>(response: ActionResponse<T>, fallbackMessage: string): T {
    if (response.success && response.data) return response.data;

    const error = response.error;

    throw new BestiaryApiError(error?.code ?? 'INTERNAL', error?.message ?? fallbackMessage, error?.details);
  }
}
