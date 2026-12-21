import type { ThemeDefinition } from 'vuetify';

export interface ThemeApplyPort {
  readonly name: { readonly value: string };
  readonly themes: { value: Record<string, ThemeDefinition> };
  change(themeName: string): void;
}
