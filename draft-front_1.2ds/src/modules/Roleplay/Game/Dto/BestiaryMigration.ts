/** Отчёт перевода шаблона существа на ревизию игры при спавне. */
export interface BestiaryMigration {
  applied: boolean;
  fromSpaceId: number;
  fromRevision: number;
  changes: string[];
  problems: string[];
}
