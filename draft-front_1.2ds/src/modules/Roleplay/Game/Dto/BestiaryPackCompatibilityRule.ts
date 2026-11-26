/** Отличия правила между вариацией пака и ревизией игры. */
export interface BestiaryPackCompatibilityRule {
  code: string;
  name: string;
  status: 'changed' | 'added' | 'removed';
  sourceName: string;
  targetName: string;
}
