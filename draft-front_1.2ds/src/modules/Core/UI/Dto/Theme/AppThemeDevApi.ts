export interface AppThemeDevApi {
  list(): string[];
  get(): string;
  set(ref: string): void;
}
