import {
  Application,
  ColorMatrixFilter,
  Container,
  Geometry,
  Graphics,
  Mesh,
  RendererType,
  Sprite,
  Text,
  Texture,
  UPDATE_PRIORITY,
} from 'pixi.js';
import type { Shader, WebGLRenderer } from 'pixi.js';
import type { ImageContentBox } from '@/modules/Core/File/Dto/ImageContentBox';
import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneBounds } from '@/modules/Roleplay/Scene/Dto/SceneBounds';
import type { SceneDistanceHint } from '@/modules/Roleplay/Scene/Dto/SceneDistanceHint';
import type { SceneEffectCue } from '@/modules/Roleplay/Scene/Dto/SceneEffectCue';
import type { SceneFxReaction } from '@/modules/Roleplay/Scene/Dto/SceneFxReaction';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneFacingHandle } from '@/modules/Roleplay/Scene/Dto/SceneFacingHandle';
import type { SceneGrassTuft } from '@/modules/Roleplay/Scene/Dto/SceneGrassTuft';
import type { SceneGrassInset } from '@/modules/Roleplay/Scene/Dto/SceneGrassInset';
import type {
  SceneOverlayBand,
  SceneOverlayMask,
  SceneOverlayPaint,
} from '@/modules/Roleplay/Scene/Dto/SceneOverlayPaint';
import type { SceneNavRoute, SceneNavSegment } from '@/modules/Roleplay/Scene/Dto/SceneNavMesh';
import type { SceneFogOverlay } from '@/modules/Roleplay/Scene/Dto/SceneFogOverlay';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { SceneRendererDiagnostics } from '@/modules/Roleplay/Scene/Dto/SceneRendererDiagnostics';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import type { SceneStyle } from '@/modules/Roleplay/Scene/Dto/SceneStyle';
import type { SceneVertexPart, SceneVertexTarget } from '@/modules/Roleplay/Scene/Dto/SceneVertexTarget';
import type { SceneViewport } from '@/modules/Roleplay/Scene/Dto/SceneViewport';
import type { SceneWaypoint } from '@/modules/Roleplay/Scene/Dto/SceneWaypoint';
import type { SceneAreaPreview } from '@/modules/Roleplay/Scene/Dto/SceneAreaPreview';
import type { SceneLayerName } from '@/modules/Roleplay/Scene/Enum/SceneLayerName';
import type { SceneEffectSheetId } from '@/modules/Roleplay/Scene/Enum/SceneEffectSheetId';
import type { ISceneRenderer } from '@/modules/Roleplay/Scene/Interface/ISceneRenderer';
import type { SceneDecorPaint } from '@/modules/Roleplay/Scene/Service/SceneDecorService';
import type { SceneWaterNode } from '@/modules/Roleplay/Scene/Service/SceneWaterService';
import { SceneShapePainter } from '@/modules/Roleplay/Scene/Service/SceneShapePainter';
import { SceneDecorService } from '@/modules/Roleplay/Scene/Service/SceneDecorService';
import type { SceneActorPaint } from '@/modules/Roleplay/Scene/Service/SceneActorService';
import { SceneActorService } from '@/modules/Roleplay/Scene/Service/SceneActorService';
import { SceneStandeeService } from '@/modules/Roleplay/Scene/Service/SceneStandeeService';
import { sceneGameFogMaskService } from '@/modules/Roleplay/Scene/Service/SceneGameFogMaskService';
import { SceneBridgeService } from '@/modules/Roleplay/Scene/Service/SceneBridgeService';
import { sceneRampBlockedShare } from '@/modules/Roleplay/Scene/Service/SceneDeck';
import {
  sceneDecorFootprint,
  sceneDecorSilhouette,
  sceneFootprintShape,
  sceneSilhouetteShape,
  type SceneWorldFootprint,
} from '@/modules/Roleplay/Scene/Service/SceneDecorFootprint';
import { SCENE_LIGHTING_PRESETS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_LIGHTING_PRESETS';
import { SCENE_PERF } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_PERF';
import { SCENE_RENDER_BUDGET } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_RENDER_BUDGET';
import { SCENE_WEATHER_PRESETS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WEATHER_PRESETS';
import { SCENE_FX_HITS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX_HITS';
import { SCENE_FOG_OVERLAY } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FOG_OVERLAY';
import {
  SCENE_FX_ACTOR,
  SCENE_FX_ACTOR_SHEETS,
  SCENE_FX_AURAS,
  SCENE_FX_CONE_SHEETS,
  SCENE_FX_WAVE,
  SCENE_FX_WAVES,
} from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX';
import type { SceneEffectSheetTextures } from '@/modules/Roleplay/Scene/Dto/SceneEffectSheetTextures';
import { SceneEffectNode } from '@/modules/Roleplay/Scene/Service/SceneEffectNode';
import { SceneEffectHitService } from '@/modules/Roleplay/Scene/Service/SceneEffectHitService';
import { SceneShockwaveFilter } from '@/modules/Roleplay/Scene/Service/SceneShockwaveFilter';
import { sceneEffectSheetService } from '@/modules/Roleplay/Scene/Service/Instance/sceneEffectSheetService';
import { SceneGrassMeshService } from '@/modules/Roleplay/Scene/Service/SceneGrassMeshService';
import { SceneRainService } from '@/modules/Roleplay/Scene/Service/SceneRainService';
import { SceneGrassService } from '@/modules/Roleplay/Scene/Service/SceneGrassService';
import { SceneGrassShader } from '@/modules/Roleplay/Scene/Service/SceneGrassShader';
import type { SceneGrassShaderHandle } from '@/modules/Roleplay/Scene/Service/SceneGrassShader';
import { SceneGrassTextureService } from '@/modules/Roleplay/Scene/Service/SceneGrassTextureService';
import { SceneGrassTrailService } from '@/modules/Roleplay/Scene/Service/SceneGrassTrailService';
import {
  isSceneRoof,
  isWalkableRoof,
  sceneSurfaceElevation,
  sceneWaterDepth,
} from '@/modules/Roleplay/Scene/Service/SceneHeight';
import { sceneBodyHeight } from '@/modules/Roleplay/Scene/Service/SceneSight';
import type { SceneRoofHatch } from '@/modules/Roleplay/Scene/Service/SceneRoofHatch';
import { sceneRoofHatches } from '@/modules/Roleplay/Scene/Service/SceneRoofHatch';
import { SceneTerrainBlendService } from '@/modules/Roleplay/Scene/Service/SceneTerrainBlendService';
import { SceneTerrainPainter } from '@/modules/Roleplay/Scene/Service/SceneTerrainPainter';
import { SceneFurnitureService } from '@/modules/Roleplay/Scene/Service/SceneFurnitureService';
import { SceneFireFlame } from '@/modules/Roleplay/Scene/Service/SceneFireAnimation';
import { SCENE_WAYPOINT } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WAYPOINT';
import { SCENE_DISTANCE_HINT } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_DISTANCE_HINT';
import { SCENE_FACING } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FACING';
import { SCENE_AREA_PREVIEW } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_AREA_PREVIEW';
import { SCENE_DRAW_ZOOM } from '@/modules/Roleplay/Scene/Service/SceneZoom';
import { SceneTerrainPatternService } from '@/modules/Roleplay/Scene/Service/SceneTerrainPatternService';
import { SceneTerrainTextureService } from '@/modules/Roleplay/Scene/Service/SceneTerrainTextureService';
import { SceneStairSurfaceService } from '@/modules/Roleplay/Scene/Service/SceneStairSurface';
import { SceneTextureCache } from '@/modules/Roleplay/Scene/Service/SceneTextureCache';
import { sceneTerrainRank } from '@/modules/Roleplay/Scene/Service/SceneSurfaceService';
import { sceneIslandShores } from '@/modules/Roleplay/Scene/Service/SceneIslandShoreService';
import type { SceneIslandShore } from '@/modules/Roleplay/Scene/Service/SceneIslandShoreService';
import { SCENE_WALL_MATERIAL } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WALL_MATERIAL';
import { sceneWallService } from '@/modules/Roleplay/Scene/Service/Instance/sceneWallService';
import { SceneWaterObstacleService } from '@/modules/Roleplay/Scene/Service/SceneWaterObstacleService';
import { SceneWaterService, isShaderWater } from '@/modules/Roleplay/Scene/Service/SceneWaterService';
import { SCENE_RENDERER_PREFERENCE } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_RENDERER_PREFERENCE';
import { SCENE_FLOOR } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FLOOR';
import { SCENE_ROOF } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_ROOF';
import { sceneGeometryService } from '@/modules/Roleplay/Scene/Service/Instance/sceneGeometryService';
import { scenePixelBudgetService } from '@/modules/Roleplay/Scene/Service/Instance/scenePixelBudgetService';
import { sceneRefreshRateService } from '@/modules/Roleplay/Scene/Service/Instance/sceneRefreshRateService';
import { sceneCurveService } from '@/modules/Roleplay/Scene/Service/Instance/sceneCurveService';
import { sceneRibbonService } from '@/modules/Roleplay/Scene/Service/Instance/sceneRibbonService';
import { sceneFloorPlanService } from '@/modules/Roleplay/Scene/Service/Instance/sceneFloorPlanService';
import { sceneCanRotate, sceneRotateGrip, sceneRotation } from '@/modules/Roleplay/Scene/Service/SceneRotation';
import { sceneSurfaceSpecOf, surfaceIsRoofAt } from '@/modules/Roleplay/Scene/Service/SceneSurfaceSpec';
import type { SceneFloor, SceneFloorPlan } from '@/modules/Roleplay/Scene/Service/SceneFloorPlanService';

/** Вода и её анимация на видимом этаже. */
interface WaterEntry {
  elementId: number;
  node: SceneWaterNode;
}

/**
 * Материалы, которые могут стать порогом двери, и их приоритет.
 *
 * Порог повторяет пол рядом. Если полы разные с двух сторон, побеждает более
 * «пол»: доски и плитка важнее грунта улицы.
 */
const THRESHOLD_RANK: Record<string, number> = {
  wood: 0,
  tile: 0,
  stone: 1,
  ice: 2,
  dirt: 3,
  sand: 3,
  mud: 3,
};

/** Этаж, нарисованный в своей группе мира корня. */
interface SceneFieldRender {
  boardId: number;
  group: Container;
  layers: Partial<Record<SceneLayerName, Container>>;
  /** Содержательные слои: на них ложится тонировка освещения. */
  content: Container;
  /** Фильтр тонировки этажа; в дневном свете отключён. */
  tint: ColorMatrixFilter;
  /** Масштаб этажа в мире корня. */
  scale: number;
}

/** Спрайт тумана поля: текстура и её канва переиспользуются между тиками. */
interface FogSpriteHandle {
  sprite: Sprite;
  texture: Texture;
  canvas: HTMLCanvasElement;
  context: CanvasRenderingContext2D | null;
  image: ImageData | null;
  columns: number;
  rows: number;
  /** Промежуточная канва с запасом под размытие у маски боя. */
  sourceCanvas?: HTMLCanvasElement;
  sourceContext?: CanvasRenderingContext2D | null;
}

/**
 * PixiJS-рендерер локаций: подложка, сетка, фигуры, декор и выделение.
 *
 * Доменное состояние остаётся снаружи; renderer получает готовую модель.
 */
export class PixiSceneRenderer implements ISceneRenderer {
  private app: Application | null = null;

  private host: HTMLElement | null = null;

  private world: Container | null = null;

  /** Слои активного этажа: в них рисуются сетка, выделение и ручки. */
  private layers: Partial<Record<SceneLayerName, Container>> = {};

  /**
   * Видимые этажи как группы мира корня.
   *
   * Каждый этаж — своя группа слоёв, преобразованная вложением в координаты
   * корня. Смена этажа меняет состав групп, а не мир: камера остаётся на
   * месте.
   */
  private fields: SceneFieldRender[] = [];

  private activeField: SceneFieldRender | null = null;

  /** Зоны, сетка и фигуры живут над всеми этажами, а не в слое активного поля. */
  private zoneLayer: Container | null = null;

  private gridTopLayer: Container | null = null;

  private tokenLayer: Container | null = null;

  /** Круги целей области действия: поверх фигур, чтобы подсветка не пряталась под силуэтом. */
  private areaTargetLayer: Container | null = null;

  /** Маркеры шагов поверх фигур: номер шага не должен прятаться за манекеном. */
  private waypointLayer: Container | null = null;

  /** Подписи дистанции над фигурами: отдельный слой, чтобы не мешать шагам. */
  private hintLayer: Container | null = null;

  private readonly zoneFieldLayers = new Map<number, Container>();

  private readonly tokenFieldLayers = new Map<number, Container>();

  private readonly areaTargetFieldLayers = new Map<number, Container>();

  private readonly waypointFieldLayers = new Map<number, Container>();

  private readonly hintFieldLayers = new Map<number, Container>();

  /** Ручка взгляда: сектор свободного доворота у цели. */
  private facingHandle: SceneFacingHandle | null = null;

  /** Предпросмотр области действия: силуэт конуса и дуга наведения. */
  private areaPreview: SceneAreaPreview | null = null;

  /** Туман войны боя: маски полей и воспоминания. */
  private fogOverlay: SceneFogOverlay | null = null;

  /** Масштаб текущего этажа в мире корня: от него зависят толщины линий. */
  private fieldScale = 1;

  /** Плита активного этажа полупрозрачна: сквозь неё виден этаж ниже. */
  private slabCutaway = true;

  /** План видимых этажей текущей сборки. */
  private floorPlan: SceneFloorPlan | null = null;

  /**
   * Последняя посчитанная окклюзия актора.
   *
   * Перекрытие зависит от точки, уровня и видимости крыши, но не от зума и не
   * от наведения: по одному ключу на актора хватает, чтобы не перебирать
   * элементы сцены на каждое событие колеса и каждое движение мыши.
   */
  private readonly occlusionByActor = new Map<number, { key: string; occluded: boolean }>();

  private model: SceneRenderModel | null = null;

  /** Границы активного поля: по ним открываются концы рек, упёршиеся в край. */
  private boardBounds: SceneBounds | null = null;

  private viewport: SceneViewport | null = null;

  private draftShape: SceneShape | null = null;

  private draftGraphics: Graphics | null = null;

  /** Точка под курсором в предпросмотре: подсветка площадки перехода. */
  private hoverPoint: ScenePoint | null = null;

  /** Нарисованная подсветка площадки; своя, чтобы не чистить чужие gizmos. */
  private hoverGraphics: Graphics | null = null;

  private vertexFocus: SceneVertexTarget | null = null;

  private readonly textures = new SceneTextureCache();

  /** Видимые рамки ассетов: по ним hit-test считает аспект видимой массы. */
  private readonly contentBoxes = new Map<string, ImageContentBox>();

  private readonly patterns = new SceneTerrainPatternService();

  /** Мебель: процедурный рисунок сверху. */
  private readonly furniture = new SceneFurnitureService();

  private readonly materials = new SceneTerrainTextureService();

  /** Подложки маршей: материал пола, выложенный досками по проступям. */
  private readonly stairSurfaces = new SceneStairSurfaceService(this.patterns, this.materials);

  private readonly painter = new SceneShapePainter();

  private readonly decor = new SceneDecorService(this.textures);

  private readonly blend = new SceneTerrainBlendService();

  private readonly terrain = new SceneTerrainPainter(this.patterns, this.materials, this.blend);

  private readonly grassTextures = new SceneGrassTextureService(this.materials, this.patterns);

  private readonly grass = new SceneGrassService(sceneGeometryService, this.grassTextures);

  private readonly grassShader = new SceneGrassShader();

  private readonly grassMesh = new SceneGrassMeshService();

  private readonly grassTrail = new SceneGrassTrailService();

  private carpet: SceneGrassShaderHandle | null = null;

  private readonly standees = new SceneStandeeService();

  private readonly actorService: SceneActorService = new SceneActorService(this.standees);

  private readonly bridge = new SceneBridgeService();

  private actors: SceneActor[] = [];

  private readonly actorNodes = new Map<number, SceneActorPaint>();

  /** Маркеры-точки: узел -> масштаб поля; масштабируются обратно зума. */
  private readonly pointNodes = new Map<Graphics, number>();

  private readonly propY = new Map<Container, number>();

  /** Готовые оверлеи по полям; их считает сервис, рендерер только рисует. */
  private readonly overlayPaints = new Map<number, SceneOverlayPaint>();

  /**
   * Спрайты тумана по полям: живут между тиками, меняется только альфа.
   *
   * Туман считается на всех видимых этажах, поэтому у каждого поля своя
   * текстура в его координатах; общая одна не годится.
   */
  private readonly fogSprites = new Map<number, FogSpriteHandle>();

  /** Текстуры тумана войны боя по полям: маска боя своя, не витринная. */
  private readonly gameFogSprites = new Map<number, FogSpriteHandle>();

  /** Полосы стоимости, уже нарисованные на слое поля. */
  private readonly costPaints = new Map<number, readonly SceneOverlayBand[]>();

  /** Маршрут выбранного актора с участками по уровням. */
  private route: SceneNavRoute | null = null;

  /** Маркеры шагов маршрута: номера поверх линии. */
  private waypoints: readonly SceneWaypoint[] = [];

  private distanceHints: readonly SceneDistanceHint[] = [];

  /** Идёт жест редактирования: траву не перестраиваем, иначе река тормозит. */
  private editing = false;

  private readonly water = new SceneWaterService(this.materials);

  /** Дождь поверх мира: капли живут в координатах экрана. */
  private readonly rain = new SceneRainService();

  /** Освещение и погода локации; по умолчанию день без эффектов. */
  private style: SceneStyle = { lighting: 'day', weather: 'none' };

  private readonly waterObstacles = new SceneWaterObstacleService();

  private waterNodes: WaterEntry[] = [];

  /** Кромки декора у воды: маска качается, чтобы линия не была статичной. */
  private waterlineNodes: WaterEntry[] = [];

  /** Специализированный выключатель тяжёлой анимации воды. */
  private waterAnimationEnabled = true;

  /** Общий выключатель анимаций сцены: вода, огонь и след. */
  private animationEnabled = true;

  private fireNodes: SceneFireFlame[] = [];

  private fireElapsed = 0;

  private fireTickerActive = false;

  /** Крыши скрыты: тумблер обзора, а не свойство локации. */
  private roofsHidden = false;

  private waterElapsed = 0;

  private waterTickerActive = false;

  private readonly handleWaterTick = (ticker: { deltaMS: number }): void => {
    // Долгий кадр не должен разом прокручивать воду: иначе после подвисания
    // картинка дёргается. Ограничиваем шаг времени, вода просто чуть
    // отстаёт от реального времени.
    this.waterElapsed += Math.min(ticker.deltaMS, 50) / 1000;
    for (const entry of this.waterNodes) {
      entry.node.update(this.waterElapsed);
    }

    for (const entry of this.waterlineNodes) {
      entry.node.update(this.waterElapsed);
    }
  };

  private rainTickerActive = false;

  private readonly handleRainTick = (ticker: { deltaMS: number }): void => {
    if (this.app === null) {
      return;
    }

    this.rain.update(Math.min(ticker.deltaMS, 50) / 1000, this.app.screen.width, this.app.screen.height);
  };

  private readonly handleFireTick = (ticker: { deltaMS: number }): void => {
    // Ограничение шага то же, что у воды: после долгого кадра пламя чуть
    // отстанет, но не дёрнется разом на всю паузу.
    this.fireElapsed += Math.min(ticker.deltaMS, 50) / 1000;
    for (const flame of this.fireNodes) {
      flame.update(this.fireElapsed);
    }
  };

  private readonly handleVisibilityChange = (): void => {
    this.syncWaterAnimation();
    this.syncFireTicker();
    this.syncTrailTicker();
    this.syncRainTicker();
    this.syncFxTicker();
  };

  private trailTickerActive = false;

  private readonly handleTrailTick = (ticker: { deltaMS: number }): void => {
    // След гаснет по времени: стоящий актор не оставляет круга, а прошедший —
    // полосу, которая распрямляется за trailRelaxMs.
    const alive = this.grassTrail.advance(Math.min(ticker.deltaMS, 50));
    this.applyTrail();
    if (!alive) {
      this.syncTrailTicker();
    }
  };

  /** Проигрываемые эффекты: живут в слое `fx` активного этажа. */
  private readonly fxNodes: SceneEffectNode[] = [];

  /** Зацикленная аура состояния: лист грузится один раз на всю сцену. */
  private auraSheet: SceneEffectSheetTextures | null = null;

  /** Лист ауры уже грузится: повторные кадры не плодят запросы. */
  private auraLoading = false;

  /** Реакции фигур на попадания: живут по таймингу эффекта, а не листа. */
  private readonly fxReactions: SceneFxReaction[] = [];

  /** Волна искажения: фильтр на мире и её геометрия в координатах корня. */
  private waveFilter: SceneShockwaveFilter | null = null;

  private waveState: { x: number; y: number; radius: number; elapsed: number } | null = null;

  private readonly hits = new SceneEffectHitService();

  private fxTickerActive = false;

  /** Есть ли на сцене фигура с загруженной зацикленной аурой. */
  private hasAuras(): boolean {
    return this.auraSheet !== null && this.actors.some((actor) => actor.aura !== undefined);
  }

  /** Двигает ауры всех заряженных фигур. */
  private updateAuras(deltaSeconds: number): void {
    for (const actor of this.actors) {
      if (actor.aura === undefined) {
        continue;
      }
      const painted = this.actorNodes.get(actor.id);
      if (painted !== undefined) {
        this.actorService.updateAura(painted, deltaSeconds);
      }
    }
  }

  /**
   * Приводит ауру фигуры в соответствие с её состоянием.
   *
   * Лист грузится лениво: пока его нет, фигура просто рисуется без ауры, а
   * после загрузки аура появляется на всех уже собранных фигурах.
   */
  private syncActorAura(painted: SceneActorPaint, actor: SceneActor): void {
    if (actor.aura === undefined || !SCENE_FX_AURAS.has(actor.aura.id)) {
      this.actorService.removeAura(painted);
      this.syncFxTicker();

      return;
    }
    if (this.auraSheet !== null) {
      this.actorService.setAura(painted, this.auraSheet);
      this.syncFxTicker();

      return;
    }

    this.ensureAuraSheet();
  }

  /** Загружает лист ауры один раз на сцену. */
  private ensureAuraSheet(): void {
    if (this.auraSheet !== null || this.auraLoading) {
      return;
    }
    this.auraLoading = true;
    void sceneEffectSheetService
      .load('electrocharge')
      .then((sheet) => {
        this.auraSheet = sheet;
        for (const actor of this.actors) {
          if (actor.aura === undefined) {
            continue;
          }
          const painted = this.actorNodes.get(actor.id);
          if (painted !== undefined) {
            this.actorService.setAura(painted, sheet);
          }
        }
        this.syncFxTicker();
        this.render();
      })
      .catch((error: unknown) => {
        console.warn('[scene-fx] лист ауры не загрузился', error);
      })
      .finally(() => {
        this.auraLoading = false;
      });
  }

  private readonly handleFxTick = (ticker: { deltaMS: number }): void => {
    // 100 мс — предел тикера Pixi (minFPS 10): на медленных кадрах эффект идёт
    // по реальному времени и пропускает кадры, а не растягивается в slow-motion.
    const delta = Math.min(ticker.deltaMS, 100) / 1000;
    this.updateWave(delta);
    this.updateAuras(delta);
    for (let index = this.fxNodes.length - 1; index >= 0; index -= 1) {
      const node = this.fxNodes[index];
      if (node !== undefined && !node.update(delta)) {
        node.destroy();
        this.fxNodes.splice(index, 1);
      }
    }

    for (let index = this.fxReactions.length - 1; index >= 0; index -= 1) {
      const reaction = this.fxReactions[index];
      if (reaction === undefined) {
        continue;
      }

      reaction.elapsed += delta;
      const actor = this.actors.find((item) => item.id === reaction.actorId);
      const painted = this.actorNodes.get(reaction.actorId);
      // Фигуру могли убрать со сцены, пока эффект играл: реакция просто гаснет.
      if (actor === undefined || painted === undefined) {
        this.fxReactions.splice(index, 1);
        continue;
      }

      const zoom = Math.max(0.001, (this.viewport?.zoom ?? 1) * this.fieldScale);
      const pose = this.hits.pose(reaction.hit, reaction.elapsed, reaction.directionX, reaction.directionY);
      if (pose === null) {
        if (reaction.elapsed > this.hits.duration(reaction.hit)) {
          this.actorService.resetHitPose(painted, actor);
          this.fxReactions.splice(index, 1);
        }
        continue;
      }

      this.actorService.applyHitPose(painted, actor, pose, zoom);
    }

    if (this.fxNodes.length === 0 && this.fxReactions.length === 0 && !this.hasAuras()) {
      this.syncFxTicker();
    }
  };

  private sceneToken = 0;

  private dpr = 1;

  /** Хост сцены реально показан: скрытая панель не крутит тикер и не рисует. */
  private hostVisible = true;

  /** Следит за видимостью хоста: панель сцены может быть просто `display:none`. */
  private visibilityObserver: IntersectionObserver | null = null;

  /** Частота дисплея, измеренная при attach; на ней держится решение о maxFPS. */
  private refreshRate = 60;

  /** Диагностика: короткая история кадров и сборок, чтобы панель не ждала профилировщика. */
  private readonly frameTimes: number[] = [];

  private readonly renderTimes: number[] = [];

  private readonly renderMarks: number[] = [];

  private readonly sceneBuildTimes: number[] = [];

  private readonly actorsBuildTimes: number[] = [];

  private readonly overlayBuildTimes: number[] = [];

  private renderCount = 0;

  private rendererType: SceneRendererDiagnostics['rendererType'] = 'unknown';

  private rendererName = '';

  private softwareRenderer = false;

  private readonly handlePerfTick = (ticker: { elapsedMS: number }): void => {
    this.rememberTime(this.frameTimes, ticker.elapsedMS);
  };

  /** Тикер Pixi рисует через `Application.render`; подменяем его, чтобы мерить кадр. */
  private readonly handleRenderTick = (): void => {
    this.render();
  };

  /** Запрошенный через rAF кадр, пока тикер не запущен. */
  private frameHandle: number | null = null;

  private contextLost = false;

  private readonly handleContextLost = (event: Event): void => {
    event.preventDefault();
    this.contextLost = true;
  };

  private readonly handleContextRestored = (): void => {
    this.contextLost = false;
    this.render();
  };

  async attach(host: HTMLElement): Promise<void> {
    if (this.app !== null) {
      return;
    }

    this.host = host;
    this.dpr = scenePixelBudgetService.ratio(host.clientWidth, host.clientHeight, window.devicePixelRatio || 1);
    const app = await this.createApplication(host);
    this.resolveRendererInfo(app);
    app.ticker.stop();
    this.refreshRate = await sceneRefreshRateService.measure();
    // На 60 Гц `maxFPS = 60` может пропускать каждый второй кадр: ограничение
    // нужно только высокочастотным экранам.
    app.ticker.maxFPS = this.refreshRate > SCENE_RENDER_BUDGET.maxFps ? SCENE_RENDER_BUDGET.maxFps : 0;
    app.ticker.remove(app.render, app);
    app.ticker.add(this.handleRenderTick, this, UPDATE_PRIORITY.LOW);
    app.ticker.add(this.handlePerfTick, this);
    app.canvas.style.display = 'block';
    app.canvas.style.width = '100%';
    app.canvas.style.height = '100%';
    app.canvas.addEventListener('webglcontextlost', this.handleContextLost);
    app.canvas.addEventListener('webglcontextrestored', this.handleContextRestored);
    host.appendChild(app.canvas);
    this.app = app;
    this.createWorld();
    this.rain.setPreset(SCENE_WEATHER_PRESETS[this.style.weather]);
    this.rain.setOpacity(SCENE_LIGHTING_PRESETS[this.style.lighting].rainAlphaShare);
    app.stage.addChild(this.rain.view);
    document.addEventListener('visibilitychange', this.handleVisibilityChange);
    this.observeHostVisibility(host);
  }

  /**
   * Следит за видимостью хоста сцены.
   *
   * Панели игровой сессии не размонтируются: скрытая сцена остаётся в DOM с
   * `display:none`, и раньше её тикер продолжал полный проход рендера при
   * открытой карте. Наблюдатель гасит анимации, пока хост не пересекает экран.
   */
  private observeHostVisibility(host: HTMLElement): void {
    if (typeof IntersectionObserver !== 'function') return;
    this.visibilityObserver = new IntersectionObserver((entries) => {
      const entry = entries[entries.length - 1];
      if (entry === undefined) return;
      const visible = entry.isIntersecting && entry.intersectionRatio > 0;
      if (visible === this.hostVisible) return;
      this.hostVisible = visible;
      this.syncWaterAnimation();
      this.syncFireTicker();
      this.syncTrailTicker();
      this.syncRainTicker();
      // Пока сцена была скрыта, могли прийти новые данные: рисуем свежий кадр.
      if (visible) this.requestFrame();
    });
    this.visibilityObserver.observe(host);
  }

  /**
   * Создаёт Pixi `Application` на выбранном бэкенде.
   *
   * Если предпочтён WebGPU, а браузер его не дал, пробуем WebGL: редактор
   * должен открываться, а не падать с ошибкой контекста.
   */
  private async createApplication(host: HTMLElement): Promise<Application> {
    const preferences: ('webgl' | 'webgpu')[] =
      SCENE_RENDERER_PREFERENCE === 'webgpu' ? ['webgpu', 'webgl'] : ['webgl'];
    const width = Math.max(host.clientWidth, 1);
    const height = Math.max(host.clientHeight, 1);
    const pixels = scenePixelBudgetService.bufferPixels(width, height, this.dpr);
    let failure: unknown = null;
    for (const preference of preferences) {
      const app = new Application();
      try {
        await app.init({
          preference,
          width,
          height,
          resolution: this.dpr,
          autoDensity: true,
          antialias: pixels <= SCENE_RENDER_BUDGET.antialiasMaxPixels,
          powerPreference: SCENE_RENDER_BUDGET.powerPreference,
          backgroundAlpha: 0,
          autoStart: false,
        });

        return app;
      } catch (error) {
        failure = error;
      }
    }

    throw failure ?? new Error('GPU context is unavailable');
  }

  /**
   * Запоминает backend и имя GPU.
   *
   * Имя нужно именно расширение `WEBGL_debug_renderer_info`: обычный
   * `gl.RENDERER` в Chrome отдаёт обезличенную строку. По имени ловим
   * SwiftShader/llvmpipe — тогда тормозит не сцена, а программный растеризатор.
   */
  private resolveRendererInfo(app: Application): void {
    const renderer = app.renderer;
    if (renderer.type === RendererType.WEBGL) {
      this.rendererType = 'webgl';
      const gl = (renderer as WebGLRenderer).gl;
      const info = gl.getExtension('WEBGL_debug_renderer_info') as { UNMASKED_RENDERER_WEBGL: number } | null;
      const name = gl.getParameter(info?.UNMASKED_RENDERER_WEBGL ?? gl.RENDERER);
      this.rendererName = typeof name === 'string' ? name : '';
    } else if (renderer.type === RendererType.WEBGPU) {
      this.rendererType = 'webgpu';
      this.rendererName = 'WebGPU';
    } else {
      this.rendererType = 'unknown';
      this.rendererName = '';
    }

    this.softwareRenderer = SCENE_PERF.softwareRendererPattern.test(this.rendererName);
  }

  detach(): void {
    const app = this.app;
    if (app === null) {
      return;
    }

    app.canvas.removeEventListener('webglcontextlost', this.handleContextLost);
    app.canvas.removeEventListener('webglcontextrestored', this.handleContextRestored);
    document.removeEventListener('visibilitychange', this.handleVisibilityChange);
    this.visibilityObserver?.disconnect();
    this.visibilityObserver = null;
    this.hostVisible = true;
    this.stopTickers();
    app.canvas.parentElement?.removeChild(app.canvas);
    this.host = null;
  }

  resize(width: number, height: number, dpr: number): void {
    if (this.app === null) {
      return;
    }

    this.dpr = dpr;
    this.app.renderer.resolution = dpr;
    this.app.renderer.resize(Math.max(width, 1), Math.max(height, 1));
    // Текст и маркеры растрируются под плотность экрана: после её смены
    // старые текстуры останутся мыльными, поэтому перестраиваем их.
    this.drawWaypoints();
    this.drawDistanceHints();
    this.drawFacingCone();
    this.drawAreaPreview();
    this.paintActors();
    // Капли живут в координатах экрана: после смены размера их надо
    // перерисовать, даже если анимация выключена.
    this.rain.update(0, this.app.screen.width, this.app.screen.height);
    this.render();
  }

  setViewport(viewport: SceneViewport): void {
    const previous = this.viewport;
    this.viewport = viewport;
    // Зум меняет только масштаб контейнера: сцена собрана в координатах поля,
    // и пересобирать траву, воду и стены ради толщины линий слишком дорого.
    this.applyViewport();

    if (previous !== null && Math.abs(previous.zoom - viewport.zoom) > 0.0001) {
      // Точки спавна и маркеры рисуются фиксированным радиусом, но их узел
      // масштабируется обратно зума: на экране метка остаётся той же.
      for (const [marker, scale] of this.pointNodes) {
        marker.scale.set(1 / Math.max(0.0001, viewport.zoom * scale));
      }

      for (const actor of this.actors) {
        const painted = this.actorNodes.get(actor.id);
        if (painted === undefined) {
          continue;
        }

        const boardId = actor.boardId ?? this.model?.activeBoardId ?? 0;
        const field = this.fieldOf(boardId);
        // Окклюзия от зума не зависит: перекрытие считается по точке, уровню
        // и видимости крыши, поэтому здесь только толщина кольца и подпись.
        this.actorService.update(painted, actor, viewport.zoom * (field?.scale ?? 1), this.dpr);
        // `update` выставляет видимость из флага актора и сбрасывает
        // перекрытие чужим этажом; возвращаем его, иначе при зуме фигуры
        // нижних этажей всплывают поверх активного. Без модели окклюзию не
        // считаем: иначе в кэш попадёт «скрыт» до загрузки сцены.
        if (this.model !== null) {
          this.applyActorOcclusion(painted, actor, boardId);
        }
      }

      // Маркеры шагов и сектор доворота держат постоянный размер на экране:
      // их геометрия и текстуры построены под конкретный зум. При заметной
      // смене масштаба перестраиваем, иначе цифра и стрелка растягиваются.
      if (Math.abs(previous.zoom - viewport.zoom) > Math.max(0.0001, viewport.zoom * 0.02)) {
        this.drawWaypoints();
        this.drawDistanceHints();
        this.drawFacingCone();
        this.drawAreaPreview();
      }
    }

    this.syncWaterAnimation();
    this.syncFireTicker();
    this.requestFrame();
  }

  async setScene(model: SceneRenderModel): Promise<void> {
    this.model = model;
    this.contentBoxes.clear();
    for (const element of model.elements) {
      if (element.asset === null) {
        continue;
      }

      const box = element.asset.contentBox;
      if (box !== null && box !== undefined) {
        this.contentBoxes.set(element.asset.publicId, box);
      }
    }

    this.grassTrail.reset();
    const token = ++this.sceneToken;
    if (this.app === null || this.world === null) {
      return;
    }

    // Во время жеста тянем только контур: пересборка воды, террейна и травы
    // на каждое движение указателя превращает перетаскивание реки в слайд-шоу.
    // Полная сцена собирается после отпускания.
    if (this.editing) {
      this.drawSelection();
      this.requestFrame();

      return;
    }

    const plan = sceneFloorPlanService.plan(model);
    if (plan.rootBoardId === null || plan.floors.length === 0) {
      this.boardBounds = null;
      this.clearAll();
      this.requestFrame();

      return;
    }

    await Promise.all([this.textures.load(this.textureIds(model, plan.floors)), this.materials.load()]);
    if (token !== this.sceneToken || this.app === null) {
      return;
    }

    const buildStarted = performance.now();
    this.rebuild();
    this.applyViewport();
    this.rememberTime(this.sceneBuildTimes, performance.now() - buildStarted);
    this.requestFrame();
    this.syncWaterAnimation();
    this.syncFireTicker();
    this.syncRainTicker();
  }

  /**
   * Режим жеста редактирования.
   *
   * Пока тянут террейн, раскладка травы не пересобирается: сцена обновляется
   * на каждом движении указателя, и полный луг на 40 000 квадов не должен
   * попадать в этот цикл. После отпускания трава возвращается.
   */
  setEditing(editing: boolean): void {
    if (this.editing === editing) {
      return;
    }

    this.editing = editing;
    if (editing || this.model === null) {
      return;
    }

    this.rebuild();
    this.applyViewport();
    this.requestFrame();
  }

  /** Акторы видимых этажей: позиции и facing приходят снаружи, состояние — у игры. */
  setActors(actors: SceneActor[]): void {
    const started = performance.now();
    this.actors = actors;
    this.paintActors();
    void this.loadStandees();

    if (this.model !== null) {
      // След травы считается в координатах активного поля: чужие этажи в него
      // не подмешиваются, иначе полоса легла бы не туда.
      const activeBoardId = this.model.activeBoardId;
      this.grassTrail.record(
        actors.filter((actor) => (actor.boardId ?? activeBoardId) === activeBoardId),
        this.model.resolution,
      );
      this.applyTrail();
      this.syncTrailTicker();
    }

    this.rememberTime(this.actorsBuildTimes, performance.now() - started);
    this.requestFrame();
  }

  /**
   * Догружает кадры наборов, которые нужны акторам, и перерисовывает сцену.
   *
   * Первый кадр рисуется манекеном: ждать картинку нельзя, сцена должна
   * открыться сразу. Когда текстуры пришли — заменяем картинку в тех же узлах.
   */
  private async loadStandees(): Promise<void> {
    const token = this.sceneToken;
    const loaded = await this.standees.load(this.actors.map((actor) => actor.appearance?.packCode ?? null));
    if (!loaded || token !== this.sceneToken || this.model === null) {
      return;
    }
    this.paintActors();
    this.requestFrame();
  }

  /**
   * Плита активного этажа полупрозрачна: сквозь неё виден этаж ниже.
   * Тумблер обзора, а не свойство локации. Выключен — плита непрозрачна,
   * сквозь неё видны только настоящие проёмы-колодцы.
   */
  setSlabCutaway(enabled: boolean): void {
    if (this.slabCutaway === enabled) {
      return;
    }

    this.slabCutaway = enabled;
    this.rebuild();
    this.applyViewport();
    this.requestFrame();
  }

  /** Готовые оверлеи по полям; null — оверлеи выключены. */
  setOverlayPaint(paints: readonly SceneOverlayPaint[] | null): void {
    const started = performance.now();
    this.overlayPaints.clear();
    for (const paint of paints ?? []) {
      this.overlayPaints.set(paint.boardId, paint);
    }

    this.drawOverlay();
    this.rememberTime(this.overlayBuildTimes, performance.now() - started);
    this.requestFrame();
  }

  /** Маршрут выбранного актора; null — линия скрыта. */
  setRoute(route: SceneNavRoute | null): void {
    this.route = route;
    this.drawRoute();
    this.requestFrame();
  }

  /** Маркеры шагов маршрута; пусто — слой скрыт. */
  setWaypoints(waypoints: readonly SceneWaypoint[]): void {
    this.waypoints = waypoints;
    this.drawWaypoints();
    this.requestFrame();
  }

  /** Подписи дистанции у соседних фигур; пусто — слой скрыт. */
  setDistanceHints(hints: readonly SceneDistanceHint[]): void {
    this.distanceHints = hints;
    this.drawDistanceHints();
    this.requestFrame();
  }

  /** Ручка взгляда у цели: свободный сектор доворота. */
  setFacingHandle(handle: SceneFacingHandle | null): void {
    this.facingHandle = handle;
    this.drawFacingCone();
    this.requestFrame();
  }

  /** Предпросмотр области действия; null — силуэт скрыт. */
  setAreaPreview(preview: SceneAreaPreview | null): void {
    this.areaPreview = preview;
    this.drawAreaPreview();
    this.requestFrame();
  }

  /** Туман войны боя; null — слой скрыт. */
  setFogOverlay(overlay: SceneFogOverlay | null): void {
    this.fogOverlay = overlay;
    this.drawGameFog();
    this.requestFrame();
  }

  setSelection(ids: number[]): void {
    if (this.model === null) {
      return;
    }

    this.model = { ...this.model, selection: ids };
    this.drawSelection();
    this.requestFrame();
  }

  setDraft(shape: SceneShape | null): void {
    this.draftShape = shape;
    this.drawDraft();
    this.requestFrame();
  }

  setVertexFocus(target: SceneVertexTarget | null): void {
    this.vertexFocus = target;
    this.drawSelection();
    this.requestFrame();
  }

  /**
   * Соотношение сторон текстуры ассета: высота / ширина.
   *
   * Нужно hit-test: спрайт рисуется выше якоря, и клик по кроне должен
   * выделять дерево, а не искать точку под стволом.
   */
  assetAspect(publicId: string | null): number | null {
    if (publicId !== null) {
      const box = this.contentBoxes.get(publicId);
      if (box !== undefined) {
        return box.height / Math.max(1, box.width);
      }
    }

    const texture = this.textures.get(publicId);

    return texture === null ? null : texture.height / Math.max(1, texture.width);
  }

  /**
   * Общий выключатель анимаций сцены: пользовательская настройка, а не
   * свойство локации. Вода может быть отключена отдельно как тяжёлый случай;
   * огонь и след подчиняются только этому флагу.
   */
  setSceneAnimation(enabled: boolean): void {
    if (this.animationEnabled === enabled) {
      return;
    }

    this.animationEnabled = enabled;
    if (!enabled) {
      // Иначе след застынет пятном: тикер больше не гасит его.
      this.grassTrail.reset();
      this.applyTrail();
      this.requestFrame();
    }
    this.syncWaterAnimation();
    this.syncFireTicker();
    this.syncTrailTicker();
    this.syncRainTicker();
  }

  /**
   * Играет запечённый эффект в точке сцены.
   *
   * Лист грузится асинхронно: первый удар ждёт сеть, повторный берёт кэш.
   * Эффект только рисуется — домен и поле он не меняет.
   */
  async playEffect(cue: SceneEffectCue): Promise<void> {
    if (SCENE_FX_WAVES.has(cue.id)) {
      this.playWave(cue);

      return;
    }

    const layer = this.layers.fx;
    if (this.app === null || layer === undefined) {
      return;
    }

    if (cue.boardId !== undefined && cue.boardId !== this.model?.activeBoardId) {
      if (import.meta.env.DEV) {
        console.warn(
          '[scene-fx] эффект на другом этаже пропущен',
          cue.id,
          cue.boardId,
          this.model?.activeBoardId ?? null,
        );
      }

      return;
    }

    // Волны обработаны выше: здесь всегда запечённый лист.
    const sheet = await sceneEffectSheetService.load(cue.id as SceneEffectSheetId, cue.mode).catch((error: unknown) => {
      console.warn('[scene-fx] лист эффекта не загрузился', cue.id, error);

      return null;
    });
    // Пока лист грузился, сцену могли пересобрать или закрыть.
    const target = this.layers.fx;
    if (sheet === null || this.app === null || target === undefined) {
      return;
    }

    // Поле может быть вложено в другое со смещением и масштабом: слой эффектов
    // живёт в координатах корня, как и фигуры.
    const floor =
      cue.boardId !== undefined && this.model !== null
        ? sceneFloorPlanService.transform(this.model, cue.boardId)
        : null;
    const point = floor !== null ? sceneFloorPlanService.toRoot(floor, [cue.x, cue.y]) : ([cue.x, cue.y] as const);
    // Связка идёт от предыдущей цели к удару: обе точки переводим в мир корня,
    // чтобы вложенный этаж со своим масштабом не растянул дугу мимо.
    let from: readonly [number, number] | null = null;
    if (cue.fromX !== undefined && cue.fromY !== undefined) {
      from = floor === null ? [cue.fromX, cue.fromY] : sceneFloorPlanService.toRoot(floor, [cue.fromX, cue.fromY]);
    }
    const linkLength = from === null ? 0 : Math.hypot(point[0] - from[0], point[1] - from[1]);
    const isCone = SCENE_FX_CONE_SHEETS.has(cue.id);
    let coneLength = 0;
    let coneAngle = 0;
    if (isCone) {
      // Конус задан в координатах поля: конец оси переводим в мир корня, чтобы
      // этаж со своим масштабом не сплющил направление и длину.
      const radians = ((cue.direction ?? 0) * Math.PI) / 180;
      const length = cue.length ?? 0;
      const endLocal: [number, number] = [cue.x + Math.cos(radians) * length, cue.y + Math.sin(radians) * length];
      const end = floor === null ? endLocal : sceneFloorPlanService.toRoot(floor, endLocal);
      coneLength = Math.hypot(end[0] - point[0], end[1] - point[1]);
      coneAngle = coneLength > 0 ? Math.atan2(end[1] - point[1], end[0] - point[0]) : radians;
    }
    const angle = isCone
      ? coneAngle
      : from !== null && linkLength > 0
        ? Math.atan2(point[1] - from[1], point[0] - from[0])
        : 0;

    // Размер считаем от экрана: на общем плане большой карты масштаб листа
    // иначе даёт десятки пикселей и эффект теряется. У связки и конуса
    // наоборот — их размер задан расстоянием между целями или длиной конуса.
    const zoom = Math.max(0.001, this.viewport?.zoom ?? 1);
    const scale = isCone
      ? sceneEffectSheetService.coneScale(cue, sheet.reach, coneLength)
      : linkLength > 0
        ? sceneEffectSheetService.linkScale(cue, sheet.pivot.x, linkLength)
        : SCENE_FX_ACTOR_SHEETS.has(cue.id)
          ? this.actorSheetScale(cue)
          : sceneEffectSheetService.scaleFor(cue, sheet.frame.h, zoom, this.app.screen.height);
    if (import.meta.env.DEV) {
      console.warn('[scene-fx] удар', cue.id, {
        x: Math.round(point[0]),
        y: Math.round(point[1]),
        zoom,
        scale,
        ...(linkLength > 0 ? { reach: Math.round(linkLength) } : {}),
        ...(isCone ? { cone: Math.round(coneLength) } : {}),
      });
    }

    const node = new SceneEffectNode({ ...cue, x: point[0], y: point[1], scale, angle }, sheet);
    node.update(0);
    target.addChild(node.container);
    this.fxNodes.push(node);

    const hit = SCENE_FX_HITS[cue.id];
    if (cue.targetActorId !== undefined && hit !== null) {
      const actor = this.actors.find((item) => item.id === cue.targetActorId);
      if (actor !== undefined) {
        const dx = actor.x - cue.x;
        const dy = actor.y - cue.y;
        const length = Math.hypot(dx, dy) || 1;
        this.fxReactions.push({
          actorId: cue.targetActorId,
          hit,
          elapsed: 0,
          directionX: dx / length,
          directionY: dy / length,
        });
      }
    }

    this.syncFxTicker();
    this.render();
  }

  /**
   * Масштаб листа, который облекает фигуру.
   *
   * Тело эффекта нарисовано в 38 art-пикселях: делим рост цели на эту
   * величину, чтобы силуэт совпал со стендалкой. Экранный минимум здесь не
   * работает — иначе на общем плане молния стала бы больше самой фигуры.
   *
   * @param cue Заказ сцены с целью.
   *
   * @returns Масштаб спрайта в единицах поля.
   */
  private actorSheetScale(cue: SceneEffectCue): number {
    const actor =
      cue.targetActorId === undefined ? undefined : this.actors.find((item) => item.id === cue.targetActorId);
    const height = actor?.height ?? sceneBodyHeight(this.model?.resolution ?? 64);
    const multiplier = cue.scale !== undefined && cue.scale > 0 ? cue.scale : 1;

    return (height / SCENE_FX_ACTOR.bodyHeight) * multiplier;
  }

  /**
   * Запускает волну искажения от точки кастера.
   *
   * Листа нет: фильтр висит на мире, поэтому гнутся и пол, и фигуры. Радиус —
   * из взрыва (единицы поля) или запасной, если сервер его не прислал.
   *
   * @param cue Точка, радиус и множитель размера.
   */
  private playWave(cue: SceneEffectCue): void {
    const app = this.app;
    const world = this.world;
    if (app === null || world === null) {
      if (import.meta.env.DEV) {
        console.warn('[scene-fx] волне нужен мир сцены', cue.id);
      }

      return;
    }

    const floor =
      cue.boardId !== undefined && this.model !== null
        ? sceneFloorPlanService.transform(this.model, cue.boardId)
        : null;
    const point = floor !== null ? sceneFloorPlanService.toRoot(floor, [cue.x, cue.y]) : ([cue.x, cue.y] as const);
    const multiplier = cue.scale !== undefined && cue.scale > 0 ? cue.scale : 1;
    const radius =
      cue.radius !== undefined && cue.radius > 0 ? cue.radius : SCENE_FX_WAVE.defaultRadiusUnits * multiplier;

    this.waveFilter ??= new SceneShockwaveFilter();
    const stage = app.stage;
    // Сеттер `filters` после снятия последнего фильтра отдаёт null, а не
    // undefined: null попал бы в список как элемент и сломал рендер.
    const existing = stage.filters ?? [];
    const list = Array.isArray(existing) ? existing : [existing];
    if (!list.includes(this.waveFilter)) {
      stage.filters = [...list, this.waveFilter];
    }

    this.waveState = { x: point[0], y: point[1], radius, elapsed: 0 };
    this.updateWave(0);
    this.syncFxTicker();
    this.render();
  }

  /**
   * Двигает волну по реальному времени.
   *
   * @param delta Секунды с прошлого кадра.
   */
  private updateWave(delta: number): void {
    const state = this.waveState;
    const world = this.world;
    const filter = this.waveFilter;
    if (state === null || world === null || filter === null) {
      return;
    }

    state.elapsed += Math.max(0, delta);
    const progress = Math.min(1, state.elapsed / SCENE_FX_WAVE.duration);
    if (progress >= 1) {
      this.stopWave();

      return;
    }

    const zoom = Math.max(0.001, this.viewport?.zoom ?? 1);
    const radius = state.radius * zoom * (1 - Math.pow(1 - progress, 1.8));
    const width = Math.max(SCENE_FX_WAVE.minWidthPx, radius * SCENE_FX_WAVE.widthShare);
    const peak = Math.min(
      SCENE_FX_WAVE.strengthMaxPx,
      Math.max(SCENE_FX_WAVE.strengthMinPx, radius * SCENE_FX_WAVE.strengthShare),
    );
    // Мягкий вход и плавное затухание: к концу волна гаснет в ноль, а не
    // обрывается снятием фильтра.
    const attack = Math.min(1, progress / 0.12);
    const fade = attack * attack * (3 - 2 * attack) * Math.pow(1 - progress, 1.5);
    const screen = world.toGlobal({ x: state.x, y: state.y });
    filter.update(screen.x, screen.y, radius, width, peak * fade, state.elapsed, fade);
  }

  /** Снимает волну со сцены; сам фильтр остаётся для следующего взрыва. */
  private stopWave(): void {
    this.waveState = null;
    this.detachWaveFilter();
    this.syncFxTicker();
    this.render();
  }

  /** Убирает фильтр волны со сцены, если он там есть. */
  private detachWaveFilter(): void {
    const stage = this.app?.stage ?? null;
    const filter = this.waveFilter;
    if (stage === null || filter === null || stage.filters === undefined) {
      return;
    }

    const existing = stage.filters;
    const list = Array.isArray(existing) ? existing : [existing];
    const next = list.filter((item) => item !== filter);
    stage.filters = next.length > 0 ? next : undefined;
  }

  /**
   * Освещение и погода локации.
   *
   * Стиль обновляет юниформы уже созданных шейдеров и тонировку этажей, а не
   * пересобирает мир: селект в панели должен отзываться сразу.
   */
  setSceneStyle(style: SceneStyle): void {
    // Снимок без новых полей или пустое значение не должны ломать рендер:
    // неизвестное освещение — день, погода — без эффекта.
    const lighting: SceneStyle['lighting'] =
      style.lighting === 'dusk' || style.lighting === 'night' ? style.lighting : 'day';
    const weather: SceneStyle['weather'] = style.weather === 'rain' ? 'rain' : 'none';
    if (this.style.lighting === lighting && this.style.weather === weather) {
      return;
    }

    const normalized: SceneStyle = { lighting, weather };
    this.style = normalized;
    this.water.setStyle(normalized);
    for (const field of this.fields) {
      this.applyFieldTint(field);
    }
    this.rain.setPreset(SCENE_WEATHER_PRESETS[weather]);
    this.rain.setOpacity(SCENE_LIGHTING_PRESETS[lighting].rainAlphaShare);
    this.syncRainTicker();
    this.requestFrame();
  }

  /** Анимация воды — специализированная настройка поверх общей. */
  setWaterAnimation(enabled: boolean): void {
    if (this.waterAnimationEnabled === enabled) {
      return;
    }

    this.waterAnimationEnabled = enabled;
    this.syncWaterAnimation();
  }

  /**
   * Крыши скрыты: в редакторе это доступ к комнатам и полу, на карте — взгляд
   * внутрь. Слой целиком, без пересборки: элементы остаются на месте.
   */
  setRoofsHidden(hidden: boolean): void {
    this.roofsHidden = hidden;
    for (const field of this.fields) {
      for (const name of ['roofs', 'deckRoofs'] as const) {
        const layer = field.layers[name];
        if (layer !== undefined) {
          layer.visible = !hidden;
        }
      }
    }

    // Видимость figures зависит от показа крыши: обновляем её сразу, без ожидания зума.
    this.paintActors();
    this.requestFrame();
  }

  /** Подсветка площадки перехода под курсором; null — убрать. */
  setHoverPoint(point: ScenePoint | null): void {
    this.hoverPoint = point;
    this.drawPortalHover();
    this.requestFrame();
  }

  /**
   * Подсветка площадки перехода.
   *
   * Площадка — проём с целевым полем. Наведение мыши делает её заметной:
   * рамка и заливка в цвет выделения. Это подсказка, а не выбор: клик по
   * площадке по-прежнему отправляет актора к ней. Технические площадки
   * лестницы — не двери, а часть пола: они не подсвечиваются, иначе рамка
   * сбивает с толку и рисуется поверх стен.
   */
  private drawPortalHover(): void {
    if (this.hoverGraphics !== null) {
      this.hoverGraphics.removeFromParent();
      this.hoverGraphics.destroy();
      this.hoverGraphics = null;
    }

    if (this.model === null || this.hoverPoint === null) {
      return;
    }

    const layer = this.layers.gizmos;
    if (layer === undefined) {
      return;
    }

    const point = this.hoverPoint;
    const portal = this.model.elements.find(
      (element) =>
        element.boardId === this.model?.activeBoardId &&
        element.kind === 'opening' &&
        element.targetBoardId !== null &&
        element.props.generatedByStairs === undefined &&
        sceneGeometryService.contains(element.shape, point, 0, 0),
    );
    if (portal === undefined) {
      return;
    }

    const graphics = new Graphics();
    if (portal.shape.type === 'rect') {
      graphics
        .rect(portal.shape.x, portal.shape.y, portal.shape.w, portal.shape.h)
        .fill({ color: 0xfacc15, alpha: 0.1 })
        .stroke({ color: 0xfacc15, width: Math.max(1, 2.5 / SCENE_DRAW_ZOOM), alpha: 0.85 });
    } else {
      this.painter.paint(
        graphics,
        portal.shape,
        undefined,
        { color: 0xfacc15, width: Math.max(1, 6 / SCENE_DRAW_ZOOM), alpha: 0.95 },
        SCENE_DRAW_ZOOM,
      );
    }

    layer.addChild(graphics);
    this.hoverGraphics = graphics;
  }

  /** Немедленный кадр. Сеттеры просят кадр через `requestFrame`, а не рисуют сами. */
  render(): void {
    if (this.app === null || this.contextLost) {
      return;
    }

    const started = performance.now();
    this.app.render();
    const now = performance.now();
    this.renderCount += 1;
    this.rememberTime(this.renderTimes, now - started);
    this.renderMarks.push(now);
    this.trimRenderMarks(now);
  }

  /**
   * Снимок диагностики: backend, буфер, частота кадров и цена сборок.
   *
   * Метод дешёвый — панель зовёт его раз в полсекунды, а не каждый кадр.
   */
  diagnostics(): SceneRendererDiagnostics {
    const app = this.app;
    const canvas = app?.canvas ?? null;
    const now = performance.now();
    this.trimRenderMarks(now);
    const tickers: string[] = [];
    if (this.waterTickerActive) tickers.push('water');
    if (this.fireTickerActive) tickers.push('fire');
    if (this.trailTickerActive) tickers.push('trail');
    if (this.rainTickerActive) tickers.push('rain');
    if (this.fxTickerActive) tickers.push('fx');
    const fps = app?.ticker.started ? app.ticker.FPS : 0;

    return {
      rendererType: this.rendererType,
      rendererName: this.rendererName,
      software: this.softwareRenderer,
      cssWidth: this.host?.clientWidth ?? 0,
      cssHeight: this.host?.clientHeight ?? 0,
      canvasWidth: canvas?.width ?? 0,
      canvasHeight: canvas?.height ?? 0,
      dpr: this.dpr,
      resolution: app?.renderer.resolution ?? this.dpr,
      refreshRate: this.refreshRate,
      maxFps: app?.ticker.maxFPS ?? 0,
      fps: Number.isFinite(fps) ? Math.round(fps) : 0,
      frameP50Ms: this.percentile(this.frameTimes, 0.5),
      frameP95Ms: this.percentile(this.frameTimes, 0.95),
      frameMaxMs: this.percentile(this.frameTimes, 1),
      renderP50Ms: this.percentile(this.renderTimes, 0.5),
      renderP95Ms: this.percentile(this.renderTimes, 0.95),
      renderMaxMs: this.percentile(this.renderTimes, 1),
      rendersPerSecond: this.renderMarks.length,
      renderCount: this.renderCount,
      tickerStarted: app?.ticker.started ?? false,
      activeTickers: tickers,
      sceneMode: this.model?.mode ?? '',
      sceneBoards: this.model?.boards.length ?? 0,
      sceneElements: this.model?.elements.length ?? 0,
      sceneEnclosures: this.model?.enclosures.length ?? 0,
      waterNodes: this.waterNodes.length,
      waterlineNodes: this.waterlineNodes.length,
      fireNodes: this.fireNodes.length,
      sceneBuildCount: this.sceneBuildTimes.length,
      sceneBuildLastMs: this.lastOf(this.sceneBuildTimes),
      sceneBuildP95Ms: this.percentile(this.sceneBuildTimes, 0.95),
      actorsBuildCount: this.actorsBuildTimes.length,
      actorsBuildLastMs: this.lastOf(this.actorsBuildTimes),
      actorsBuildP95Ms: this.percentile(this.actorsBuildTimes, 0.95),
      overlayBuildCount: this.overlayBuildTimes.length,
      overlayBuildLastMs: this.lastOf(this.overlayBuildTimes),
      overlayBuildP95Ms: this.percentile(this.overlayBuildTimes, 0.95),
    };
  }

  /** Оставляет в истории последние замеры: старые кадры уже не про эту сцену. */
  private rememberTime(target: number[], value: number): void {
    target.push(value);
    if (target.length > SCENE_PERF.sampleHistory) {
      target.shift();
    }
  }

  /** Отметки рендеров за последнюю секунду: по ним считается `rendersPerSecond`. */
  private trimRenderMarks(now: number): void {
    while (this.renderMarks.length > 0 && this.renderMarks[0] < now - 1000) {
      this.renderMarks.shift();
    }
  }

  /** Перцентиль по копии истории; пустая история — ноль. */
  private percentile(values: readonly number[], ratio: number): number {
    if (values.length === 0) {
      return 0;
    }

    const sorted = [...values].sort((left, right) => left - right);
    const index = Math.min(sorted.length - 1, Math.max(0, Math.round((sorted.length - 1) * ratio)));
    const value = sorted[index];

    return Math.round(value * 10) / 10;
  }

  private lastOf(values: readonly number[]): number {
    const value = values[values.length - 1] ?? 0;

    return Math.round(value * 10) / 10;
  }

  /**
   * Просит кадр вместо немедленного рендера.
   *
   * Сеттеры приходят пачкой — акторы, маршрут, оверлей, — а тикер воды и следа
   * всё равно рисует сцену раз в кадр. Поэтому сеттер только помечает, что
   * кадр нужен: с запущенным тикером его отрисует тикер, без тикера — один
   * `requestAnimationFrame`. Иначе сцена уходила в GPU дважды за кадр, и
   * движение дёргалось.
   */
  private requestFrame(): void {
    if (this.app === null || this.contextLost) {
      return;
    }

    // Тикер сам вызовет `app.render` в конце кадра; второй рендер не нужен.
    if (this.app.ticker.started || this.frameHandle !== null) {
      return;
    }

    this.frameHandle = requestAnimationFrame(() => {
      this.frameHandle = null;
      this.render();
    });
  }

  /** Снимает запрошенный кадр: его заменит тикер или немедленный рендер. */
  private cancelFrame(): void {
    if (this.frameHandle === null) {
      return;
    }

    cancelAnimationFrame(this.frameHandle);
    this.frameHandle = null;
  }

  /** Сцена не должна анимироваться: вкладка браузера или сама панель скрыты. */
  private isSceneHidden(): boolean {
    return (typeof document !== 'undefined' && document.hidden) || !this.hostVisible;
  }

  /** Тикер воды: preview/play, общая и специализированная настройки, видимая вкладка. */
  private syncWaterAnimation(): void {
    if (this.app === null) {
      return;
    }

    const hidden = this.isSceneHidden();
    const shouldRun =
      this.animationEnabled &&
      this.waterAnimationEnabled &&
      this.model?.mode !== 'edit' &&
      this.waterNodes.length > 0 &&
      !hidden;
    if (shouldRun && !this.waterTickerActive) {
      this.app.ticker.add(this.handleWaterTick, this);
      this.waterTickerActive = true;
    } else if (!shouldRun && this.waterTickerActive) {
      this.app.ticker.remove(this.handleWaterTick, this);
      this.waterTickerActive = false;
    }

    this.syncTicker(hidden);
  }

  /** Тикер огня: общая настройка, preview/play, видимая вкладка, есть камин. */
  private syncFireTicker(): void {
    if (this.app === null) {
      return;
    }

    const hidden = this.isSceneHidden();
    const shouldRun = this.animationEnabled && this.model?.mode !== 'edit' && this.fireNodes.length > 0 && !hidden;
    if (shouldRun && !this.fireTickerActive) {
      this.app.ticker.add(this.handleFireTick, this);
      this.fireTickerActive = true;
    } else if (!shouldRun && this.fireTickerActive) {
      this.app.ticker.remove(this.handleFireTick, this);
      this.fireTickerActive = false;
    }

    this.syncTicker(hidden);
  }

  /** Тикер следа: общая настройка, пока есть точки, они гаснут. */
  private syncTrailTicker(): void {
    if (this.app === null) {
      return;
    }

    const hidden = this.isSceneHidden();
    const shouldRun = this.animationEnabled && !hidden && this.grassTrail.hasPoints();
    if (shouldRun && !this.trailTickerActive) {
      this.app.ticker.add(this.handleTrailTick, this);
      this.trailTickerActive = true;
    } else if (!shouldRun && this.trailTickerActive) {
      this.app.ticker.remove(this.handleTrailTick, this);
      this.trailTickerActive = false;
    }

    this.syncTicker(hidden);
  }

  /** Тикер дождя: погода дождливая, анимация включена, вкладка видима. */
  private syncRainTicker(): void {
    if (this.app === null) {
      return;
    }

    const hidden = this.isSceneHidden();
    const shouldRun = this.animationEnabled && this.style.weather === 'rain' && !hidden;
    if (shouldRun && !this.rainTickerActive) {
      this.app.ticker.add(this.handleRainTick, this);
      this.rainTickerActive = true;
    } else if (!shouldRun && this.rainTickerActive) {
      this.app.ticker.remove(this.handleRainTick, this);
      this.rainTickerActive = false;
    }

    this.syncTicker(hidden);
  }

  /** Тикер эффектов: пока есть что играть и вкладка видима. */
  private syncFxTicker(): void {
    if (this.app === null) {
      return;
    }

    const hidden = this.isSceneHidden();
    const shouldRun =
      !hidden && (this.fxNodes.length > 0 || this.fxReactions.length > 0 || this.waveState !== null || this.hasAuras());
    if (shouldRun && !this.fxTickerActive) {
      this.app.ticker.add(this.handleFxTick, this);
      this.fxTickerActive = true;
    } else if (!shouldRun && this.fxTickerActive) {
      this.app.ticker.remove(this.handleFxTick, this);
      this.fxTickerActive = false;
    }

    this.syncTicker(hidden);
  }

  /** Общий тикер кадра: вода, огонь, след и дождь делят один цикл. */
  private syncTicker(hidden: boolean): void {
    if (this.app === null) {
      return;
    }

    if (
      !hidden &&
      (this.waterTickerActive ||
        this.fireTickerActive ||
        this.trailTickerActive ||
        this.rainTickerActive ||
        this.fxTickerActive)
    ) {
      // Тикер отрисует кадр сам; запрошенный rAF больше не нужен.
      this.cancelFrame();
      this.app.ticker.start();

      return;
    }

    if (this.app.ticker.started) {
      this.app.ticker.stop();
      this.cancelFrame();
      this.render();
    }
  }

  /** Снимает обработчики тикера перед detach/destroy. */
  private stopTickers(): void {
    this.cancelFrame();
    if (this.app === null) {
      return;
    }

    this.app.ticker.remove(this.handlePerfTick, this);
    this.app.ticker.remove(this.handleRenderTick, this);

    if (this.waterTickerActive) {
      this.app.ticker.remove(this.handleWaterTick, this);
      this.waterTickerActive = false;
    }

    if (this.fireTickerActive) {
      this.app.ticker.remove(this.handleFireTick, this);
      this.fireTickerActive = false;
    }

    if (this.trailTickerActive) {
      this.app.ticker.remove(this.handleTrailTick, this);
      this.trailTickerActive = false;
    }

    if (this.fxTickerActive) {
      this.app.ticker.remove(this.handleFxTick, this);
      this.fxTickerActive = false;
    }

    if (this.rainTickerActive) {
      this.app.ticker.remove(this.handleRainTick, this);
      this.rainTickerActive = false;
    }

    this.app.ticker.stop();
  }

  destroy(): void {
    ++this.sceneToken;
    this.waveState = null;
    this.detachWaveFilter();
    this.waveFilter?.destroy();
    this.waveFilter = null;
    document.removeEventListener('visibilitychange', this.handleVisibilityChange);
    this.visibilityObserver?.disconnect();
    this.visibilityObserver = null;
    this.stopTickers();
    this.releaseFogSprites();
    this.releaseGameFogSprites();
    this.costPaints.clear();
    this.grassTrail.reset();
    this.waterNodes = [];
    this.fireNodes = [];
    this.textures.destroy();
    this.standees.destroy();
    this.patterns.destroy();
    this.materials.destroy();
    this.stairSurfaces.destroy();
    this.grassTextures.destroy();
    this.decor.destroy();
    this.water.destroy();
    this.rain.destroy();
    if (this.app !== null) {
      this.app.canvas.removeEventListener('webglcontextlost', this.handleContextLost);
      this.app.canvas.removeEventListener('webglcontextrestored', this.handleContextRestored);
      this.app.destroy(true, { children: true, texture: false, textureSource: false });
    }

    this.app = null;
    this.world = null;
    this.layers = {};
    this.model = null;
    this.viewport = null;
    this.draftShape = null;
    this.draftGraphics = null;
    this.vertexFocus = null;
    this.host = null;
  }

  private createWorld(): void {
    if (this.app === null) {
      return;
    }

    // Старый мир уходит вместе с волной; фильтр создаётся заново.
    this.waveState = null;
    this.detachWaveFilter();
    this.waveFilter?.destroy();
    this.waveFilter = null;

    this.world = new Container();
    this.world.label = 'scene-world';
    this.app.stage.addChild(this.world);
    this.zoneLayer = new Container();
    this.zoneLayer.label = 'scene-zones';
    this.gridTopLayer = new Container();
    this.gridTopLayer.label = 'scene-grid-top';
    this.tokenLayer = new Container();
    this.tokenLayer.label = 'scene-tokens';
    this.areaTargetLayer = new Container();
    this.areaTargetLayer.label = 'scene-area-targets';
    this.waypointLayer = new Container();
    this.waypointLayer.label = 'scene-waypoints-top';
    this.hintLayer = new Container();
    this.hintLayer.label = 'scene-distance-hints';
    this.layers = {};
    this.fields = [];
    this.activeField = null;
  }

  /**
   * Слои одного этажа в его группе.
   *
   * Порядок снизу вверх повторяет мир: подложка, сетка, террейн, вода,
   * острова, опоры, препятствия, проёмы, пол, декор, крыши и служебные слои.
   */
  private createFieldLayers(group: Container): {
    layers: Partial<Record<SceneLayerName, Container>>;
    content: Container;
    tint: ColorMatrixFilter;
  } {
    const content = new Container();
    content.label = 'scene-content';
    group.addChild(content);
    const service = new Container();
    service.label = 'scene-service';
    group.addChild(service);
    const order: SceneLayerName[] = [
      'backdrop',
      'grid',
      'terrain',
      'waterBody',
      'underwater',
      'waterPlane',
      'islands',
      'supports',
      'obstacles',
      'openings',
      'ground',
      'deckRoofs',
      'decor',
      'roofs',
      'overlay',
      'fog',
      'gameFog',
      'fx',
      'route',
      'waypoints',
      'facing',
      'area',
      'selection',
      'gizmos',
    ];
    const layers: Partial<Record<SceneLayerName, Container>> = {};
    const serviceStart = order.indexOf('overlay');
    for (const [index, name] of order.entries()) {
      const layer = new Container();
      layer.label = name;
      if (name === 'roofs' || name === 'deckRoofs') {
        layer.visible = !this.roofsHidden;
      }
      // Тонировка ложится только на содержимое мира: подсветка выбора,
      // туман и ручки остаются читаемыми при любом освещении.
      (index < serviceStart ? content : service).addChild(layer);
      layers[name] = layer;
    }

    const tint = new ColorMatrixFilter();
    this.applyTint(content, tint, this.style);

    return { layers, content, tint };
  }

  /** Вешает тонировку освещения на содержательные слои этажа. */
  private applyFieldTint(field: SceneFieldRender): void {
    this.applyTint(field.content, field.tint, this.style);
  }

  /** Настраивает фильтр тонировки; днём фильтр не нужен. */
  private applyTint(content: Container, tint: ColorMatrixFilter, style: SceneStyle): void {
    if (style.lighting === 'day') {
      content.filters = [];

      return;
    }

    const lighting = SCENE_LIGHTING_PRESETS[style.lighting];
    tint.reset();
    tint.tint(lighting.worldTint, false);
    tint.brightness(lighting.worldBrightness, true);
    tint.saturate(lighting.worldSaturation, true);
    content.filters = [tint];
  }

  private applyViewport(): void {
    if (this.world === null || this.viewport === null) {
      return;
    }

    const zoom = this.viewport.zoom;
    this.world.scale.set(zoom);
    this.world.position.set(
      this.viewport.width / 2 - this.viewport.x * zoom,
      this.viewport.height / 2 - this.viewport.y * zoom,
    );
  }

  /**
   * Пересобирает видимые этажи в мире корня.
   *
   * Корень — общая земля; этажи строений идут по возрастанию отметки, активная
   * стопка — последней. Каждый этаж рисуется в своей группе теми же
   * помощниками, что и раньше: они работают в координатах поля, а группа несёт
   * преобразование вложения.
   */
  /**
   * Готовит верхние контейнеры: сетка и токены поверх всех этажей.
   *
   * Порядок важен: поля добавляются в `world` при сборке, поэтому контейнеры
   * переприкрепляются в конец после каждой пересборки сцены.
   */
  private prepareOverlayLayers(): void {
    if (
      this.world === null ||
      this.zoneLayer === null ||
      this.gridTopLayer === null ||
      this.tokenLayer === null ||
      this.areaTargetLayer === null ||
      this.waypointLayer === null ||
      this.hintLayer === null
    ) {
      return;
    }

    for (const layer of [
      this.zoneLayer,
      this.gridTopLayer,
      this.tokenLayer,
      this.areaTargetLayer,
      this.waypointLayer,
      this.hintLayer,
    ]) {
      for (const child of layer.removeChildren()) {
        child.destroy({ children: true, texture: false, textureSource: false });
      }
      this.world.addChild(layer);
    }

    this.zoneFieldLayers.clear();
    this.tokenFieldLayers.clear();
    this.areaTargetFieldLayers.clear();
    this.waypointFieldLayers.clear();
    this.hintFieldLayers.clear();
    for (const field of this.fields) {
      const zoneGroup = new Container();
      zoneGroup.position.set(field.group.position.x, field.group.position.y);
      zoneGroup.scale.set(field.group.scale.x, field.group.scale.y);
      this.zoneLayer.addChild(zoneGroup);
      this.zoneFieldLayers.set(field.boardId, zoneGroup);

      const tokenGroup = new Container();
      tokenGroup.position.set(field.group.position.x, field.group.position.y);
      tokenGroup.scale.set(field.group.scale.x, field.group.scale.y);
      this.tokenLayer.addChild(tokenGroup);
      this.tokenFieldLayers.set(field.boardId, tokenGroup);

      const areaTargetGroup = new Container();
      areaTargetGroup.position.set(field.group.position.x, field.group.position.y);
      areaTargetGroup.scale.set(field.group.scale.x, field.group.scale.y);
      this.areaTargetLayer.addChild(areaTargetGroup);
      this.areaTargetFieldLayers.set(field.boardId, areaTargetGroup);

      const waypointGroup = new Container();
      waypointGroup.position.set(field.group.position.x, field.group.position.y);
      waypointGroup.scale.set(field.group.scale.x, field.group.scale.y);
      this.waypointLayer.addChild(waypointGroup);
      this.waypointFieldLayers.set(field.boardId, waypointGroup);

      const hintGroup = new Container();
      hintGroup.position.set(field.group.position.x, field.group.position.y);
      hintGroup.scale.set(field.group.scale.x, field.group.scale.y);
      this.hintLayer.addChild(hintGroup);
      this.hintFieldLayers.set(field.boardId, hintGroup);
    }

    this.drawWaypoints();
    this.drawDistanceHints();
    this.drawFacingCone();
    this.drawAreaPreview();
  }

  private rebuild(): void {
    this.clearAll();
    this.water.resetStyleAppliers();
    this.waterNodes = [];
    this.fireNodes = [];
    const model = this.model;
    if (model === null || this.world === null) {
      return;
    }

    const plan = sceneFloorPlanService.plan(model);
    this.floorPlan = plan;
    this.activeField = null;
    for (const floor of plan.floors) {
      const field = this.createField(floor);
      this.fields.push(field);
      if (floor.active) {
        this.activeField = field;
      }
    }
    this.prepareOverlayLayers();

    const activeBoard = model.boards.find((board) => board.id === model.activeBoardId);
    this.layers = this.activeField?.layers ?? {};
    this.fieldScale = this.activeField?.scale ?? 1;
    this.boardBounds =
      activeBoard === undefined ? null : { x: 0, y: 0, width: activeBoard.boundWidth, height: activeBoard.boundHeight };

    if (activeBoard !== undefined) {
      this.drawZones(activeBoard);
      const showGrid = model.showGrid ?? model.gridOnTop === true;
      if (showGrid) {
        this.drawTopGrid(activeBoard);
      } else if (this.isEdit()) {
        this.drawGrid(activeBoard);
        this.drawGridOverlay(activeBoard);
      }
    }
    if (activeBoard !== undefined && this.isEdit()) {
      this.drawEnclosures(activeBoard);
    }

    this.drawOverlay();
    this.drawGameFog();
    this.drawRoute();
    this.drawWaypoints();
    this.drawDistanceHints();
    this.paintActors();
    this.drawPortalHover();
    this.drawSelection();
    if (activeBoard !== undefined && this.isEdit()) {
      this.drawBoardFrame(activeBoard);
      this.drawDraft();
    }
  }

  /**
   * Группа этажа и его содержимое.
   *
   * @param floor Видимый этаж из плана.
   *
   * @returns Готовая группа в мире корня.
   */
  private createField(floor: SceneFloor): SceneFieldRender {
    const group = new Container();
    group.label = `scene-floor-${floor.boardId}`;
    this.world?.addChild(group);
    const { layers, content, tint } = this.createFieldLayers(group);
    group.position.set(floor.transform.x, floor.transform.y);
    group.scale.set(floor.transform.scaleX, floor.transform.scaleY);

    const field: SceneFieldRender = {
      boardId: floor.boardId,
      group,
      layers,
      content,
      tint,
      scale: Math.max(floor.transform.scaleX, floor.transform.scaleY),
    };
    this.drawField(field, floor);

    return field;
  }

  /**
   * Содержимое одного этажа в его собственных координатах.
   *
   * Помощники рисования читают `this.layers` и `this.boardBounds`, поэтому на
   * время этажа они подменяются; после — возвращаются к активному этажу.
   *
   * @param field Группа этажа.
   * @param floor Описание этажа.
   */
  private drawField(field: SceneFieldRender, floor: SceneFloor): void {
    const model = this.model;
    if (model === null) {
      return;
    }

    const board = floor.board;
    const savedLayers = this.layers;
    const savedBounds = this.boardBounds;
    const savedScale = this.fieldScale;
    this.layers = field.layers;
    this.boardBounds = { x: 0, y: 0, width: board.boundWidth, height: board.boundHeight };
    this.fieldScale = field.scale;

    if (floor.root) {
      this.drawBackdrop(board);
    }

    const elements = model.elements
      .filter((element) => element.boardId === board.id)
      .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id);
    const terrainElements = elements
      .filter((element) => element.kind === 'terrain')
      .sort(
        (left, right) =>
          sceneTerrainRank(left) - sceneTerrainRank(right) || left.sortOrder - right.sortOrder || left.id - right.id,
      );
    const resolution = model.resolution;
    const zoom = SCENE_DRAW_ZOOM;
    const waterElements = terrainElements.filter((element) => element.props.kind === 'water');
    const islandElements = terrainElements.filter((element) => element.props.overWater === true);
    // Острова — дырки воды: контур суши уходит в поле глубины до того, как
    // вода начнёт печь мель, накат и мокрый песок. Сухой берег рисуется на
    // стороне острова теми же свойствами воды.
    const shores = sceneIslandShores(terrainElements, resolution);
    const beachByIsland = new Map<number, SceneIslandShore>();
    const insets = new Map<number, SceneGrassInset>();
    const holesByWater = new Map<number, ScenePoint[][]>();
    for (const shore of shores) {
      const holes = holesByWater.get(shore.water.id);
      if (holes === undefined) {
        holesByWater.set(shore.water.id, [shore.contour]);
      } else {
        holes.push(shore.contour);
      }

      const width = shore.water.props.shoreWidth ?? 0;
      if ((shore.water.props.shoreKind ?? 'none') === 'none' || width <= 0) {
        continue;
      }

      beachByIsland.set(shore.island.id, shore);
      insets.set(shore.island.id, { contour: shore.contour, distance: width });
    }

    this.water.clearIslands();
    for (const [waterId, holes] of holesByWater) {
      this.water.setIslands(waterId, holes);
    }

    // Основания декора должны быть известны до первого кадра воды:
    // контактная пена и рябь считаются по тем же полигонам, что и
    // непроходимая площадка в навмеше.
    this.water.clearObstacles();
    for (const water of waterElements) {
      this.water.setObstacles(water.id, this.waterObstacles.collect(elements, water, resolution));
    }

    for (const element of terrainElements) {
      if (element.props.overWater === true) {
        continue;
      }
      this.drawTerrain(element);
    }

    for (const element of waterElements) {
      this.drawWaterPlane(element, resolution, zoom);
      this.drawWaterFoam(element, resolution, zoom);
    }

    // Остров лежит поверх воды и её плёнки, но под стенами, настилами и декором.
    for (const element of islandElements) {
      const beach = beachByIsland.get(element.id);
      if (beach === undefined) {
        this.drawTerrain(element, this.layers.islands);
        continue;
      }

      // Свой берег у острова не рисуется: воду слушает вода, иначе полос было
      // бы две — сухая снаружи и мель внутри, а урез потерялся бы между ними.
      this.drawTerrain(element, this.layers.islands, { shore: false, spill: false });
      if (this.layers.islands !== undefined) {
        this.terrain.paintIslandShore(this.layers.islands, element, beach.water, resolution, zoom);
      }
    }

    const bridgeElements = elements.filter((element) => this.isGroundDeck(element));
    const walls = elements.filter((element) => element.kind === 'obstacle' && element.shape.type === 'wall');
    const openings = elements.filter((element) => element.kind === 'opening');
    const cut = this.cutRect(floor);
    const decorElements = elements
      .filter((element) => element.kind === 'decor')
      .sort(
        (left, right) =>
          this.decor.anchorY(left) - this.decor.anchorY(right) ||
          left.sortOrder - right.sortOrder ||
          left.id - right.id,
      );
    // Стены рисуются одной сетью до остальных препятствий: в углах соседние
    // ленты сходятся в общий узел, и угол делается митрой, а не двумя торцами.
    this.drawThresholds(elements, walls, openings);
    this.drawWalls(walls, openings);

    for (const element of elements) {
      if (
        element.kind === 'terrain' ||
        element.kind === 'decor' ||
        this.isGroundDeck(element) ||
        this.isFloorOpening(element) ||
        (element.kind === 'obstacle' && element.shape.type === 'wall')
      ) {
        continue;
      }

      // Дверь и окно — часть срезанной стены: отдельной полосой они торчали бы
      // из-под полупрозрачной плиты. За пятном реза стена остаётся, поэтому
      // проём ворот в заборе двора рисуется.
      if (
        cut !== null &&
        element.kind === 'opening' &&
        element.shape.type === 'wall' &&
        this.insideCut(cut, element.shape)
      ) {
        continue;
      }

      if (element.kind === 'deploy_zone') continue;
      this.drawElement(element, walls);
    }

    this.drawProps(board, bridgeElements, decorElements, terrainElements, waterElements, resolution, insets);
    this.drawRoofHatchRims(board);
    // Площадки перехода стоят на твёрдом полу: вырезать их из заливки пола
    // нельзя, иначе под актором на стыке этажей снова появится дыра. Настоящие
    // вырезы — только колодцы.
    this.applyContentClip(board, this.slabHoles(floor, false), cut);

    // Плита выбранного этажа полупрозрачна: сквозь неё виден этаж ниже. Стены,
    // декор и акторы остаются непрозрачными — прозрачность только у пола.
    if (floor.boardId === this.planSlabBoardId()) {
      const terrain = field.layers.terrain;
      if (terrain !== undefined) {
        terrain.alpha = SCENE_FLOOR.slabAlpha;
      }
    }

    this.layers = savedLayers;
    this.boardBounds = savedBounds;
    this.fieldScale = savedScale;
  }

  /**
   * Проёмы в плите этажа: настоящие вырезы, а не заливка поверх.
   *
   * Колодец — прямоугольный проём `stairs` без целевого поля. Площадка с
   * целью — верхняя ступень марша, а не плита: под ней тоже вырез, иначе
   * верхние ступени прятались бы под доской, а актор на них оказывался бы
   * в перекрытии. Настил площадки уже даёт сам марш на его отметке.
   *
   * @param floor Этаж.
   * @param doors Учитывать площадки перехода; для заливки пола они не вырезы.
   *
   * @returns Прямоугольники вырезов в координатах поля.
   */
  private slabHoles(floor: SceneFloor, doors = true): SceneBounds[] {
    if (this.model === null || !this.slabCutaway) {
      return [];
    }

    // У корня плита не просвечивает целиком: видны только пятна подвалов.
    if (floor.root) {
      return this.basementHoles(floor.boardId);
    }

    if (floor.boardId !== this.planSlabBoardId()) {
      return [];
    }

    return sceneFloorPlanService.slabHoles(this.model, floor.boardId, doors);
  }

  /**
   * Колодцы в проходимой крыше: марши, которые выходят на неё.
   *
   * Лестница на крышу не прорезает плиту отдельным проёмом: крыша — настил, а
   * не перекрытие с заливкой. Поэтому её настил режется по верхней части марша,
   * верх которого совпадает с крышей, — так виден люк и проход вниз, а
   * остальная лестница остаётся под крышей.
   *
   * @param boardId Поле этажа.
   *
   * @returns Проёмы в координатах поля.
   */
  private roofHoles(boardId: number): SceneRoofHatch[] {
    const model = this.model;
    if (model === null) {
      return [];
    }

    return sceneRoofHatches(
      model.elements.filter((element) => element.boardId === boardId),
      Math.max(1, model.resolution),
    );
  }

  /**
   * Рамка вокруг проёма в настиле крыши.
   *
   * Вырез маски не даёт края: ступени видны, но сам проём читается плохо.
   * Рамка рисуется толстой линией по контуру: наружная половина остаётся,
   * внутреннюю срезает маска.
   *
   * @param board Поле этажа.
   */
  private drawRoofHatchRims(board: SceneBoard): void {
    const layer = this.layers.deckRoofs;
    const holes = this.roofHoles(board.id);
    if (layer === undefined || holes.length === 0) {
      return;
    }

    const graphics = new Graphics();
    for (const hole of holes) {
      graphics.poly(hole.polygon.flat()).stroke({
        color: SCENE_ROOF.deckEdgeColor,
        width: Math.max(2, SCENE_ROOF.hatchRim * 2),
        alpha: 0.9,
      });
    }
    layer.addChild(graphics);
  }

  /**
   * Пятна подвалов в плите корня.
   *
   * Подвал — вложение корня с отрицательной отметкой. Сквозь его пятно видно
   * пол подвала; остальная земля остаётся непрозрачной.
   *
   * @param rootBoardId Корень.
   *
   * @returns Прямоугольники пятен в координатах корня.
   */
  private basementHoles(rootBoardId: number): SceneBounds[] {
    if (this.model === null) {
      return [];
    }

    const holes: SceneBounds[] = [];
    for (const enclosure of this.model.enclosures) {
      if (enclosure.parentBoardId !== rootBoardId || enclosure.elevation >= 0) {
        continue;
      }

      const shape = enclosure.footprint;
      if (shape.type === 'rect') {
        holes.push({ x: shape.x, y: shape.y, width: shape.w, height: shape.h });
      }
    }

    return holes;
  }

  /** Плита какого этажа сейчас в разрезе; null — нет. */
  private planSlabBoardId(): number | null {
    if (this.model === null || !this.slabCutaway) {
      return null;
    }

    return this.floorPlan?.slabBoardId ?? null;
  }

  /**
   * Пятно плиты фокуса в координатах этажа под разрезом.
   *
   * Стены и потолок нижнего этажа срезаны там, где над ними лежит пол
   * выбранного этажа: сквозь полупрозрачную плиту виден план. За пятном
   * стены остаются — там над ними неба нет только у соседних строений.
   *
   * @param floor Этаж.
   *
   * @returns Прямоугольник реза или null, если резать нечего.
   */
  private cutRect(floor: SceneFloor): SceneBounds | null {
    if (this.model === null || !this.slabCutaway || !floor.underCut) {
      return null;
    }

    const active = this.model.boards.find((board) => board.id === this.model?.activeBoardId);
    if (active === undefined) {
      return null;
    }

    // Режется только нарисованный пол, а не всё поле: поля обзора вокруг
    // плана — не плита, и стены двора под ними остаются.
    const slab = sceneFloorPlanService.slabBounds(this.model, active.id);
    if (slab === null) {
      return null;
    }

    const transform = sceneFloorPlanService.transform(this.model, active.id);
    const margin = Math.max(0, this.model.resolution * SCENE_FLOOR.cutMarginIpari);
    const left = transform.x + slab.x * transform.scaleX - margin;
    const top = transform.y + slab.y * transform.scaleY - margin;
    const right = transform.x + (slab.x + slab.width) * transform.scaleX + margin;
    const bottom = transform.y + (slab.y + slab.height) * transform.scaleY + margin;
    const start = sceneFloorPlanService.toLocal(floor.transform, [left, top]);
    const end = sceneFloorPlanService.toLocal(floor.transform, [right, bottom]);
    // Вырез обязан лежать внутри поля: иначе маска не режет вовсе. Пятно
    // вложения и так внутри родителя, но запас реза может выйти за край.
    const x = Math.max(0, Math.min(start[0], end[0]));
    const y = Math.max(0, Math.min(start[1], end[1]));
    const width = Math.min(floor.board.boundWidth, Math.max(start[0], end[0])) - x;
    const height = Math.min(floor.board.boundHeight, Math.max(start[1], end[1])) - y;
    if (width <= 0 || height <= 0) {
      return null;
    }

    return { x, y, width, height };
  }

  /**
   * Проём на срезанной стене: его габарит целиком внутри пятна реза.
   *
   * За пятном стена остаётся, и её дверь или окно тоже: иначе ворота в заборе
   * вокруг дома исчезли бы вместе с планом первого этажа.
   *
   * @param cut Пятно реза в координатах поля.
   * @param shape Фигура проёма.
   *
   * @returns true — проём лежит на срезанной части стены.
   */
  private insideCut(cut: SceneBounds, shape: SceneShape): boolean {
    const box = sceneGeometryService.bounds(shape);

    return (
      box.x >= cut.x &&
      box.y >= cut.y &&
      box.x + box.width <= cut.x + cut.width &&
      box.y + box.height <= cut.y + cut.height
    );
  }

  /**
   * Декор и пучки травы одним списком по `y` якоря.
   *
   * Общая сортировка нужна, чтобы трава за деревом уходила под его спрайт, а
   * трава перед деревом перекрывала низ ствола.
   */
  private drawProps(
    board: SceneBoard,
    bridgeElements: SceneElement[],
    decorElements: SceneElement[],
    terrainElements: SceneElement[],
    waterElements: SceneElement[],
    resolution: number,
    insets: ReadonlyMap<number, SceneGrassInset>,
  ): void {
    const layer = this.layers.decor;
    const ground = this.layers.ground;
    if (layer === undefined || ground === undefined) {
      return;
    }

    // Острова и насыпи: на них декор стоит на суше, хотя контур воды его накрывает.
    const dryElements = terrainElements.filter((element) => element.props.overWater === true);

    const bounds = { x: 0, y: 0, width: board.boundWidth, height: board.boundHeight };
    // Мосты, съезды и лестницы — пол над водой и под оверлеями, декором и
    // акторами. Съезду нужна доля низкой части: под ней насыпь, а не просвет.
    const heightElements = [...terrainElements, ...bridgeElements];
    for (const element of bridgeElements) {
      const blockedShare =
        element.props.kind === 'ramp' ? sceneRampBlockedShare(element, heightElements, resolution) : 0;
      // Подложка марша — материал пола: доски, камень или плитка из тех же
      // текстур, что у террейна. Мосту и съезду материал не нужен.
      const surface =
        element.props.kind === 'stairs' && element.shape.type === 'rect'
          ? this.stairSurfaces.surface(element.props.material, element.shape, element.props.elevation ?? 0, resolution)
          : null;
      const painted = this.bridge.paint(element, resolution, SCENE_DRAW_ZOOM, blockedShare, surface);
      if (painted !== null) {
        ground.addChild(painted);
      }
    }

    this.drawFloorOpenings(board.id, ground);

    // Трава сеется только по террейну, но настил обязан её перекрывать:
    // иначе пучки растут прямо на досках. Трава идёт первой, чтобы более
    // поздние мосты и съезды попали в блокеры раскладки.
    const grassElements = [
      ...terrainElements.filter((element) => element.props.kind === 'grass'),
      ...terrainElements.filter((element) => element.props.kind !== 'grass'),
      ...bridgeElements,
    ];
    const carpet = this.editing
      ? []
      : this.grass.band(this.grass.placeCarpet(grassElements, bounds, resolution, insets), resolution);
    const props = [
      ...carpet.map((band, index) => ({
        anchorY: band.y,
        rank: -1,
        order: 0,
        id: index,
        draw: (): void => {
          const mesh = this.carpetMesh(band.tufts);
          if (mesh !== null) {
            layer.addChild(mesh);
            this.propY.set(mesh, band.y);
          }
        },
      })),
      ...decorElements.map((element) => {
        const anchorY = this.decor.anchorY(element);

        return {
          anchorY,
          rank: 1,
          order: element.sortOrder,
          id: element.id,
          draw: (): void => {
            const group = this.decorGroup(element, waterElements, dryElements, resolution);
            if (group !== null) {
              layer.addChild(group);
              this.propY.set(group, anchorY);
            }
          },
        };
      }),
      ...(this.editing ? [] : this.grass.placeClumps(grassElements, bounds, resolution, insets)).map((tuft) => ({
        anchorY: tuft.y,
        rank: 0,
        order: 0,
        id: tuft.sequence,
        draw: (): void => {
          const sprite = this.grass.paint(layer, tuft);
          if (sprite !== null) {
            this.propY.set(sprite, tuft.y);
          }
        },
      })),
    ];
    props.sort(
      (left, right) =>
        left.anchorY - right.anchorY || left.rank - right.rank || left.order - right.order || left.id - right.id,
    );
    for (const prop of props) {
      prop.draw();
    }
  }

  /**
   * Туман войны боя: маски полей и призрачные метки воспоминаний.
   *
   * Слой лежит выше мира и ниже фигур: живые фигуры приходят с сервера
   * только видимыми, а воспоминания рисуются приглушёнными маркерами.
   * Маска боя приходит в occupancy-клетках (обычно ¼ ипари) и рисуется
   * текстурой на поле, а не сотнями прямоугольников Graphics.
   */
  private drawGameFog(): void {
    for (const field of this.fields) {
      this.removeGameFogMarks(field);
    }

    const overlay = this.fogOverlay;
    if (overlay === null || this.isEdit()) {
      for (const handle of this.gameFogSprites.values()) {
        handle.sprite.visible = false;
      }
      for (const boardId of [...this.gameFogSprites.keys()]) {
        this.releaseGameFogSprite(boardId);
      }

      return;
    }

    const seen = new Set<number>();
    for (const board of overlay.boards) {
      const field = this.fieldOf(board.boardId);
      const layer = field?.layers.gameFog;
      if (field === null || layer === undefined) {
        continue;
      }

      seen.add(board.boardId);
      const visible = this.maskBytes(board.visible);
      const explored = this.maskBytes(board.explored);
      const resolution = this.model?.resolution ?? 64;
      const sceneWidth = board.width * board.cell;
      const sceneHeight = board.height * board.cell;
      const ipariWidth = sceneWidth / Math.max(1, resolution);
      const ipariHeight = sceneHeight / Math.max(1, resolution);
      const pixelsPerIpari = Math.min(
        SCENE_FOG_OVERLAY.texturePixelsPerIpari,
        SCENE_FOG_OVERLAY.textureMaxSide / Math.max(1, ipariWidth, ipariHeight),
      );
      const canvasWidth = Math.max(1, Math.round(ipariWidth * pixelsPerIpari));
      const canvasHeight = Math.max(1, Math.round(ipariHeight * pixelsPerIpari));
      const blurPx = SCENE_FOG_OVERLAY.edgeBlurIpari * pixelsPerIpari;
      const marginPx = Math.ceil(blurPx * 4) + 2;
      let handle = this.gameFogSprites.get(board.boardId);
      if (handle === undefined || handle.columns !== canvasWidth || handle.rows !== canvasHeight) {
        if (handle !== undefined) {
          this.releaseGameFogSprite(board.boardId);
        }
        handle = this.createGameFogSprite(canvasWidth, canvasHeight, marginPx);
        this.gameFogSprites.set(board.boardId, handle);
      }
      this.writeGameFogTexture(
        handle,
        visible,
        explored,
        board.width,
        board.height,
        board.cell,
        resolution,
        blurPx,
        marginPx,
      );
      handle.sprite.visible = true;
      handle.sprite.position.set(0, 0);
      handle.sprite.width = sceneWidth;
      handle.sprite.height = sceneHeight;
      if (handle.sprite.parent !== layer) {
        layer.addChild(handle.sprite);
      }
    }

    for (const boardId of [...this.gameFogSprites.keys()]) {
      if (!seen.has(boardId)) {
        this.releaseGameFogSprite(boardId);
      }
    }

    for (const memory of overlay.memories) {
      const field = this.fieldOf(memory.boardId);
      const layer = field?.layers.gameFog;
      if (field === null || layer === undefined) {
        continue;
      }

      const zoom = Math.max(0.001, (this.viewport?.zoom ?? 1) * field.scale);
      const marker = new Graphics();
      marker
        .circle(memory.x, memory.y, memory.radius)
        .fill({ color: SCENE_FOG_OVERLAY.memoryFill, alpha: SCENE_FOG_OVERLAY.memoryFillAlpha })
        .stroke({
          color: SCENE_FOG_OVERLAY.memoryStroke,
          width: SCENE_FOG_OVERLAY.memoryStrokePixels / zoom,
          alpha: SCENE_FOG_OVERLAY.memoryStrokeAlpha,
        });
      layer.addChild(marker);

      if (memory.label !== '') {
        const text = new Text({
          text: memory.label,
          style: {
            fontFamily: 'Arial, sans-serif',
            fontSize: SCENE_FOG_OVERLAY.fontSize,
            fontWeight: '600',
            fill: SCENE_FOG_OVERLAY.textColor,
          },
          resolution: this.dpr,
        });
        text.anchor.set(0.5, 1);
        text.position.set(memory.x, memory.y - memory.radius * SCENE_FOG_OVERLAY.labelOffsetRatio);
        text.scale.set(1 / zoom);
        layer.addChild(text);
      }
    }
  }

  /**
   * Убирает метки воспоминаний, оставляя живые спрайты маски.
   *
   * @param field Поле.
   */
  private removeGameFogMarks(field: SceneFieldRender): void {
    const layer = field.layers.gameFog;
    if (layer === undefined) {
      return;
    }
    const sprites = new Set<Sprite>();
    for (const handle of this.gameFogSprites.values()) {
      sprites.add(handle.sprite);
    }
    for (const child of layer.removeChildren()) {
      if (!sprites.has(child as Sprite)) {
        child.destroy({ children: true, texture: false, textureSource: false });
      }
    }
  }

  /** Спрайт маски тумана боя; канвы и текстура переиспользуются между тиками. */
  private createGameFogSprite(columns: number, rows: number, marginPx: number): FogSpriteHandle {
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, columns);
    canvas.height = Math.max(1, rows);
    const context = canvas.getContext('2d');
    const sourceCanvas = document.createElement('canvas');
    sourceCanvas.width = Math.max(1, columns + marginPx * 2);
    sourceCanvas.height = Math.max(1, rows + marginPx * 2);
    const sourceContext = sourceCanvas.getContext('2d');
    if (context === null || sourceContext === null) {
      const texture = Texture.EMPTY;

      return {
        sprite: new Sprite(texture),
        texture,
        canvas,
        context: null,
        image: null,
        columns,
        rows,
        sourceCanvas,
        sourceContext: null,
      };
    }

    const texture = Texture.from(canvas);
    texture.source.scaleMode = 'linear';

    return {
      sprite: new Sprite(texture),
      texture,
      canvas,
      context,
      image: null,
      columns,
      rows,
      sourceCanvas,
      sourceContext,
    };
  }

  /** Рисует в канву сглаженную векторную маску боя и размывает её край. */
  private writeGameFogTexture(
    handle: FogSpriteHandle,
    visible: Uint8Array,
    explored: Uint8Array,
    gridWidth: number,
    gridHeight: number,
    cell: number,
    resolution: number,
    blurPx: number,
    marginPx: number,
  ): void {
    if (
      handle.context === null ||
      handle.sourceCanvas === undefined ||
      handle.sourceContext === null ||
      handle.sourceContext === undefined
    ) {
      return;
    }

    if (
      handle.sourceCanvas.width !== handle.columns + marginPx * 2 ||
      handle.sourceCanvas.height !== handle.rows + marginPx * 2
    ) {
      handle.sourceCanvas.width = handle.columns + marginPx * 2;
      handle.sourceCanvas.height = handle.rows + marginPx * 2;
    }
    sceneGameFogMaskService.draw(
      handle.sourceContext,
      handle.columns,
      handle.rows,
      gridWidth,
      gridHeight,
      cell,
      resolution,
      visible,
      explored,
      marginPx,
    );
    handle.context.setTransform(1, 0, 0, 1, 0, 0);
    handle.context.clearRect(0, 0, handle.columns, handle.rows);
    handle.context.filter = `blur(${blurPx}px)`;
    handle.context.drawImage(handle.sourceCanvas, -marginPx, -marginPx);
    handle.context.filter = 'none';
    handle.texture.source.update();
  }

  /** Освобождает спрайты маски тумана боя. */
  private releaseGameFogSprites(): void {
    for (const boardId of [...this.gameFogSprites.keys()]) {
      this.releaseGameFogSprite(boardId);
    }
  }

  /** Освобождает спрайт и текстуру маски тумана боя одного поля. */
  private releaseGameFogSprite(boardId: number): void {
    const handle = this.gameFogSprites.get(boardId);
    if (handle === undefined) {
      return;
    }

    this.gameFogSprites.delete(boardId);
    handle.sprite.removeFromParent();
    handle.sprite.destroy();
    if (handle.texture !== Texture.EMPTY) {
      handle.texture.destroy(true);
    }
  }

  /**
   * Декодирует base64 маски в байты.
   *
   * @param encoded Строка маски.
   * @returns Байты.
   */
  private maskBytes(encoded: string): Uint8Array {
    try {
      const raw = atob(encoded);
      const bytes = new Uint8Array(raw.length);
      for (let index = 0; index < raw.length; index += 1) {
        bytes[index] = raw.charCodeAt(index);
      }

      return bytes;
    } catch {
      return new Uint8Array();
    }
  }

  /**
   * Оверлеи: стоимость и туман — над миром, туман выше стоимости.
   *
   * Стоимость — авторская подсказка, а не часть мира: траву и кроны она может
   * подкрасить, зато непроходимые клетки и скорости читаются поверх декора.
   * Туман — маска мира: дерево и трава за пределами обзора должны темнеть, а
   * не светиться поверх неё, поэтому он лежит выше стоимости.
   */
  private drawOverlay(): void {
    if (this.overlayPaints.size === 0 || this.isEdit()) {
      this.releaseFogSprites();
      for (const field of this.fields) {
        this.clearFieldLayer(field, 'overlay');
        this.clearFieldLayer(field, 'fog');
      }
      this.costPaints.clear();

      return;
    }

    const painted = new Set<number>();
    for (const field of this.fields) {
      const paint = this.overlayPaints.get(field.boardId);
      const costs = field.layers.overlay;
      const fog = field.layers.fog;
      if (paint === undefined || costs === undefined || fog === undefined) {
        if (costs !== undefined && this.costPaints.has(field.boardId)) {
          this.clearFieldLayer(field, 'overlay');
          this.costPaints.delete(field.boardId);
        }
        this.hideFog(field.boardId);

        continue;
      }

      painted.add(field.boardId);
      // Стоимость меняется только с данными поля, туман — каждый тик.
      if (this.costPaints.get(field.boardId) !== paint.costs) {
        this.clearFieldLayer(field, 'overlay');
        this.paintBands(costs, paint.costs);
        this.costPaints.set(field.boardId, paint.costs);
      }
      this.paintFog(field.boardId, fog, paint.fog);
    }

    for (const boardId of [...this.fogSprites.keys()]) {
      if (!painted.has(boardId)) {
        this.releaseFogSprite(boardId);
      }
    }
    for (const boardId of [...this.costPaints.keys()]) {
      if (!painted.has(boardId)) {
        this.costPaints.delete(boardId);
      }
    }
  }

  /** Прячет туман поля: маска пропала, спрайт остаётся для следующего тика. */
  private hideFog(boardId: number): void {
    const handle = this.fogSprites.get(boardId);
    if (handle !== undefined) {
      handle.sprite.visible = false;
    }
  }

  /** Чистит слой одного поля: у оверлеев их столько же, сколько этажей. */
  private clearFieldLayer(field: SceneFieldRender, name: SceneLayerName): void {
    const layer = field.layers[name];
    if (layer === undefined) {
      return;
    }

    layer.mask = null;
    const children = layer.removeChildren();
    for (const child of children) {
      child.destroy({ children: true, texture: false, textureSource: false });
    }
  }

  /** Полосы заливки одним `Graphics` на слой: один draw call вместо сотен. */
  private paintBands(layer: Container, bands: readonly SceneOverlayBand[]): void {
    if (bands.length === 0) {
      return;
    }

    const graphics = new Graphics();
    for (const band of bands) {
      graphics.rect(band.x, band.y, band.width, band.height).fill({ color: band.color, alpha: band.alpha });
    }
    layer.addChild(graphics);
  }

  /**
   * Туман одной текстурой: тексель мельче клетки и линейная фильтрация.
   *
   * Маска растягивается на сетку с `linear`, поэтому край сглаживается без
   * шейдера. Текстура и спрайт живут между тиками: обновляется только альфа
   * через `source.update()`, а не создаётся новая текстура и новый спрайт.
   */
  private paintFog(boardId: number, layer: Container, mask: SceneOverlayMask | null): void {
    if (mask === null) {
      this.hideFog(boardId);

      return;
    }

    let handle = this.fogSprites.get(boardId);
    if (handle === undefined || handle.columns !== mask.columns || handle.rows !== mask.rows) {
      if (handle !== undefined) {
        this.releaseFogSprite(boardId);
      }
      handle = this.createFogSprite(mask);
      this.fogSprites.set(boardId, handle);
      layer.addChild(handle.sprite);
    } else {
      this.writeFogTexture(handle, mask);
    }

    handle.sprite.visible = true;
    handle.sprite.position.set(mask.x, mask.y);
    handle.sprite.width = mask.columns * mask.cell;
    handle.sprite.height = mask.rows * mask.cell;
    if (handle.sprite.parent !== layer) {
      layer.addChild(handle.sprite);
    }
  }

  /** Спрайт и текстура тумана; контекст канвы переиспользуется между тиками. */
  private createFogSprite(mask: SceneOverlayMask): FogSpriteHandle {
    const canvas = document.createElement('canvas');
    canvas.width = mask.columns;
    canvas.height = mask.rows;
    const context = canvas.getContext('2d');
    if (context === null) {
      const texture = Texture.EMPTY;
      const handle: FogSpriteHandle = {
        sprite: new Sprite(texture),
        texture,
        canvas,
        context: null,
        image: null,
        columns: mask.columns,
        rows: mask.rows,
      };

      return handle;
    }

    const image = context.createImageData(mask.columns, mask.rows);
    const red = (mask.color >> 16) & 0xff;
    const green = (mask.color >> 8) & 0xff;
    const blue = mask.color & 0xff;
    for (let index = 0; index < image.data.length; index += 4) {
      image.data[index] = red;
      image.data[index + 1] = green;
      image.data[index + 2] = blue;
    }

    const texture = Texture.from(canvas);
    texture.source.scaleMode = 'linear';
    const handle: FogSpriteHandle = {
      sprite: new Sprite(texture),
      texture,
      canvas,
      context,
      image,
      columns: mask.columns,
      rows: mask.rows,
    };
    this.writeFogTexture(handle, mask);

    return handle;
  }

  /** Переносит альфу маски в канву спрайта и обновляет текстуру. */
  private writeFogTexture(handle: FogSpriteHandle, mask: SceneOverlayMask): void {
    if (handle.image === null || handle.context === null) {
      return;
    }

    const data = handle.image.data;
    const alpha = mask.alpha;
    for (let index = 0; index < alpha.length; index += 1) {
      data[index * 4 + 3] = alpha[index];
    }
    handle.context.putImageData(handle.image, 0, 0);
    handle.texture.source.update();
  }

  /** Освобождает спрайты тумана всех полей. */
  private releaseFogSprites(): void {
    for (const boardId of [...this.fogSprites.keys()]) {
      this.releaseFogSprite(boardId);
    }
  }

  /** Освобождает спрайт и текстуру тумана одного поля. */
  private releaseFogSprite(boardId: number): void {
    const handle = this.fogSprites.get(boardId);
    if (handle === undefined) {
      return;
    }

    this.fogSprites.delete(boardId);
    handle.sprite.removeFromParent();
    handle.sprite.destroy();
    if (handle.texture !== Texture.EMPTY) {
      handle.texture.destroy(true);
    }
  }

  /** Линия маршрута: над миром и туманом, под ручками редактирования. */
  private drawRoute(): void {
    // Линия маршрута живёт в координатах своего поля: у каждого этажа свой
    // участок, поэтому чистим слои всех видимых полей.
    for (const field of this.fields) {
      const layer = field.layers.route;
      if (layer === undefined) {
        continue;
      }

      layer.mask = null;
      for (const child of layer.removeChildren()) {
        child.destroy({ children: true, texture: false, textureSource: false });
      }
    }

    if (this.route === null || this.route.points.length < 2 || this.isEdit()) {
      return;
    }

    const grouped = new Map<number, SceneNavSegment[]>();
    for (const segment of this.route.segments) {
      if (segment.points.length < 2) {
        continue;
      }

      const list = grouped.get(segment.boardId) ?? [];
      list.push(segment);
      grouped.set(segment.boardId, list);
    }

    for (const [boardId, segments] of grouped) {
      const field = this.fieldOf(boardId);
      const layer = field?.layers.route;
      if (field === null || layer === undefined) {
        continue;
      }

      const zoom = Math.max(0.001, (this.viewport?.zoom ?? 1) * field.scale);
      const open = new Graphics();
      const covered = new Graphics();
      const dots = new Graphics();
      for (const segment of segments) {
        const target = segment.covered ? covered : open;
        const first = segment.points[0];
        target.moveTo(first[0], first[1]);
        for (const point of segment.points.slice(1)) {
          target.lineTo(point[0], point[1]);
        }

        const last = segment.points[segment.points.length - 1];
        dots.circle(first[0], first[1], 2.5 / zoom).fill({ color: 0xbfdbfe, alpha: 0.95 });
        dots.circle(last[0], last[1], 2.5 / zoom).fill({ color: 0xbfdbfe, alpha: 0.95 });
      }

      // Участок под настилом ведёт по земле: он приглушён и тоньше, чтобы не
      // читаться как дорога поверх моста.
      open.stroke({ color: 0x60a5fa, width: 3 / zoom, alpha: 0.85 });
      covered.stroke({ color: 0x1d4ed8, width: 2 / zoom, alpha: 0.4 });
      layer.addChild(open);
      layer.addChild(covered);
      layer.addChild(dots);
    }
  }

  /**
   * Маркеры шагов плана: номер, граница хода и следующий ход.
   *
   * Радиус и шрифт делятся на зум, чтобы метка оставалась одного размера на
   * экране при любом масштабе карты. В режиме правки слой не рисуется.
   */
  private drawWaypoints(): void {
    for (const layer of this.waypointFieldLayers.values()) {
      for (const child of layer.removeChildren()) {
        child.destroy({ children: true, texture: false, textureSource: false });
      }
    }

    if (this.waypoints.length === 0 || this.isEdit()) {
      return;
    }

    for (const waypoint of this.waypoints) {
      const layer = this.waypointFieldLayers.get(waypoint.boardId);
      const field = this.fieldOf(waypoint.boardId);
      if (field === null || layer === undefined) {
        continue;
      }

      const zoom = Math.max(0.001, (this.viewport?.zoom ?? 1) * field.scale);
      const radius = SCENE_WAYPOINT.radiusPx / zoom;
      const color =
        waypoint.state === 'turn-end'
          ? SCENE_WAYPOINT.turnEndFill
          : waypoint.state === 'beyond-turn'
            ? SCENE_WAYPOINT.beyondTurnFill
            : SCENE_WAYPOINT.fill;
      const circle = new Graphics();
      circle
        .circle(waypoint.x, waypoint.y, radius)
        .fill({ color, alpha: waypoint.state === 'beyond-turn' ? 0.55 : 0.92 })
        .stroke({ color: SCENE_WAYPOINT.stroke, width: SCENE_WAYPOINT.strokeWidth / zoom, alpha: 0.9 });

      const text = new Text({
        text: `${waypoint.totalOd}`,
        style: {
          fontFamily: 'Arial, sans-serif',
          fontSize: SCENE_WAYPOINT.fontSize,
          fontWeight: '600',
          fill: SCENE_WAYPOINT.textColor,
        },
        // Кружок и текст масштабируются на 1/зум, поэтому текстура должна
        // быть в разрешении экрана: иначе мелкий текст расплывается.
        resolution: this.dpr,
      });
      text.anchor.set(0.5);
      text.position.set(waypoint.x, waypoint.y);
      text.scale.set(1 / zoom);

      layer.addChild(circle);
      layer.addChild(text);
    }
  }

  /**
   * Подписи дистанции до соседних фигур.
   *
   * Слой отдельный от маркеров шагов: подпись висит у подножия фигуры и не
   * перекрывает имя. Размер держится постоянным на экране, поэтому
   * контейнер масштабируется обратно зуму.
   */
  private drawDistanceHints(): void {
    for (const layer of this.hintFieldLayers.values()) {
      for (const child of layer.removeChildren()) {
        child.destroy({ children: true, texture: false, textureSource: false });
      }
    }

    if (this.distanceHints.length === 0) {
      return;
    }

    for (const hint of this.distanceHints) {
      const layer = this.hintFieldLayers.get(hint.boardId);
      const field = this.fieldOf(hint.boardId);
      if (field === null || layer === undefined) {
        continue;
      }

      const zoom = Math.max(0.001, (this.viewport?.zoom ?? 1) * field.scale);
      const text = new Text({
        text: hint.text,
        style: {
          fontFamily: 'Arial, sans-serif',
          fontSize: SCENE_DISTANCE_HINT.fontSize,
          fontWeight: '600',
          fill: SCENE_DISTANCE_HINT.textColor,
        },
        resolution: this.dpr,
      });
      text.anchor.set(0.5);
      const width = text.width + SCENE_DISTANCE_HINT.paddingX * 2;
      const height = text.height + SCENE_DISTANCE_HINT.paddingY * 2;
      const background = new Graphics();
      background
        .roundRect(-width / 2, -height / 2, width, height, SCENE_DISTANCE_HINT.radiusPx)
        .fill({ color: hint.contact ? SCENE_DISTANCE_HINT.contactFill : SCENE_DISTANCE_HINT.fill, alpha: 0.94 })
        .stroke({ color: SCENE_DISTANCE_HINT.stroke, width: SCENE_DISTANCE_HINT.strokeWidth, alpha: 0.85 });

      const node = new Container();
      node.position.set(hint.x, hint.y + hint.radius + SCENE_DISTANCE_HINT.gapPx / zoom);
      node.scale.set(1 / zoom);
      node.addChild(background);
      node.addChild(text);
      layer.addChild(node);
    }
  }

  /**
   * Сектор свободного доворота у цели.
   *
   * Лежит в слое поля под фигурами: сам призрак цели и его стрелка остаются
   * сверху, а заливка не мешает читать маркер шага.
   */
  private drawFacingCone(): void {
    for (const field of this.fields) {
      this.clearFieldLayer(field, 'facing');
    }

    const handle = this.facingHandle;
    if (handle === null || this.isEdit() || handle.freeFrom === null || handle.freeDegrees <= 0) {
      return;
    }

    const field = this.fieldOf(handle.boardId);
    const layer = field?.layers.facing;
    if (field === null || layer === undefined) {
      return;
    }

    const zoom = Math.max(0.001, (this.viewport?.zoom ?? 1) * field.scale);
    const radius = Math.max(SCENE_FACING.minRadiusPx, handle.radius * zoom * SCENE_FACING.radiusFactor) / zoom;
    const from = ((handle.freeFrom - handle.freeDegrees) * Math.PI) / 180;
    const to = ((handle.freeFrom + handle.freeDegrees) * Math.PI) / 180;
    const graphic = new Graphics();
    graphic.moveTo(handle.x, handle.y);
    graphic.arc(handle.x, handle.y, radius, from, to);
    graphic.closePath();
    graphic.fill({ color: SCENE_FACING.fillColor, alpha: SCENE_FACING.fillAlpha });
    graphic.stroke({
      color: SCENE_FACING.strokeColor,
      width: SCENE_FACING.strokePixels / zoom,
      alpha: SCENE_FACING.strokeAlpha,
    });
    layer.addChild(graphic);
  }

  /**
   * Предпросмотр области действия: силуэт конуса и дуга допустимых осей.
   *
   * Лежит над туманом и маршрутом, но под фигурами: заливка не прячет
   * токены, а подсветка целей остаётся видна отдельным кольцом фигуры.
   */
  private drawAreaPreview(): void {
    for (const field of this.fields) {
      this.clearFieldLayer(field, 'area');
    }
    for (const group of this.areaTargetFieldLayers.values()) {
      for (const child of group.removeChildren()) {
        child.destroy({ children: true, texture: false, textureSource: false });
      }
    }

    const preview = this.areaPreview;
    if (preview === null || this.isEdit() || preview.points.length < 3) {
      return;
    }

    const field = this.fieldOf(preview.boardId);
    const layer = field?.layers.area;
    if (field === null || layer === undefined) {
      return;
    }

    const zoom = Math.max(0.001, (this.viewport?.zoom ?? 1) * field.scale);
    const shape = new Graphics();
    shape.moveTo(preview.points[0][0], preview.points[0][1]);
    for (const point of preview.points.slice(1)) {
      shape.lineTo(point[0], point[1]);
    }
    shape.closePath();
    shape.fill({ color: SCENE_AREA_PREVIEW.fillColor, alpha: SCENE_AREA_PREVIEW.fillAlpha });
    shape.stroke({
      color: SCENE_AREA_PREVIEW.strokeColor,
      width: SCENE_AREA_PREVIEW.strokePixels / zoom,
      alpha: SCENE_AREA_PREVIEW.strokeAlpha,
    });
    layer.addChild(shape);

    if (preview.guide.length >= 2) {
      const guide = new Graphics();
      guide.moveTo(preview.guide[0][0], preview.guide[0][1]);
      for (const point of preview.guide.slice(1)) {
        guide.lineTo(point[0], point[1]);
      }
      guide.stroke({
        color: SCENE_AREA_PREVIEW.guideColor,
        width: SCENE_AREA_PREVIEW.guidePixels / zoom,
        alpha: SCENE_AREA_PREVIEW.guideAlpha,
      });
      layer.addChild(guide);
    }

    const targetLayer = this.areaTargetFieldLayers.get(preview.boardId);
    if (targetLayer === undefined) {
      return;
    }
    for (const target of preview.targets) {
      const radius = target.radius + SCENE_AREA_PREVIEW.targetOffsetPixels / zoom;
      const glow = new Graphics();
      glow.circle(target.x, target.y, radius);
      glow.stroke({
        color: SCENE_AREA_PREVIEW.targetGlowColor,
        width: (SCENE_AREA_PREVIEW.targetPixels + SCENE_AREA_PREVIEW.targetGlowPixels) / zoom,
        alpha: SCENE_AREA_PREVIEW.targetGlowAlpha,
      });
      targetLayer.addChild(glow);
      const ring = new Graphics();
      ring.circle(target.x, target.y, radius);
      ring.stroke({
        color: SCENE_AREA_PREVIEW.targetColor,
        width: SCENE_AREA_PREVIEW.targetPixels / zoom,
        alpha: SCENE_AREA_PREVIEW.targetAlpha,
      });
      targetLayer.addChild(ring);
    }
  }

  /**
   * Меш одной полосы ковра.
   *
   * Шейдер общий: юниформы следа одинаковы для всех полос, а геометрия у
   * каждой своя. Так ковёр остаётся несколькими draw call, но сортируется
   * по `y` вместе с высокими пучками и акторами.
   */
  private carpetMesh(tufts: readonly SceneGrassTuft[]): Mesh<Geometry, Shader> | null {
    if (tufts.length === 0) {
      return null;
    }

    const atlas = this.grassTextures.atlasTexture();
    if (atlas === null) {
      return null;
    }

    const mesh = this.grassMesh.build(tufts, this.grassTextures.frameRects());
    if (mesh === null) {
      return null;
    }

    const geometry = new Geometry({
      attributes: {
        aPosition: { buffer: mesh.positions, format: 'float32x2' },
        aUV: { buffer: mesh.uvs, format: 'float32x2' },
        aTint: { buffer: mesh.tints, format: 'float32x4' },
        aOrigin: { buffer: mesh.origins, format: 'float32x2' },
      },
      indexBuffer: mesh.indices,
    });
    if (this.carpet === null) {
      this.carpet = this.grassShader.create(atlas);
      this.applyTrail();
    }

    return new Mesh({ geometry, shader: this.carpet.shader });
  }

  /** Передаёт след движения в шейдер ковра; без меша и модели — no-op. */
  private applyTrail(): void {
    if (this.carpet === null || this.model === null) {
      return;
    }

    this.carpet.apply(this.grassTrail.pack(this.model.resolution));
  }

  /**
   * Графика элемента с учётом точечных маркеров.
   *
   * Точка рисуется фиксированным радиусом в координатах поля, а в экранных
   * пикселях её держит масштаб узла: при зуме меняется только он, а не
   * геометрия. Так метки спавна не перерисовываются вместе со сценой.
   */
  private paintElementNode(element: SceneElement): Graphics {
    const graphics = this.painter.paintElement(element, SCENE_DRAW_ZOOM);
    if (element.shape.type !== 'point') {
      return graphics;
    }

    const x = element.shape.x;
    const y = element.shape.y;
    graphics.pivot.set(x, y);
    graphics.position.set(x, y);
    const scale = this.fieldScale;
    this.pointNodes.set(graphics, scale);
    graphics.scale.set(1 / Math.max(0.0001, (this.viewport?.zoom ?? 1) * scale));

    return graphics;
  }

  /** Группа декора: тень, спрайт и погружение — один ребёнок слоя. */
  private decorGroup(
    element: SceneElement,
    waterElements: SceneElement[],
    dryElements: SceneElement[],
    resolution: number,
  ): Container | null {
    const group = new Container();
    const painted = this.decor.paint(group, element, resolution);
    if (painted === null) {
      group.addChild(this.paintElementNode(element));
    } else {
      this.paintSubmersion(group, element, painted, waterElements, dryElements, resolution);
    }

    return group;
  }

  /**
   * Акторы видимых этажей поверх статики и тактической сетки.
   *
   * Слой `tokens` идёт после `gridTop`, поэтому фигуры не скрываются линиями
   * и травой; внутри слоя сохраняется сортировка по `y`. Актор принадлежит
   * полю (`boardId`) и живёт в координатах этого поля. Акторы невидимых
   * этажей не рисуются.
   */
  private paintActors(): void {
    if (this.model === null) {
      return;
    }

    const resolution = this.model.resolution;
    const viewZoom = this.viewport?.zoom ?? 1;
    const ids = new Set(this.actors.map((actor) => actor.id));
    for (const [id, painted] of this.actorNodes) {
      if (!ids.has(id)) {
        painted.node.destroy({ children: true });
        this.actorNodes.delete(id);
        this.occlusionByActor.delete(id);
        this.propY.delete(painted.node);
      }
    }

    for (const actor of this.actors) {
      const field = this.fieldOf(actor.boardId ?? this.model.activeBoardId);
      const boardId = actor.boardId ?? this.model.activeBoardId;
      const layer = this.tokenFieldLayers.get(boardId) ?? field?.layers.decor;
      if (field === null || layer === undefined) {
        continue;
      }

      const painted = this.actorNodes.get(actor.id);
      if (painted === undefined) {
        const created = this.actorService.paint(actor, resolution, viewZoom * field.scale, this.dpr);
        this.syncActorAura(created, actor);
        this.applyActorOcclusion(created, actor, boardId);
        layer.addChild(created.node);
        this.actorNodes.set(actor.id, created);
        this.placeActor(created.node, this.actorSortY(actor), layer);
        continue;
      }

      if (painted.node.parent !== layer) {
        layer.addChild(painted.node);
      }

      this.actorService.update(painted, actor, viewZoom * field.scale, this.dpr);
      this.syncActorAura(painted, actor);
      this.applyActorOcclusion(painted, actor, boardId);
      this.placeActor(painted.node, this.actorSortY(actor), layer);
    }
  }

  /**
   * Применяет окклюзию после обновления актора.
   *
   * Пересчёт идёт только при смене ключа: точка, уровень, поле и видимость
   * крыш. Зум и наведение ключ не меняют, поэтому перебор элементов сцены на
   * каждое движение мыши и колеса не повторяется.
   */
  private applyActorOcclusion(painted: SceneActorPaint, actor: SceneActor, boardId: number): void {
    const key = `${boardId}|${actor.x}|${actor.y}|${actor.level ?? 0}|${this.roofsHidden ? 1 : 0}`;
    const cached = this.occlusionByActor.get(actor.id);
    if (cached !== undefined && cached.key === key) {
      painted.node.visible = !cached.occluded;

      return;
    }

    const occluded = this.isActorOccluded(actor, boardId);
    this.occlusionByActor.set(actor.id, { key, occluded });
    painted.node.visible = !occluded;
  }

  /**
   * Закрыт ли актор плитой этажа или показанной крышей.
   *
   * Своя плита этажа не закрывает, но показанная проходимая крыша скрывает
   * любую поверхность ниже её — пол, стол, колодец. Чужой этаж закрывает,
   * если точка не видна сквозь вырез-колодец; скрытая крыша скрывает только
   * стоящих именно на ней.
   */
  private isActorOccluded(actor: SceneActor, boardId: number): boolean {
    if (this.model === null) return true;
    const level = actor.level ?? 0;
    if (this.roofsHidden && level > 0 && this.isOnHiddenRoof(actor, boardId)) return true;
    if (!this.roofsHidden) {
      const roof = this.roofElevationAt(actor, boardId);
      const surface = this.surfaceElevationOf(actor, boardId);
      // Показанная крыша закрывает все поверхности ниже её, включая стол и
      // лестницу. Отметки могут совпадать (марш под крышей), поэтому смотрим,
      // что поверхность — именно крыша, а не просто той же высоты.
      if (roof !== null && surface !== null && surface <= roof) {
        const onRoof = surfaceIsRoofAt(
          this.model.elements,
          boardId,
          [actor.x, actor.y],
          surface,
          this.model.resolution,
        );
        if (!onRoof) return true;
      }
    }
    if (boardId === this.model.activeBoardId) return false;

    const field = this.fieldOf(boardId);
    if (field === null) return true;

    const transform = sceneFloorPlanService.transform(this.model, boardId);
    const world = sceneFloorPlanService.toRoot(transform, [actor.x, actor.y]);
    const visible = sceneFloorPlanService.targetAt(this.model, world, this.slabCutaway);

    return visible !== null && visible.boardId !== boardId;
  }

  /**
   * Стоит ли фигура именно на скрытой крыше.
   *
   * `level > 0` бывает и у стола, и у лестницы. Крыша чужого поля накрывает
   * лестницу в мировых координатах и имеет ту же отметку, поэтому смотрим только
   * поверхности своего поля.
   */
  private isOnHiddenRoof(actor: SceneActor, boardId: number): boolean {
    const model = this.model;
    if (model === null || (actor.level ?? 0) <= 0) return false;
    const surface = this.surfaceElevationOf(actor, boardId);
    if (surface === null) return false;

    return surfaceIsRoofAt(model.elements, boardId, [actor.x, actor.y], surface, model.resolution);
  }

  /** Отметка показанной проходимой крыши над фигурой; null — крыши нет. */
  private roofElevationAt(actor: SceneActor, boardId: number): number | null {
    const model = this.model;
    if (model === null) return null;
    const transform = sceneFloorPlanService.transform(model, boardId);
    const world = sceneFloorPlanService.toRoot(transform, [actor.x, actor.y]);
    let best: number | null = null;

    for (const element of model.elements) {
      if (!isWalkableRoof(element)) continue;
      const roofTransform = sceneFloorPlanService.transform(model, element.boardId);
      const local = sceneFloorPlanService.toLocal(roofTransform, world);
      if (!sceneGeometryService.contains(element.shape, local, 0, sceneRotation(element))) continue;
      const elevation = sceneSurfaceElevation(element);
      best = best === null ? elevation : Math.max(best, elevation);
    }

    return best;
  }

  /** Отметка поверхности, на которой стоит фигура; null — уровня нет. */
  private surfaceElevationOf(actor: SceneActor, boardId: number): number | null {
    const model = this.model;
    if (model === null) return null;
    const point: ScenePoint = [actor.x, actor.y];
    const own = model.elements.filter((element) => element.boardId === boardId);
    let ground = 0;
    for (const element of own) {
      if (
        element.kind !== 'terrain' ||
        !sceneGeometryService.contains(element.shape, point, 1, sceneRotation(element))
      ) {
        continue;
      }
      ground = Math.max(ground, sceneSurfaceElevation(element));
    }

    const elevations = new Set<number>();
    for (const element of own) {
      const spec = sceneSurfaceSpecOf(element, own, model.resolution);
      if (!spec.walkable || !sceneGeometryService.contains(element.shape, point, 1, sceneRotation(element))) continue;
      if (spec.elevation > ground) elevations.add(spec.elevation);
    }
    const levels = [ground, ...[...elevations].sort((left, right) => left - right)];

    return levels[actor.level ?? 0] ?? null;
  }

  /** Этаж по id поля; null — поле не видно. */
  private fieldOf(boardId: number): SceneFieldRender | null {
    return this.fields.find((field) => field.boardId === boardId) ?? null;
  }

  /**
   * Ключ Y-сортировки актора.
   *
   * Низ footprint, а не точка под ногами: трава, попавшая под круг актора,
   * должна уйти за него, а не расти из середины силуэта.
   */
  private actorSortY(actor: SceneActor): number {
    return actor.y + actor.radius;
  }

  /**
   * Ставит актора на его `y` среди статичных детей слоя.
   *
   * Дети слоя отсортированы по `y` при сборке, поэтому позиция ищется двоичным
   * поиском. Линейный проход по лесу из десятков тысяч спрайтов на каждого
   * актора каждый кадр — это уже узкое место, даже без перерисовки.
   */
  private placeActor(node: Container, y: number, layer: Container): void {
    const children = layer.children;
    let low = 0;
    let high = children.length;
    while (low < high) {
      const middle = (low + high) >> 1;
      if ((this.propY.get(children[middle]) ?? 0) <= y) {
        low = middle + 1;
      } else {
        high = middle;
      }
    }

    const current = children.indexOf(node);
    // Узел ещё стоит в списке со старым `y`: после его снятия позиция сдвигается.
    const index = current >= 0 && current < low ? low - 1 : low;
    if (current !== index) {
      layer.setChildIndex(node, index);
    }

    this.propY.set(node, y);
  }

  private isEdit(): boolean {
    return this.model?.mode === 'edit';
  }

  /** Продление открытых концов реки, упёршейся в край поля. */
  private openEndPads(element: SceneElement, resolution: number): readonly [number, number] {
    return sceneGeometryService.openEndPads(element.shape, this.boardBounds, resolution);
  }

  private clearAll(): void {
    this.carpet = null;
    this.auraSheet = null;
    this.auraLoading = false;
    this.propY.clear();
    this.actorNodes.clear();
    this.occlusionByActor.clear();
    this.pointNodes.clear();
    this.draftGraphics = null;
    this.hoverGraphics = null;
    this.releaseFogSprites();
    this.releaseGameFogSprites();
    this.costPaints.clear();
    for (const field of this.fields) {
      field.group.removeFromParent();
      field.group.destroy({ children: true, texture: false, textureSource: false });
    }
    for (const layer of [
      this.zoneLayer,
      this.gridTopLayer,
      this.tokenLayer,
      this.areaTargetLayer,
      this.waypointLayer,
      this.hintLayer,
    ]) {
      if (layer === null) continue;
      for (const child of layer.removeChildren()) {
        child.destroy({ children: true, texture: false, textureSource: false });
      }
    }
    this.zoneFieldLayers.clear();
    this.tokenFieldLayers.clear();
    this.areaTargetFieldLayers.clear();
    this.waypointFieldLayers.clear();
    this.hintFieldLayers.clear();

    this.fields = [];
    this.activeField = null;
    this.floorPlan = null;
    this.layers = {};
    this.fieldScale = 1;
    this.waterNodes = [];
    this.waterlineNodes = [];
    this.fireNodes = [];
    this.fxNodes.length = 0;
    this.fxReactions.length = 0;
  }

  private clearLayer(name: SceneLayerName): void {
    const layer = this.layers[name];
    if (layer === undefined) {
      return;
    }

    layer.mask = null;
    const children = layer.removeChildren();
    for (const child of children) {
      child.destroy({ children: true, texture: false, textureSource: false });
    }

    if (name === 'gizmos') {
      this.draftGraphics = null;
      this.hoverGraphics = null;
    }

    if (name === 'terrain' || name === 'waterBody' || name === 'waterPlane') {
      this.waterNodes = [];
    }

    if (name === 'decor' || name === 'underwater') {
      this.waterlineNodes = [];
    }
  }

  /**
   * Обрезает содержимое поля по его границам; gizmos остаются снаружи.
   *
   * Вырезы — настоящие дыры в плите: маска поля минус контуры проёмов. Сквозь
   * них виден этаж ниже, а не заливка поверх пола.
   *
   * @param board Поле.
   * @param holes Прямоугольники вырезов в координатах поля.
   */
  private applyContentClip(
    board: SceneBoard,
    holes: readonly SceneBounds[] = [],
    cut: SceneBounds | null = null,
  ): void {
    const names: SceneLayerName[] = [
      'backdrop',
      'terrain',
      'waterBody',
      'underwater',
      'waterPlane',
      'islands',
      'supports',
      'obstacles',
      'openings',
      'ground',
      'deckRoofs',
      'decor',
      'roofs',
      'overlay',
      'fog',
      'route',
    ];
    const roofHoles = this.roofHoles(board.id);
    for (const name of names) {
      const layer = this.layers[name];
      if (layer === undefined) {
        continue;
      }

      const mask = new Graphics();
      mask.rect(0, 0, board.boundWidth, board.boundHeight).fill({ color: 0xffffff });
      // Подложка корня тоже режется: иначе тёмная заливка закрыла бы подвал,
      // видимый сквозь пятно в земле.
      if (name === 'terrain' || name === 'backdrop') {
        for (const hole of holes) {
          mask.rect(hole.x, hole.y, hole.width, hole.height).cut();
        }
      }

      // Марш, который выходит на проходимую крышу, прорезает её настил: видно,
      // куда спускаться, а не глухую заливку поверх ступеней.
      if (name === 'deckRoofs') {
        for (const hole of roofHoles) {
          mask.poly(hole.polygon.flat()).cut();
        }
      }

      // Стены и потолок этажа под плитой срезаны её пятном: сквозь
      // полупрозрачный пол виден план, а не стены первого этажа.
      if (cut !== null && (name === 'obstacles' || name === 'roofs' || name === 'deckRoofs')) {
        mask.rect(cut.x, cut.y, cut.width, cut.height).cut();
      }

      layer.addChild(mask);
      layer.mask = mask;
    }
  }

  /**
   * Текстуры всех видимых этажей.
   *
   * @param model Модель рендера.
   * @param floors Видимые этажи.
   *
   * @returns Id текстур.
   */
  private textureIds(model: SceneRenderModel, floors: readonly SceneFloor[]): string[] {
    const publicIds = new Set<string>();
    for (const floor of floors) {
      const board = floor.board;
      if (board.baseFile !== null) {
        publicIds.add(board.baseFile.publicId);
      }

      for (const element of model.elements) {
        if (element.boardId === board.id && element.asset !== null) {
          publicIds.add(element.asset.publicId);
        }
      }
    }

    return [...publicIds];
  }

  private drawBackdrop(board: SceneBoard): void {
    const layer = this.layers.backdrop;
    if (layer === undefined) {
      return;
    }

    const texture = this.textures.get(board.baseFile?.publicId ?? null);
    if (texture !== null) {
      const sprite = new Sprite(texture);
      sprite.width = board.boundWidth;
      sprite.height = board.boundHeight;
      sprite.position.set(0, 0);
      layer.addChild(sprite);

      return;
    }

    const graphics = new Graphics();
    const tile = Math.max(1, Math.floor(Math.min(board.boundWidth, board.boundHeight) / 12));
    for (let row = 0, y = 0; y < board.boundHeight; row += 1, y += tile) {
      for (let column = 0, x = 0; x < board.boundWidth; column += 1, x += tile) {
        if ((row + column) % 2 !== 0) {
          continue;
        }

        graphics.rect(x, y, Math.min(tile, board.boundWidth - x), Math.min(tile, board.boundHeight - y));
        graphics.fill({ color: 0x64748b, alpha: 0.07 });
      }
    }

    graphics
      .rect(0, 0, board.boundWidth, board.boundHeight)
      .fill({ color: 0x1f2937, alpha: 0.05 })
      .stroke({ color: 0x94a3b8, width: 2 / SCENE_DRAW_ZOOM, alpha: 0.5 });
    layer.addChild(graphics);
  }

  private drawGrid(board: SceneBoard): void {
    if (board.gridStep <= 0) {
      return;
    }

    const layer = this.layers.grid;
    if (layer === undefined) {
      return;
    }

    this.paintGrid(layer, board, 1, 0x94a3b8);
  }

  /** Зоны рисуются вне тонировки мира, чтобы цвет палитры совпадал с экраном. */
  private drawZones(board: SceneBoard): void {
    const layer = this.zoneFieldLayers.get(board.id);
    if (layer === undefined) {
      return;
    }

    for (const element of this.model?.elements ?? []) {
      if (element.boardId !== board.id || element.kind !== 'deploy_zone') continue;
      layer.addChild(this.painter.paintElement(element, SCENE_DRAW_ZOOM));
    }
  }

  /** Тактическая сетка: поверх всех этажей, но под фигурами. */
  private drawTopGrid(board: SceneBoard): void {
    if (board.gridStep <= 0 || this.gridTopLayer === null || this.activeField === null) {
      return;
    }

    const overlay = new Container();
    overlay.position.set(this.activeField.group.position.x, this.activeField.group.position.y);
    overlay.scale.set(this.activeField.group.scale.x, this.activeField.group.scale.y);
    this.paintGrid(overlay, board, 1.2, 0xf8fafc);
    this.gridTopLayer.addChild(overlay);
  }

  /** Сетка поверх террейна: под непрозрачным материалом нижняя сетка не видна. */
  private drawGridOverlay(board: SceneBoard): void {
    if (board.gridStep <= 0) {
      return;
    }

    const layer = this.layers.terrain;
    if (layer === undefined) {
      return;
    }

    this.paintGrid(layer, board, 0.55, 0x0f172a);
  }

  private paintGrid(layer: Container, board: SceneBoard, alphaFactor: number, color: number): void {
    const zoom = SCENE_DRAW_ZOOM;
    const minor = board.gridStep;
    const major = minor * 2;
    const minorVisible = minor * zoom >= 4;
    const majorVisible = major * zoom >= 8;
    if (!minorVisible && !majorVisible) {
      return;
    }

    if (minorVisible) {
      const graphics = new Graphics();
      for (let x = 0; x <= board.boundWidth; x += minor) {
        graphics.moveTo(x, 0).lineTo(x, board.boundHeight);
      }

      for (let y = 0; y <= board.boundHeight; y += minor) {
        graphics.moveTo(0, y).lineTo(board.boundWidth, y);
      }

      graphics.stroke({ color, width: 1 / zoom, alpha: 0.14 * alphaFactor });
      layer.addChild(graphics);
    }

    if (majorVisible) {
      const graphics = new Graphics();
      for (let x = 0; x <= board.boundWidth; x += major) {
        graphics.moveTo(x, 0).lineTo(x, board.boundHeight);
      }

      for (let y = 0; y <= board.boundHeight; y += major) {
        graphics.moveTo(0, y).lineTo(board.boundWidth, y);
      }

      graphics.stroke({ color, width: 1.4 / zoom, alpha: 0.24 * alphaFactor });
      layer.addChild(graphics);
    }
  }

  private drawEnclosures(board: SceneBoard): void {
    if (this.model === null) {
      return;
    }

    const layer = this.layers.supports;
    if (layer === undefined) {
      return;
    }

    for (const enclosure of this.model.enclosures) {
      if (enclosure.parentBoardId !== board.id) {
        continue;
      }

      const graphics = new Graphics();
      this.painter.paint(
        graphics,
        enclosure.footprint,
        undefined,
        { color: 0x0ea5e9, width: 2 / SCENE_DRAW_ZOOM, alpha: 0.75 },
        SCENE_DRAW_ZOOM,
      );
      layer.addChild(graphics);
    }
  }

  /** Террейн: кромка, поверхность или вода. */
  private drawTerrain(
    element: SceneElement,
    layer: Container | undefined = this.layers.terrain,
    options: { shore?: boolean; spill?: boolean } = {},
  ): void {
    if (layer === undefined) {
      return;
    }

    const zoom = SCENE_DRAW_ZOOM;
    const resolution = this.model?.resolution ?? 64;
    const endPads = this.openEndPads(element, resolution);
    // У шейдерной воды мокрый берег и кромка считаются в шейдере тела:
    // гладкая полоса paintWaterBank дала бы вторую параллельную линию.
    const shaderWater = element.props.kind === 'water' && isShaderWater(element);
    if (options.shore ?? true) {
      this.terrain.paintShore(layer, element, resolution, zoom, endPads, !shaderWater);
    }
    if (element.props.kind === 'water') {
      // Откос рисуется под телом воды: видимой остаётся только полоса снаружи
      // уреза. Шейдерная вода тоже получает откос — он лежит на берегу, а не
      // на поверхности, и не спорит с мокрым краем шейдера.
      this.terrain.paintBankSlope(layer, element, resolution, zoom, sceneWaterDepth(element), endPads);
      if (!shaderWater) {
        this.terrain.paintWaterBank(layer, element, resolution, zoom, endPads);
      }
      // Тело воды на шейдере рисует дно само: иначе галька легла бы дважды.
      if (!shaderWater) {
        this.terrain.paintWaterBed(layer, element, resolution, zoom);
      }
      // Толща уходит в отдельный слой: затопленная часть декора должна
      // оказаться между ней и плёнкой, иначе вода не накроет низ предмета.
      this.drawWaterBody(this.layers.waterBody ?? layer, element, resolution, zoom, endPads);

      return;
    }

    if (element.asset !== null) {
      const sprite = this.terrainSprite(element, layer);
      if (sprite !== null) {
        layer.addChild(sprite);

        return;
      }
    }

    this.terrain.paintSurface(layer, element, resolution, zoom, options.spill ?? true);
  }

  /** Толща воды: градиент глубины и каустика под актёрами. */
  private drawWaterBody(
    layer: Container,
    element: SceneElement,
    resolution: number,
    zoom: number,
    endPads: readonly [number, number],
  ): void {
    const node = this.water.paintBody(layer, element, resolution, zoom, endPads);
    if (node === null) {
      return;
    }

    this.waterNodes.push({ elementId: element.id, node });
    node.update(this.waterElapsed);
  }

  /** Плоскость воды: рябь и блики; под декором и актёрами. */
  private drawWaterPlane(element: SceneElement, resolution: number, zoom: number): void {
    const layer = this.layers.waterPlane;
    if (layer === undefined) {
      return;
    }

    const endPads = this.openEndPads(element, resolution);
    const node = this.water.paintPlane(layer, element, resolution, zoom, endPads);
    if (node === null) {
      return;
    }

    this.waterNodes.push({ elementId: element.id, node });
    node.update(this.waterElapsed);
  }

  /**
   * Урез воды: пена и линия уреза.
   *
   * Живёт в плоскости воды, под декором: урез лежит на земле, поэтому дерево на
   * берегу его перекрывает, а не просвечивает сквозь пену.
   */
  private drawWaterFoam(element: SceneElement, resolution: number, zoom: number): void {
    const layer = this.layers.waterPlane;
    if (layer === undefined) {
      return;
    }

    // У шейдерной воды пена считается в шейдере поверхности: старая полоса
    // нарисовала бы вторую, текстурную «мочалку» поверх.
    if (isShaderWater(element)) {
      return;
    }

    const endPads = this.openEndPads(element, resolution);
    const node = this.water.paintFoam(layer, element, resolution, zoom, endPads);
    if (node === null) {
      return;
    }

    this.waterNodes.push({ elementId: element.id, node });
    node.update(this.waterElapsed);
  }

  /** Настил, который рисуется в слое `ground`: мост, съезд, лестница. */
  private isGroundDeck(element: SceneElement): boolean {
    return (
      element.kind === 'support' &&
      (element.props.kind === 'bridge' || element.props.kind === 'ramp' || element.props.kind === 'stairs')
    );
  }

  /** Проём в полу: площадка перехода или лестничный колодец. */
  private isFloorOpening(element: SceneElement): boolean {
    return element.kind === 'opening' && element.shape.type === 'rect';
  }

  /** Проёмы в полу ложатся поверх настилов: площадка не должна тонуть в ступенях. */
  private drawFloorOpenings(boardId: number, layer: Container | undefined): void {
    if (layer === undefined || this.model === null) {
      return;
    }

    for (const element of this.model.elements) {
      // Колодец в разрезанной плите не закрашивается: дыра настоящая, и
      // заливка «шахты» закрыла бы то, что видно сквозь неё.
      if (this.isSlabHole(element, boardId)) {
        continue;
      }

      // Площадка перехода в предпросмотре не рисуется: её подсвечивает
      // наведение, а постоянная рамка спорила со ступенями марша.
      if (element.targetBoardId !== null && !this.isEdit()) {
        continue;
      }

      if (element.boardId === boardId && this.isFloorOpening(element)) {
        layer.addChild(this.paintElementNode(element));
      }
    }
  }

  /**
   * Колодец, который уже вырезан в плите.
   *
   * @param element Проём.
   * @param boardId Поле.
   *
   * @returns true — проём вырезан маской, заливка не нужна.
   */
  private isSlabHole(element: SceneElement, boardId: number): boolean {
    return (
      boardId === this.planSlabBoardId() &&
      element.boardId === boardId &&
      element.targetBoardId === null &&
      element.props.kind === 'stairs'
    );
  }

  private drawElement(element: SceneElement, walls: readonly SceneElement[]): void {
    const layerName = this.layerFor(element);
    const layer = this.layers[layerName];
    if (layer === undefined) {
      return;
    }

    const sized = this.openingInWall(element, walls);
    // Мебель рисуется процедурно по подтипу; остальные препятствия — как
    // раньше, фигурой с заливкой и обводкой.
    const furniture = element.kind === 'obstacle' ? this.furniture.paint(sized) : null;
    if (furniture !== null) {
      for (const child of furniture.children) {
        if (child instanceof SceneFireFlame) {
          this.fireNodes.push(child);
        }
      }
    }
    layer.addChild(furniture ?? this.paintElementNode(sized));
  }

  /**
   * Проём — в толщине своей стены.
   *
   * Проём, поставленный пресетом, несёт толщину по умолчанию, а стена могла
   * стать тоньше: окно рисовалось вдвое шире стены и читалось второй стеной.
   * Данные не меняем — только рисунок: толщина берётся у стены, на осевой
   * которой лежат оба конца проёма.
   *
   * @param element Элемент поля.
   * @param walls Стены поля.
   *
   * @returns Элемент с толщиной стены.
   */
  private openingInWall(element: SceneElement, walls: readonly SceneElement[]): SceneElement {
    if (element.kind !== 'opening' || element.shape.type !== 'wall' || element.shape.points.length < 2) {
      return element;
    }

    const points = element.shape.points;
    const start = points[0];
    const end = points[points.length - 1];
    for (const wall of walls) {
      if (wall.shape.type !== 'wall') {
        continue;
      }

      if (!sceneGeometryService.contains(wall.shape, start, 1) || !sceneGeometryService.contains(wall.shape, end, 1)) {
        continue;
      }

      // Материал нужен окну: подоконник берёт тон стены, которую режет проём.
      // Это копия для рисунка, в данных проёма поле не сохраняется.
      const material = wall.props.material;
      const props = material === undefined ? element.props : { ...element.props, material };

      if (Math.abs(wall.shape.width - element.shape.width) < 0.5) {
        return props === element.props ? element : { ...element, props };
      }

      return { ...element, props, shape: { ...element.shape, width: wall.shape.width } };
    }

    return element;
  }

  /**
   * Пороги: пол продолжается под дверью.
   *
   * Пол элемента террейна заканчивается на осевой стены, а проём занимает
   * полную её толщину: в двери оставалась полоса чужого грунта, и пол под
   * входом выглядел вырезанным. Порог — тот же материал, что у пола рядом,
   * поэтому проём читается продолжением пола, а не дырой.
   *
   * @param elements Элементы поля.
   * @param openings Проёмы поля.
   */
  private drawThresholds(
    elements: readonly SceneElement[],
    walls: readonly SceneElement[],
    openings: readonly SceneElement[],
  ): void {
    const layer = this.layers.terrain;
    if (layer === undefined) {
      return;
    }

    const floors = elements.filter(
      (element) => element.kind === 'terrain' && THRESHOLD_RANK[element.props.kind ?? ''] !== undefined,
    );
    if (floors.length === 0) {
      return;
    }

    const resolution = this.model?.resolution ?? 64;
    const zoom = SCENE_DRAW_ZOOM;
    for (const opening of openings) {
      if (opening.shape.type !== 'wall' || opening.shape.points.length < 2) {
        continue;
      }

      if (opening.props.kind !== 'door' && opening.props.kind !== 'gate') {
        continue;
      }

      const sized = this.openingInWall(opening, walls);
      if (sized.shape.type !== 'wall') {
        continue;
      }

      const floor = this.thresholdFloor(floors, sized);
      if (floor === null) {
        continue;
      }

      const points = sized.shape.points;
      const start = points[0];
      const end = points[points.length - 1];
      const dx = end[0] - start[0];
      const dy = end[1] - start[1];
      const length = Math.hypot(dx, dy);
      if (length < 1) {
        continue;
      }

      const half = Math.max(1, sized.shape.width) / 2;
      const normalX = (-dy / length) * half;
      const normalY = (dx / length) * half;
      const band: ScenePoint[] = [
        [start[0] + normalX, start[1] + normalY],
        [end[0] + normalX, end[1] + normalY],
        [end[0] - normalX, end[1] - normalY],
        [start[0] - normalX, start[1] - normalY],
      ];
      this.terrain.paintSurface(
        layer,
        {
          id: opening.id,
          boardId: opening.boardId,
          kind: 'terrain',
          shape: { type: 'polygon', points: band },
          props: { kind: floor.props.kind },
          sortOrder: opening.sortOrder,
          targetBoardId: null,
          asset: null,
        },
        resolution,
        zoom,
        false,
      );
    }
  }

  /** Пол у проёма: ближайший подходящий террейн с той или другой стороны. */
  private thresholdFloor(floors: readonly SceneElement[], opening: SceneElement): SceneElement | null {
    if (opening.shape.type !== 'wall' || opening.shape.points.length < 2) {
      return null;
    }

    const points = opening.shape.points;
    const start = points[0];
    const end = points[points.length - 1];
    const dx = end[0] - start[0];
    const dy = end[1] - start[1];
    const length = Math.hypot(dx, dy);
    if (length < 1) {
      return null;
    }

    const half = Math.max(1, opening.shape.width) / 2;
    const normalX = -dy / length;
    const normalY = dx / length;
    const middle: ScenePoint = [(start[0] + end[0]) / 2, (start[1] + end[1]) / 2];
    let best: { floor: SceneElement; rank: number } | null = null;
    for (const side of [1, -1]) {
      const probe: ScenePoint = [middle[0] + normalX * side * (half + 2), middle[1] + normalY * side * (half + 2)];
      for (const floor of floors) {
        if (!sceneGeometryService.contains(floor.shape, probe, 0, 0)) {
          continue;
        }

        const rank = THRESHOLD_RANK[floor.props.kind ?? ''] ?? 9;
        if (best === null || rank < best.rank) {
          best = { floor, rank };
        }
      }
    }

    return best === null ? null : best.floor;
  }

  /**
   * Стены одной сетью.
   *
   * Стены рисуются силуэтом: полосы соседних лент объединяются булевой
   * геометрией, поэтому нахлёст и Т-стык не видны, а в углу одна заливка.
   * Порядок — тень, заливка, обводка: тень уходит под стену, обводка ложится
   * поверх силуэта и обводит и внешний край, и край со стороны комнаты.
   *
   * @param walls Стены поля.
   * @param openings Проёмы поля: они режут стены на полосы.
   */
  private drawWalls(walls: readonly SceneElement[], openings: readonly SceneElement[]): void {
    const layer = this.layers.obstacles;
    if (layer === undefined || walls.length === 0) {
      return;
    }

    const layout = sceneWallService.layout(walls, openings);
    if (layout.bands.length === 0) {
      return;
    }

    const resolution = this.model?.resolution ?? 64;
    const zoom = SCENE_DRAW_ZOOM;
    const thickness = layout.outlines.reduce((max, outline) => Math.max(max, outline.thickness), 1);
    const shift = this.wallShadowDirection(thickness);
    for (const pass of SCENE_WALL_MATERIAL.shadow.layers) {
      const offset: ScenePoint = [shift[0] * pass.shift, shift[1] * pass.shift];
      layer.addChild(this.painter.paintWallShadow(sceneWallService.shadow(layout.area, offset), pass.alpha));
    }

    layer.addChild(this.painter.paintWallTop(layout.bands, resolution, zoom));
    layer.addChild(this.painter.paintWallOutline(layout.outlines, zoom));
  }

  /**
   * Сдвиг тени на толщину стены.
   *
   * Свет общий для сцены (`SCENE_WALL_MATERIAL.light`), тень падает в
   * противоположную ему сторону. Длина — в долях толщины: у толстой стены
   * тень должна быть дальше.
   */
  private wallShadowDirection(thickness: number): ScenePoint {
    const [lightX, lightY] = SCENE_WALL_MATERIAL.light;
    const length = Math.hypot(lightX, lightY) || 1;

    return [(-lightX / length) * thickness, (-lightY / length) * thickness];
  }

  /**
   * Погружение объекта в воду.
   *
   * Спрайт делится по линии воды. Верхняя часть остаётся в слое декора,
   * нижняя уходит в слой `underwater` — под плёнку с бликами и волнами — и
   * тонируется цветом толщи. Раньше тонированная копия лежала поверх
   * оригинала в том же слое: непрозрачный спрайт перекрывал её, и камень
   * выглядел парящим над водой.
   *
   * Глубина берётся не в одной точке-якоре, а сеткой по нижней части силуэта:
   * у воды якорь часто оказывается на берегу, а часть объекта уже над водой.
   */
  private paintSubmersion(
    layer: Container,
    element: SceneElement,
    painted: SceneDecorPaint,
    waterElements: SceneElement[],
    dryElements: SceneElement[],
    resolution: number,
  ): void {
    if (element.shape.type !== 'point') {
      return;
    }

    const anchor = element.shape;
    const point: ScenePoint = [anchor.x, anchor.y];
    // Остров лежит поверх воды: дерево на нём стоит на суше, хотя формально
    // попадает внутрь контура озера.
    if (dryElements.some((dry) => sceneGeometryService.contains(dry.shape, point, 0, sceneRotation(dry)))) {
      return;
    }

    const measured = this.submersionDepth(anchor, painted, waterElements, resolution);
    if (measured.depth < Math.max(1, resolution * 0.015) || measured.coverage < 0.15) {
      return;
    }

    // Доля погружения: на мели низ уходит под воду заметной полосой, в
    // глубокой воде — почти половина видимой высоты. Так камень стоит на дне,
    // а не парит над плёнкой.
    const depthShare = Math.min(1, measured.depth / Math.max(1, painted.height * 0.35));
    const share = 0.12 + 0.38 * Math.min(measured.coverage, depthShare);
    const submerged = Math.min(painted.height * 0.55, Math.max(painted.height * 0.12, painted.height * share));
    const waterline = anchor.y - submerged;
    // Кромка у воды не режется: спрайт гаснет полосой `soft` к линии воды и
    // ниже её не рисуется вовсе. Волна намеренно маленькая — крупный изгиб и
    // два языка; высокая волна выгрызала в камне заметный тёмный клин.
    const soft = Math.max(2, Math.min(painted.height * 0.14, resolution * 0.2));
    const amplitude = Math.max(1, Math.min(painted.height * 0.07, resolution * 0.12));
    const left = anchor.x - painted.width * 2;
    const width = painted.width * 4;
    const lineAt = (x: number): number => {
      const step = ((x - left) / Math.max(1, width)) * 24;

      return (
        waterline +
        Math.sin(step * 0.45 + element.id * 0.6) * amplitude * 0.7 +
        Math.sin(step * 1.3 + element.id * 1.1) * amplitude * 0.35 +
        Math.sin(step * 2.7 + element.id * 1.7) * amplitude * 0.15
      );
    };

    const maskOptions = {
      left,
      top: anchor.y - painted.height * 3,
      width,
      height: painted.height * 3.5,
      soft,
      lineAt,
      seed: element.id,
    };
    const dryMask = this.decor.waterlineMask(maskOptions);
    layer.addChild(dryMask);
    painted.sprite.mask = dryMask;
    // Тень под камнем осталась бы висеть на воде: камень стоит в воде, а не на
    // земле, и его низ и так уходит под плёнку.
    painted.shadow.alpha = 0;

    // Кипение вдоль самой кромки: полоса пены идёт по линии воды в слое воды,
    // поэтому лишнее скрывает спрайт, а видно ровно у края картинки камня.
    const edgeFoam = this.water.paintEdgeFoam(this.layers.waterPlane, {
      left: anchor.x - painted.width * 0.8,
      right: anchor.x + painted.width * 0.8,
      lineAt,
      seed: element.id,
      resolution,
    });
    if (edgeFoam !== null) {
      this.waterNodes.push({ elementId: element.id, node: edgeFoam });
    }

    // Кромка дышит: маска чуть ходит по вертикали, и линия воды не выглядит
    // статичной. Амплитуда меньше полосы гашения — это покачивание, а не
    // прилив.
    const maskY = dryMask.y;
    const breathe = soft * 0.35;
    this.waterlineNodes.push({
      elementId: element.id,
      node: {
        update: (seconds: number): void => {
          dryMask.y = maskY + Math.sin(seconds * 0.9 + element.id) * breathe;
        },
      },
    });
  }

  /**
   * Глубина и покрытие водой по нижней части видимого силуэта.
   *
   * Покрытие — доля точек нижней полосы, оказавшихся в воде. По нему видно,
   * стоит предмет у самой кромки или действительно в воде: без этого камень
   * на берегу получал бы мокрый низ от одного задевшего воду угла.
   */
  private submersionDepth(
    anchor: { x: number; y: number },
    painted: SceneDecorPaint,
    waterElements: SceneElement[],
    resolution: number,
  ): { depth: number; coverage: number } {
    const rows = 4;
    const columns = 5;
    const band = painted.height * 0.45;
    let depth = 0;
    let wet = 0;
    let total = 0;
    const pads = waterElements.map((water) => this.openEndPads(water, resolution));
    for (let row = 0; row < rows; row += 1) {
      const y = anchor.y - (row / (rows - 1)) * band;
      for (let column = 0; column < columns; column += 1) {
        const x = anchor.x - painted.width / 2 + (column / (columns - 1)) * painted.width;
        const sample: ScenePoint = [x, y];
        let value = 0;
        for (const [index, water] of waterElements.entries()) {
          value = Math.max(value, this.water.depthAt(water, resolution, sample, pads[index]));
        }

        total += 1;
        if (value > 0) {
          wet += 1;
        }
        depth = Math.max(depth, value);
      }
    }

    return { depth, coverage: total === 0 ? 0 : wet / total };
  }

  /** Спрайт террейна, обрезанный по фигуре. */
  private terrainSprite(element: SceneElement, layer: Container): Sprite | null {
    const texture = this.textures.get(element.asset?.publicId ?? null);
    if (texture === null) {
      return null;
    }

    const bounds = sceneGeometryService.bounds(element.shape);
    if (bounds.width <= 0 || bounds.height <= 0) {
      return null;
    }

    const sprite = new Sprite(texture);
    sprite.position.set(bounds.x, bounds.y);
    sprite.width = bounds.width;
    sprite.height = bounds.height;

    const mask = new Graphics();
    this.painter.paint(mask, element.shape, undefined, undefined, SCENE_DRAW_ZOOM);
    mask.fill({ color: 0xffffff });
    sprite.mask = mask;
    layer.addChild(mask);

    return sprite;
  }

  private layerFor(element: SceneElement): SceneLayerName {
    if (element.kind === 'terrain') return 'terrain';
    // Обычная крыша — накрытие над стенами и декором. Проходимая — настил:
    // она лежит ниже акторов, чтобы по ней было видно того, кто идёт.
    if (isWalkableRoof(element)) return 'deckRoofs';
    if (isSceneRoof(element)) return 'roofs';
    if (element.kind === 'support') return 'supports';
    if (element.kind === 'obstacle') return 'obstacles';
    if (element.kind === 'opening') return 'openings';

    return 'decor';
  }

  private drawSelection(): void {
    this.clearLayer('selection');
    if (this.model === null || !this.isEdit()) {
      return;
    }

    const layer = this.layers.selection;
    if (layer === undefined) {
      return;
    }

    const selected = this.model.elements.filter(
      (element) => element.boardId === this.model?.activeBoardId && this.model?.selection.includes(element.id),
    );
    // У группы рисуется общий габарит, а не ручки каждого элемента: иначе
    // выделенный дом превращается в частокол вершин.
    const group = selected.length > 1;
    for (const element of selected) {
      const graphics = new Graphics();
      this.painter.paint(
        graphics,
        element.shape,
        undefined,
        group
          ? { color: 0xfacc15, width: 1.5 / SCENE_DRAW_ZOOM, alpha: 0.45 }
          : { color: 0xfacc15, width: 3 / SCENE_DRAW_ZOOM, alpha: 1 },
        SCENE_DRAW_ZOOM,
        sceneRotation(element),
      );
      layer.addChild(graphics);

      if (group) {
        continue;
      }

      if (element.kind === 'decor' && element.shape.type === 'point') {
        this.drawDecorContours(layer, element, this.model.resolution);
        const footprint = sceneFootprintShape(element, this.model.resolution);
        if (footprint !== null) {
          this.drawVertices(layer, footprint, element.id, 'footprint');
        }

        const silhouette =
          element.props.blocksVision === false || element.props.silhouette === undefined
            ? null
            : sceneSilhouetteShape(element, this.model.resolution);
        if (silhouette !== null) {
          this.drawVertices(layer, silhouette, element.id, 'silhouette');
        }
      }

      if (element.shape.type === 'polygon' || element.shape.type === 'path' || element.shape.type === 'wall') {
        this.drawVertices(layer, element.shape, element.id, 'shape');
      }

      if (element.shape.type === 'rect') {
        this.drawRectHandles(layer, element);
      }
    }

    if (group) {
      this.drawGroupBox(layer, selected);
    }
  }

  /** Пунктирный габарит группы: видно, что поедет целиком. */
  private drawGroupBox(layer: Container, elements: readonly SceneElement[]): void {
    let minX = Infinity;
    let minY = Infinity;
    let maxX = -Infinity;
    let maxY = -Infinity;
    for (const element of elements) {
      const box = sceneGeometryService.bounds(element.shape, sceneRotation(element));
      minX = Math.min(minX, box.x);
      minY = Math.min(minY, box.y);
      maxX = Math.max(maxX, box.x + box.width);
      maxY = Math.max(maxY, box.y + box.height);
    }

    if (!Number.isFinite(minX) || !Number.isFinite(minY)) {
      return;
    }

    const zoom = SCENE_DRAW_ZOOM;
    const dash = 6 / zoom;
    const gap = 4 / zoom;
    const graphics = new Graphics();
    const edges: [ScenePoint, ScenePoint][] = [
      [
        [minX, minY],
        [maxX, minY],
      ],
      [
        [maxX, minY],
        [maxX, maxY],
      ],
      [
        [maxX, maxY],
        [minX, maxY],
      ],
      [
        [minX, maxY],
        [minX, minY],
      ],
    ];
    for (const [from, to] of edges) {
      this.dashLine(graphics, from, to, dash, gap);
    }

    graphics.stroke({ color: 0xfacc15, width: 1.5 / zoom, alpha: 0.9 });
    layer.addChild(graphics);
  }

  /** Пунктир по отрезку: штрихи постоянной длины на экране. */
  private dashLine(graphics: Graphics, from: ScenePoint, to: ScenePoint, dash: number, gap: number): void {
    const length = Math.hypot(to[0] - from[0], to[1] - from[1]);
    if (length <= 0) {
      return;
    }

    const step = dash + gap;
    const count = Math.max(1, Math.floor(length / step));
    const unitX = (to[0] - from[0]) / length;
    const unitY = (to[1] - from[1]) / length;
    for (let index = 0; index < count; index += 1) {
      const start = index * step;
      const end = Math.min(length, start + dash);
      graphics.moveTo(from[0] + unitX * start, from[1] + unitY * start);
      graphics.lineTo(from[0] + unitX * end, from[1] + unitY * end);
    }
  }

  /** Восемь ручек размера и ручка поворота у выделенного прямоугольника. */
  private drawRectHandles(layer: Container, element: SceneElement): void {
    if (element.shape.type !== 'rect') {
      return;
    }

    // Руки рисуются в экранных пикселях: на вложенном поле масштаб меньше
    // единицы, и фиксированные 24 единицы поля прижали бы ручку к объекту.
    const zoom = Math.max(0.001, (this.viewport?.zoom ?? 1) * this.fieldScale);
    const size = 8 / zoom;
    const rotation = sceneRotation(element);
    const graphics = new Graphics();
    for (const handle of sceneGeometryService.rectHandles(element.shape, rotation)) {
      graphics
        .rect(handle.point[0] - size / 2, handle.point[1] - size / 2, size, size)
        .fill({ color: 0xfacc15, alpha: 1 })
        .stroke({ color: 0x1f2937, width: 1.5 / zoom, alpha: 1 });
    }

    if (sceneCanRotate(element)) {
      const center: ScenePoint = [element.shape.x + element.shape.w / 2, element.shape.y + element.shape.h / 2];
      const top = this.rotateAround([center[0], element.shape.y], center, rotation);
      const grip = sceneRotateGrip(element.shape, rotation, zoom);
      graphics
        .moveTo(top[0], top[1])
        .lineTo(grip[0], grip[1])
        .stroke({ color: 0x8e24aa, width: 1.5 / zoom, alpha: 0.9 })
        .circle(grip[0], grip[1], 5 / zoom)
        .fill({ color: 0x8e24aa, alpha: 1 })
        .stroke({ color: 0x1f2937, width: 1.5 / zoom, alpha: 1 });
    }

    layer.addChild(graphics);
  }

  /** Поворот точки вокруг центра на угол в градусах. */
  private rotateAround(point: ScenePoint, center: ScenePoint, degrees: number): ScenePoint {
    const radians = (degrees * Math.PI) / 180;
    const cosine = Math.cos(radians);
    const sine = Math.sin(radians);
    const dx = point[0] - center[0];
    const dy = point[1] - center[1];

    return [center[0] + dx * cosine - dy * sine, center[1] + dx * sine + dy * cosine];
  }

  /**
   * Контур основания и силуэта выделенного декора.
   *
   * Мастер видит, что именно непроходимо и откуда начинается перекрытие
   * обзора: без этого основание — невидимая зона в числах карточки.
   */
  private drawDecorContours(layer: Container, element: SceneElement, resolution: number): void {
    const footprint = sceneDecorFootprint(element, resolution);
    if (footprint !== null) {
      const graphics = new Graphics();
      this.paintFootprint(graphics, footprint, 0xfacc15, 0.9);
      layer.addChild(graphics);
    }

    const silhouette = element.props.blocksVision === false ? null : sceneDecorSilhouette(element, resolution);
    if (silhouette !== null) {
      const graphics = new Graphics();
      this.paintFootprint(graphics, silhouette.area, 0x38bdf8, 0.55);
      layer.addChild(graphics);
    }
  }

  /** Обводит мировую форму основания. */
  private paintFootprint(graphics: Graphics, area: SceneWorldFootprint, color: number, alpha: number): void {
    const width = 2 / SCENE_DRAW_ZOOM;
    if (area.shape === 'circle') {
      graphics.circle(area.center[0], area.center[1], area.radius).stroke({ color, width, alpha });

      return;
    }

    graphics
      .poly(
        area.points.flatMap((point) => [point[0], point[1]]),
        true,
      )
      .stroke({ color, width, alpha });
  }

  /** Вершины выделенной фигуры и ручки активной вершины. */
  private drawVertices(layer: Container, shape: SceneShape, elementId: number, part: SceneVertexPart = 'shape'): void {
    if (shape.type !== 'polygon' && shape.type !== 'path' && shape.type !== 'wall') {
      return;
    }

    const zoom = SCENE_DRAW_ZOOM;
    const size = 8 / zoom;
    const focus = this.vertexFocus;
    const focused = focus !== null && focus.elementId === elementId && (focus.part ?? 'shape') === part;
    const idleColor = part === 'footprint' ? 0x22d3ee : part === 'silhouette' ? 0x7dd3fc : 0xfacc15;
    const vertices = new Graphics();
    for (let index = 0; index < shape.points.length; index += 1) {
      const [x, y] = shape.points[index];
      const isActive = focused && focus?.index === index;
      vertices
        .rect(x - size / 2, y - size / 2, size, size)
        .fill({ color: isActive ? 0x38bdf8 : idleColor, alpha: 1 })
        .stroke({ color: 0x1f2937, width: 1.5 / zoom, alpha: 1 });
    }

    layer.addChild(vertices);
    if (shape.type === 'wall' || !focused || focus === null || focus.index >= shape.points.length) {
      return;
    }

    const handles = sceneCurveService.normalizeHandles(shape.points, shape.handles);
    const display = sceneCurveService.displayHandles(
      shape.points,
      handles,
      focus.index,
      16 / zoom,
      shape.type === 'polygon',
    );
    const vertex = shape.points[focus.index];
    const gizmo = new Graphics();
    const radius = 4 / zoom;
    for (const side of ['in', 'out'] as const) {
      const target = display[side];
      const isStub = side === 'in' ? display.inIsStub : display.outIsStub;
      gizmo
        .moveTo(vertex[0], vertex[1])
        .lineTo(target[0], target[1])
        .stroke({ color: 0xb39ddb, width: 1.5 / zoom, alpha: isStub ? 0.55 : 0.9 })
        .circle(target[0], target[1], radius)
        .fill({ color: isStub ? 0x0f172a : 0x8e24aa, alpha: 1 })
        .stroke({ color: 0x8e24aa, width: 1.5 / zoom, alpha: 1 });
    }

    if (shape.type === 'path') {
      const widthPoint = sceneRibbonService.widthHandlePoint(
        shape.points,
        handles,
        shape.widths,
        focus.index,
        10 / zoom,
      );
      const half = size;
      gizmo
        .moveTo(widthPoint[0], widthPoint[1] - half)
        .lineTo(widthPoint[0] + half, widthPoint[1])
        .lineTo(widthPoint[0], widthPoint[1] + half)
        .lineTo(widthPoint[0] - half, widthPoint[1])
        .closePath()
        .fill({ color: 0x22d3ee, alpha: 1 })
        .stroke({ color: 0x0f172a, width: 1.5 / zoom, alpha: 1 });
    }

    layer.addChild(gizmo);
  }

  /** Рамка поля поверх содержимого в режиме редактирования. */
  private drawBoardFrame(board: SceneBoard): void {
    const layer = this.layers.gizmos;
    if (layer === undefined || this.model?.mode !== 'edit') {
      return;
    }

    const zoom = SCENE_DRAW_ZOOM;
    const graphics = new Graphics();
    graphics.rect(0, 0, board.boundWidth, board.boundHeight).stroke({ color: 0xe2e8f0, width: 2 / zoom, alpha: 0.85 });

    const tick = 10 / zoom;
    const corners: [number, number, number, number][] = [
      [0, 0, 1, 1],
      [board.boundWidth, 0, -1, 1],
      [board.boundWidth, board.boundHeight, -1, -1],
      [0, board.boundHeight, 1, -1],
    ];
    for (const [x, y, dx, dy] of corners) {
      graphics
        .moveTo(x, y)
        .lineTo(x + tick * dx, y)
        .moveTo(x, y)
        .lineTo(x, y + tick * dy)
        .stroke({ color: 0x38bdf8, width: 3 / zoom, alpha: 1 });
    }

    layer.addChild(graphics);
  }

  /** Превью фигуры во время протяжки. */
  private drawDraft(): void {
    if (this.draftGraphics !== null) {
      this.draftGraphics.destroy();
      this.draftGraphics = null;
    }

    const layer = this.layers.gizmos;
    if (layer === undefined || this.model?.mode !== 'edit' || this.draftShape === null) {
      return;
    }

    const graphics = new Graphics();
    this.painter.paint(
      graphics,
      this.draftShape,
      { color: 0x38bdf8, alpha: 0.2 },
      { color: 0x7dd3fc, width: 2 / SCENE_DRAW_ZOOM, alpha: 1 },
      SCENE_DRAW_ZOOM,
    );
    this.draftGraphics = graphics;
    layer.addChild(graphics);
  }
}
