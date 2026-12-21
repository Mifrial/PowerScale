export interface ThemeResolutionSources {
  userPageThemes: Readonly<Record<string, string>>;
  userDefaultRef: string | null;
  builtInPageDefaults: Readonly<Record<string, string>>;
  globalDefaultRef: string;
}
