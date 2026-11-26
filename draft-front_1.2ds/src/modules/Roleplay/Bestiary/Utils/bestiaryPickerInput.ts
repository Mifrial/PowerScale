import type { SpawnBestiaryData } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryData';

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
