/** Материализованный лист существа: choices и снимок sheet на ревизии. */
export interface BestiaryVersion {
  choices: Record<string, unknown>;
  sheet: Record<string, unknown>;
  spaceId: number;
  spaceCode: string;
  rulesRevision: number;
}
