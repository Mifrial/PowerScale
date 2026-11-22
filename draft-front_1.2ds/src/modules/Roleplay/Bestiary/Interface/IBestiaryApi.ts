import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';
import type { BestiaryCopyRequest } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCopyRequest';
import type { BestiaryCopyResult } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCopyResult';
import type { BestiaryCreateRequest } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreateRequest';
import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryPage } from '@/modules/Roleplay/Bestiary/Dto/BestiaryPage';
import type { BestiaryQuery } from '@/modules/Roleplay/Bestiary/Dto/BestiaryQuery';

/** Транспорт редактора существ. */
export interface IBestiaryApi {
  create(request: BestiaryCreateRequest, signal?: AbortSignal): Promise<BestiaryCreature>;
  get(id: number, gameId?: number, signal?: AbortSignal): Promise<BestiaryCreature>;
  findPage(query: BestiaryQuery, signal?: AbortSignal): Promise<BestiaryPage>;
  update(
    id: number,
    expectedVersion: number,
    choices: Record<string, unknown>,
    tags?: string[],
    signal?: AbortSignal,
  ): Promise<BestiaryCreature>;
  publish(id: number, targetScope: BestiaryScope, signal?: AbortSignal): Promise<BestiaryCreature>;
  /** Перенос в другую область/игру с auto-remap'ом и конфликтами. */
  copyTo(request: BestiaryCopyRequest, signal?: AbortSignal): Promise<BestiaryCopyResult>;
}
