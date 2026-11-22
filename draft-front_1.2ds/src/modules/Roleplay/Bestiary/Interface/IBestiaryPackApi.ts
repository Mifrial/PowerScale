import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryVariationCandidateQuery } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryVariationCandidateQuery';
import type { BestiaryPack } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPack';
import type { BestiaryPackCreateRequest } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreateRequest';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiaryPackPage } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackPage';
import type { BestiaryPackQuery } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackQuery';
import type { BestiaryPackUpdateRequest } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackUpdateRequest';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import type { PackVariationCreationResult } from '@/modules/Roleplay/Bestiary/Dto/Pack/PackVariationCreationResult';

/** Транспорт редактора паков бестиария. */
export interface IBestiaryPackApi {
  createPack(request: BestiaryPackCreateRequest, signal?: AbortSignal): Promise<BestiaryPack>;
  updatePack(request: BestiaryPackUpdateRequest, signal?: AbortSignal): Promise<BestiaryPack>;
  setPackActive(packId: number, active: boolean, signal?: AbortSignal): Promise<BestiaryPack>;
  getPack(packId: number, signal?: AbortSignal): Promise<BestiaryPackView>;
  findPackPage(query: BestiaryPackQuery, signal?: AbortSignal): Promise<BestiaryPackPage>;
  savePackTree(
    packId: number,
    sections: BestiarySection[],
    signal?: AbortSignal,
  ): Promise<{ sections: BestiarySection[] }>;
  createVariation(
    packId: number,
    sourceVariationId: number | null,
    spaceId: number,
    revision: number,
    signal?: AbortSignal,
  ): Promise<PackVariationCreationResult>;
  setVariationActive(variationId: number, active: boolean, signal?: AbortSignal): Promise<BestiaryPackVariation>;
  setCreature(
    variationId: number,
    creatureId: number,
    sectionCode: string | null,
    sortOrder: number,
    signal?: AbortSignal,
  ): Promise<BestiaryPackCreature>;
  moveCreature(
    variationId: number,
    creatureId: number,
    sectionCode: string | null,
    signal?: AbortSignal,
  ): Promise<BestiaryPackCreature>;
  removeCreature(variationId: number, creatureId: number, signal?: AbortSignal): Promise<void>;
  findVariationCandidates(
    query: BestiaryVariationCandidateQuery,
    signal?: AbortSignal,
  ): Promise<{ items: BestiaryCreature[] }>;
}
