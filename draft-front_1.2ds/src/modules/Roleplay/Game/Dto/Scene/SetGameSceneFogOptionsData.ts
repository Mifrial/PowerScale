/** Запрос настроек тумана войны сцены. */
export interface SetGameSceneFogOptionsData {
  sceneId: number;
  expectedStateVersion: number;
  fogEnabled: boolean;
  fogUnknownZone: boolean;
}
