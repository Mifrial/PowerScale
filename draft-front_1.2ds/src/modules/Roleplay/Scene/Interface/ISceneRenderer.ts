import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import type { SceneDistanceHint } from '@/modules/Roleplay/Scene/Dto/SceneDistanceHint';
import type { SceneEffectCue } from '@/modules/Roleplay/Scene/Dto/SceneEffectCue';
import type { SceneFacingHandle } from '@/modules/Roleplay/Scene/Dto/SceneFacingHandle';
import type { SceneNavRoute } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { SceneOverlayPaint } from '@/modules/Roleplay/Scene/Dto/SceneOverlayPaint';
import type { SceneFogOverlay } from '@/modules/Roleplay/Scene/Dto/SceneFogOverlay';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { SceneRendererDiagnostics } from '@/modules/Roleplay/Scene/Dto/SceneRendererDiagnostics';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import type { SceneStyle } from '@/modules/Roleplay/Scene/Dto/SceneStyle';
import type { SceneVertexTarget } from '@/modules/Roleplay/Scene/Dto/SceneVertexTarget';
import type { SceneViewport } from '@/modules/Roleplay/Scene/Dto/SceneViewport';
import type { SceneWaypoint } from '@/modules/Roleplay/Scene/Dto/SceneWaypoint';
import type { SceneAreaPreview } from '@/modules/Roleplay/Scene/Dto/SceneAreaPreview';

/** Граница renderer'а: состояние снаружи, Pixi внутри. */
export interface ISceneRenderer {
  attach(container: HTMLElement): Promise<void>;
  detach(): void;
  resize(width: number, height: number, dpr: number): void;
  setViewport(viewport: SceneViewport): void;
  setScene(model: SceneRenderModel): Promise<void>;
  setSelection(ids: number[]): void;
  /** Акторы видимых этажей: позиции и facing приходят снаружи. */
  setActors(actors: SceneActor[]): void;
  /** Плита активного этажа полупрозрачна: сквозь неё виден этаж ниже. */
  setSlabCutaway(enabled: boolean): void;
  /** Режим жеста: на время перетаскивания трава не пересобирается. */
  setEditing(editing: boolean): void;
  /** Оверлеи предпросмотра по полям; null — выключить. */
  setOverlayPaint(paints: readonly SceneOverlayPaint[] | null): void;
  /** Маршрут актора с участками по уровням; null — линия скрыта. */
  setRoute(route: SceneNavRoute | null): void;
  /** Маркеры шагов маршрута; пусто — слой скрыт. */
  setWaypoints(waypoints: readonly SceneWaypoint[]): void;
  /** Подписи дистанции у соседних фигур; пусто — слой скрыт. */
  setDistanceHints(hints: readonly SceneDistanceHint[]): void;
  /** Ручка взгляда у цели: свободный сектор доворота; null — убрать. */
  setFacingHandle(handle: SceneFacingHandle | null): void;
  /** Предпросмотр области действия; null — силуэт скрыт. */
  setAreaPreview(preview: SceneAreaPreview | null): void;
  /** Туман войны боя; null — слой скрыт. */
  setFogOverlay(overlay: SceneFogOverlay | null): void;
  /** Вершина, у которой видны ручки Безье; null — ручки скрыты. */
  setVertexFocus(target: SceneVertexTarget | null): void;
  /** Предварительная фигура во время протяжки; null — убрать превью. */
  setDraft(shape: SceneShape | null): void;
  /** Освещение и погода локации: вода, тон мира и дождь. */
  setSceneStyle(style: SceneStyle): void;
  /** Общая анимация сцены: огонь, вода и след; работает в preview/play. */
  setSceneAnimation(enabled: boolean): void;
  /** Одноразовый эффект в точке сцены: удар, вспышка, взрыв. */
  playEffect(cue: SceneEffectCue): Promise<void>;
  /** Анимация воды: специализированная настройка поверх общей. */
  setWaterAnimation(enabled: boolean): void;
  /** Крыши скрыты: тумблер обзора в редакторе и на карте. */
  setRoofsHidden(hidden: boolean): void;
  /** Точка под курсором: подсветка площадки перехода; null — убрать. */
  setHoverPoint(point: ScenePoint | null): void;
  /** Соотношение сторон текстуры ассета: высота / ширина; null — нет текстуры. */
  assetAspect(publicId: string | null): number | null;
  /** Снимок производительности: renderer, буфер, кадры, сборки. */
  diagnostics(): SceneRendererDiagnostics;
  render(): void;
  destroy(): void;
}
