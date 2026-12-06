/** Снимок рендера сцены для диагностики производительности. */
export interface SceneRendererDiagnostics {
  rendererType: 'webgl' | 'webgpu' | 'unknown';
  rendererName: string;
  /** Браузер отдал программный растеризатор вместо GPU. */
  software: boolean;
  cssWidth: number;
  cssHeight: number;
  canvasWidth: number;
  canvasHeight: number;
  dpr: number;
  resolution: number;
  refreshRate: number;
  maxFps: number;
  fps: number;
  frameP50Ms: number;
  frameP95Ms: number;
  frameMaxMs: number;
  renderP50Ms: number;
  renderP95Ms: number;
  renderMaxMs: number;
  rendersPerSecond: number;
  renderCount: number;
  tickerStarted: boolean;
  /** Активные анимационные тикеры: вода, огонь, след, дождь. */
  activeTickers: string[];
  sceneMode: string;
  sceneBoards: number;
  sceneElements: number;
  sceneEnclosures: number;
  waterNodes: number;
  waterlineNodes: number;
  fireNodes: number;
  sceneBuildCount: number;
  sceneBuildLastMs: number;
  sceneBuildP95Ms: number;
  actorsBuildCount: number;
  actorsBuildLastMs: number;
  actorsBuildP95Ms: number;
  overlayBuildCount: number;
  overlayBuildLastMs: number;
  overlayBuildP95Ms: number;
}
