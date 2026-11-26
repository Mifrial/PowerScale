import type { SpawnBestiaryData } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryData';

/** Экземпляр, подготовленный к материализации: пустое имя — маска имени на сервере. */
export interface PickerInstance {
  name: string;
}

/** Тело спавна: каждый экземпляр — отдельная строка с собственным именем. */
export function pickerSpawnData(
  creatureId: number,
  variationId: number,
  instances: PickerInstance[],
  idempotencyKey: string,
  acknowledgeLoss?: boolean,
): SpawnBestiaryData {
  const result: SpawnBestiaryData = {
    creatureId,
    count: Math.min(Math.max(instances.length, 1), 50),
    names: instances.map((instance) => instance.name),
    idempotencyKey,
    variationId,
  };
  if (acknowledgeLoss === true) result.acknowledgeLoss = true;

  return result;
}
