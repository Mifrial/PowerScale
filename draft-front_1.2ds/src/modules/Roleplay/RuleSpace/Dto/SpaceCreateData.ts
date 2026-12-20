export interface SpaceCreateData {
  name: string;
  description: string;
  /** Явный код URL; пусто — из названия. */
  code?: string | null;
  inheritFrom?: number | null;
}
