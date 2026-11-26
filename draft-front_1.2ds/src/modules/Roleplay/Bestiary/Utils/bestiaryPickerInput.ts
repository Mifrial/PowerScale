import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';
import type { BestiaryQuery } from '@/modules/Roleplay/Bestiary/Dto/BestiaryQuery';
import type { SpawnBestiaryData } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryData';

/** Запрос списка существ из полей диалога. */
export function pickerQuery(scope: BestiaryScope, gameId: number, query: string, tagsText: string): BestiaryQuery {
  return {
    scope,
    gameId: scope === 'game' ? gameId : undefined,
    query: query.trim() || undefined,
    tags: tagsText
      .split(',')
      .map((tag) => tag.trim())
      .filter(Boolean),
    limit: 100,
  };
}

/** Тело спавна: пустые строки имён означают маску имён на сервере. */
export function pickerSpawnData(
  creatureId: number,
  count: number,
  namesText: string,
  idempotencyKey: string,
  variationId?: number,
  acknowledgeLoss?: boolean,
): SpawnBestiaryData {
  const result: SpawnBestiaryData = {
    creatureId,
    count: Math.min(Math.max(count, 1), 50),
    names: namesText
      .split('\n')
      .map((name) => name.trim())
      .filter(Boolean),
    idempotencyKey,
  };
  if (variationId !== undefined) result.variationId = variationId;
  if (acknowledgeLoss === true) result.acknowledgeLoss = true;

  return result;
}
