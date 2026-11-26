/** Существо вариации в отчёте совместимости. */
export interface BestiaryPackCompatibilityCreature {
  creatureId: number;
  creatureName: string;
  status: 'unchanged' | 'changed' | 'conflicted';
  changes: string[];
  problems: string[];
  warning?: string | null;
}
