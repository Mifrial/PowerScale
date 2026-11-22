import type { BestiaryPage } from '@/modules/Roleplay/Bestiary/Dto/BestiaryPage';
import type { BestiaryPackCreatureQuery } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreatureQuery';

/** Узкий фасад выборки существ по вариациям подключённых паков. */
export interface IBestiaryPackPickerApi {
  findForVariations(query: BestiaryPackCreatureQuery, signal?: AbortSignal): Promise<BestiaryPage>;
}
