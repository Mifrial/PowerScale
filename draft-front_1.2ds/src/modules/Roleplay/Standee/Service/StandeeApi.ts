import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import type { StandeeCreateRequest } from '@/modules/Roleplay/Standee/Dto/StandeeCreateRequest';
import type { StandeeFrameWrite } from '@/modules/Roleplay/Standee/Dto/StandeeFrameWrite';
import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';
import type { StandeePage } from '@/modules/Roleplay/Standee/Dto/StandeePage';
import type { StandeePageQuery } from '@/modules/Roleplay/Standee/Dto/StandeePageQuery';
import type { StandeeUpdateRequest } from '@/modules/Roleplay/Standee/Dto/StandeeUpdateRequest';
import type { IStandeeApi } from '@/modules/Roleplay/Standee/Interface/IStandeeApi';

/** HTTP-транспорт каталога и админки наборов моделек. */
export class StandeeApi implements IStandeeApi {
  constructor(private readonly engine: Engine) {}

  async list(signal?: AbortSignal): Promise<StandeePack[]> {
    const response = await this.engine.runAction<StandeePack[]>('standee.list', undefined, signal);

    return this.requireData(response, 'Standee list is empty');
  }

  async findPage(query: StandeePageQuery, signal?: AbortSignal): Promise<StandeePage> {
    const response = await this.engine.runAction<StandeePage>('standee.findPage', query, signal);

    return this.requireData(response, 'Standee page is empty');
  }

  async get(id: number, signal?: AbortSignal): Promise<StandeePack> {
    const response = await this.engine.runAction<StandeePack>('standee.get', { id }, signal);

    return this.requireData(response, 'Standee is not found');
  }

  async create(request: StandeeCreateRequest, signal?: AbortSignal): Promise<StandeePack> {
    const response = await this.engine.runAction<StandeePack>('standee.create', request, signal);

    return this.requireData(response, 'Standee create returned no data');
  }

  async update(id: number, patch: StandeeUpdateRequest, signal?: AbortSignal): Promise<StandeePack> {
    const response = await this.engine.runAction<StandeePack>('standee.update', { id, ...patch }, signal);

    return this.requireData(response, 'Standee update returned no data');
  }

  async setFrame(
    packId: number,
    view: SceneStandeeView,
    request: StandeeFrameWrite & { assetId: number },
    signal?: AbortSignal,
  ): Promise<StandeePack> {
    const response = await this.engine.runAction<StandeePack>('standee.setFrame', { packId, view, ...request }, signal);

    return this.requireData(response, 'Standee frame set returned no data');
  }

  async replaceFrame(
    packId: number,
    view: SceneStandeeView,
    request: StandeeFrameWrite & { filePublicId: string },
    signal?: AbortSignal,
  ): Promise<StandeePack> {
    const response = await this.engine.runAction<StandeePack>(
      'standee.replaceFrame',
      { packId, view, ...request },
      signal,
    );

    return this.requireData(response, 'Standee frame replace returned no data');
  }

  async setListed(packId: number, listed: boolean, signal?: AbortSignal): Promise<StandeePack> {
    const response = await this.engine.runAction<StandeePack>('standee.setListed', { packId, listed }, signal);

    return this.requireData(response, 'Standee set listed returned no data');
  }

  async disable(packId: number, signal?: AbortSignal): Promise<void> {
    const response = await this.engine.runAction<unknown>('standee.disable', { packId }, signal);
    if (!response.success) {
      throw new Error(response.error?.message ?? 'Standee disable failed');
    }
  }

  private requireData<T>(response: ActionResponse<T>, fallbackMessage: string): T {
    if (response.success && response.data !== undefined && response.data !== null) return response.data;

    throw new Error(response.error?.message ?? fallbackMessage);
  }
}
