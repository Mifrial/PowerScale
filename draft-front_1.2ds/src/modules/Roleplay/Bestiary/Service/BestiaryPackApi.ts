import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryPack } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPack';
import type { BestiaryPackCreateRequest } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreateRequest';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiaryPackPage } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackPage';
import type { BestiaryPackQuery } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackQuery';
import type { BestiaryPackUpdateRequest } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackUpdateRequest';
import type { BestiaryVariationCandidateQuery } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryVariationCandidateQuery';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import type { PackVariationCreationResult } from '@/modules/Roleplay/Bestiary/Dto/Pack/PackVariationCreationResult';
import type { IBestiaryPackApi } from '@/modules/Roleplay/Bestiary/Interface/IBestiaryPackApi';
import type { BestiaryPage } from '@/modules/Roleplay/Bestiary/Dto/BestiaryPage';
import type { BestiaryPackCreatureQuery } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreatureQuery';
import type { IBestiaryPackPickerApi } from '@/modules/Roleplay/Bestiary/Interface/IBestiaryPackPickerApi';
import { BestiaryApiError } from '@/modules/Roleplay/Bestiary/Dto/BestiaryApiError';

/** HTTP-транспорт паков бестиария и пикера по вариациям. */
export class BestiaryPackApi implements IBestiaryPackApi, IBestiaryPackPickerApi {
  constructor(private readonly engine: Engine) {}

  async createPack(request: BestiaryPackCreateRequest, signal?: AbortSignal): Promise<BestiaryPack> {
    return this.requireData(
      await this.engine.runAction<BestiaryPack>('bestiary.createPack', request, signal),
      'Bestiary pack create returned no data',
    );
  }

  async updatePack(request: BestiaryPackUpdateRequest, signal?: AbortSignal): Promise<BestiaryPack> {
    return this.requireData(
      await this.engine.runAction<BestiaryPack>('bestiary.updatePack', request, signal),
      'Bestiary pack update returned no data',
    );
  }

  async setPackActive(packId: number, active: boolean, signal?: AbortSignal): Promise<BestiaryPack> {
    return this.requireData(
      await this.engine.runAction<BestiaryPack>('bestiary.setPackActive', { packId, active }, signal),
      'Bestiary pack state returned no data',
    );
  }

  async getPack(packId: number, signal?: AbortSignal): Promise<BestiaryPackView> {
    return this.requireData(
      await this.engine.runAction<BestiaryPackView>('bestiary.getPack', { packId }, signal),
      'Bestiary pack is empty',
    );
  }

  async findPackPage(query: BestiaryPackQuery, signal?: AbortSignal): Promise<BestiaryPackPage> {
    return this.requireData(
      await this.engine.runAction<BestiaryPackPage>('bestiary.findPackPage', query, signal),
      'Bestiary pack page is empty',
    );
  }

  async savePackTree(
    packId: number,
    sections: BestiarySection[],
    signal?: AbortSignal,
  ): Promise<{ sections: BestiarySection[] }> {
    return this.requireData(
      await this.engine.runAction<{ sections: BestiarySection[] }>(
        'bestiary.savePackTree',
        { packId, sections },
        signal,
      ),
      'Bestiary pack tree returned no data',
    );
  }

  async createVariation(
    packId: number,
    sourceVariationId: number | null,
    spaceId: number,
    revision: number,
    signal?: AbortSignal,
  ): Promise<PackVariationCreationResult> {
    return this.requireData(
      await this.engine.runAction<PackVariationCreationResult>(
        'bestiary.createPackVariation',
        { packId, sourceVariationId, spaceId, revision },
        signal,
      ),
      'Bestiary variation returned no data',
    );
  }

  async setVariationActive(variationId: number, active: boolean, signal?: AbortSignal): Promise<BestiaryPackVariation> {
    return this.requireData(
      await this.engine.runAction<BestiaryPackVariation>(
        'bestiary.setPackActiveVariation',
        { variationId, active },
        signal,
      ),
      'Bestiary variation state returned no data',
    );
  }

  async setCreature(
    variationId: number,
    creatureId: number,
    sectionCode: string | null,
    sortOrder: number,
    signal?: AbortSignal,
  ): Promise<BestiaryPackCreature> {
    return this.requireData(
      await this.engine.runAction<BestiaryPackCreature>(
        'bestiary.setPackCreature',
        { variationId, creatureId, sectionCode, sortOrder },
        signal,
      ),
      'Bestiary pack creature returned no data',
    );
  }

  async moveCreature(
    variationId: number,
    creatureId: number,
    sectionCode: string | null,
    signal?: AbortSignal,
  ): Promise<BestiaryPackCreature> {
    return this.requireData(
      await this.engine.runAction<BestiaryPackCreature>(
        'bestiary.movePackCreature',
        { variationId, creatureId, sectionCode },
        signal,
      ),
      'Bestiary pack creature returned no data',
    );
  }

  async removeCreature(variationId: number, creatureId: number, signal?: AbortSignal): Promise<void> {
    await this.engine.runAction('bestiary.removePackCreature', { variationId, creatureId }, signal);
  }

  async findForVariations(query: BestiaryPackCreatureQuery, signal?: AbortSignal): Promise<BestiaryPage> {
    return this.requireData(
      await this.engine.runAction<BestiaryPage>('bestiary.findPackCreatures', query, signal),
      'Bestiary pack picker is empty',
    );
  }

  async findVariationCandidates(
    query: BestiaryVariationCandidateQuery,
    signal?: AbortSignal,
  ): Promise<{ items: BestiaryCreature[] }> {
    return this.requireData(
      await this.engine.runAction<{ items: BestiaryCreature[] }>('bestiary.findVariationCandidates', query, signal),
      'Bestiary variation candidates are empty',
    );
  }

  private requireData<T>(response: ActionResponse<T>, fallbackMessage: string): T {
    if (response.success && response.data) return response.data;
    const error = response.error;
    throw new BestiaryApiError(error?.code ?? 'INTERNAL', error?.message ?? fallbackMessage, error?.details);
  }
}
