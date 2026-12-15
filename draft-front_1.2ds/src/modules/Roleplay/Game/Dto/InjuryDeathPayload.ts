/** Проверка на смерть во вложении увечья. */
export interface InjuryDeathPayload {
  roll: Record<string, unknown>;
  died: boolean;
}
