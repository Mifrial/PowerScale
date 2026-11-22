/** Вход game.spawnBestiary: ключ — клиентский UUID, а не вывод из тела. */
export interface SpawnBestiaryData {
  creatureId: number;
  count: number;
  names: string[];
  idempotencyKey: string;
  sessionId?: number;
  /** Вариация пака бестиария, из которой взято существо. */
  variationId?: number;
}
