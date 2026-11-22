import type { BestiaryPage } from '@/modules/Roleplay/Bestiary/Dto/BestiaryPage';
import type { BestiaryQuery } from '@/modules/Roleplay/Bestiary/Dto/BestiaryQuery';

/** Публичная поверхность пикера: только выборка доступных существ. */
export interface IBestiaryPickerApi {
  findPage(query: BestiaryQuery, signal?: AbortSignal): Promise<BestiaryPage>;
}
