import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';
import type { BestiaryPackCreatureQuery } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreatureQuery';

/** Собирает запрос пикера по вариациям подключённых паков. */
export function packPickerQuery(
  scope: BestiaryScope,
  variationIds: number[],
  query: string,
  tagsText: string,
): BestiaryPackCreatureQuery {
  const result: BestiaryPackCreatureQuery = { scope, variationIds, query: query.trim() };
  const tags = tagsText
    .split(',')
    .map((tag) => tag.trim())
    .filter((tag) => tag !== '');
  if (tags.length > 0) result.tags = tags;

  return result;
}
