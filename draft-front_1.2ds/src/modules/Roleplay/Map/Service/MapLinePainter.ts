import type { MapLine } from '@/modules/Roleplay/Map/Dto/MapLine';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapLineRoad } from '@/modules/Roleplay/Map/Enum/MapLineRoad';
import type {
  RibbonEdges,
  RibbonFlat,
  RibbonLayout,
  RibbonOrganic,
  RibbonRun,
  RibbonTransition,
} from '@/modules/Roleplay/Map/Service/MapRibbonService';
import type { MapRenderService } from '@/modules/Roleplay/Map/Service/MapRenderService';
import type { MapRibbonService } from '@/modules/Roleplay/Map/Service/MapRibbonService';
import { MAP_CANVAS_CONFIG } from '@/modules/Roleplay/Map/Constant/Canvas/MAP_CANVAS_CONFIG';
import { MAP_LINE_DEPTH } from '@/modules/Roleplay/Map/Constant/Map/MAP_LINE_DEPTH';
import { MAP_LINE_ROAD } from '@/modules/Roleplay/Map/Constant/Map/MAP_LINE_ROAD';
import { MapRoadPainter } from '@/modules/Roleplay/Map/Service/MapRoadPainter';
import { MapWaterPainter } from '@/modules/Roleplay/Map/Service/MapWaterPainter';

/** Что painter'у нужно от холста и карты. */
export interface MapLinePaintOptions {
  lines: MapLine[];
  /** Плотность заливки карты по умолчанию. */
  mapOpacity: number;
  /** Масштаб: толщина обводки задаётся в экранных px. */
  scale: number;
  /** Линия под перетаскиванием: статичный слой её пропускает. */
  skipId?: number | null;
}

/** Готовая к рисованию линия. */
interface LinePass {
  line: MapLine;
  layout: RibbonLayout;
  opacity: number;
  depth: number;
  depthWidth: number;
}

/**
 * Группа линий, которые можно залить одним путём.
 *
 * Общая заливка убирает двойное затемнение и внутренний шов на слияниях и
 * пересечениях: две полупрозрачные ленты в одном `Path2D` красятся один раз.
 */
interface LineGroup {
  water: boolean;
  road: MapLineRoad;
  color: string;
  opacity: number;
  depth: number;
  depthWidth: number;
  /** Все ленты группы одного цвета: заливка одним путём без швов. */
  solid: boolean;
  passes: LinePass[];
}

/** Куда трассируется путь: и `Path2D`, и контекст поддерживают одно и то же. */
type PathSink = Pick<CanvasRenderingContext2D, 'moveTo' | 'lineTo' | 'closePath'>;

/**
 * Рисует ленты: русла в берегах и с глубиной, дороги поверх воды.
 *
 * Вся фактура статична. Живая кромка и береговые полосы считаются из
 * раскладки, поэтому попадание, вершины и данные ширины остаются точными.
 */
export class MapLinePainter {
  private readonly water: MapWaterPainter;
  private readonly road: MapRoadPainter;

  constructor(
    private readonly ribbon: MapRibbonService,
    private readonly render: MapRenderService,
  ) {
    this.water = new MapWaterPainter(ribbon);
    this.road = new MapRoadPainter(ribbon);
  }

  /** Все ленты карты: вода первой, чтобы дорога читалась поверх брода. */
  paint(context: CanvasRenderingContext2D, options: MapLinePaintOptions): void {
    const passes = options.lines
      .filter((line) => line.isPresent && line.id !== options.skipId)
      .map((line) => this.passOf(line, options.mapOpacity));
    const groups = this.groups(passes);
    // Крошка мостовой ложится под все ленты: вода и соседние дороги
    // перекрывают её край, поэтому на русле она не висит над водой.
    for (const group of groups) {
      if (!group.water && group.road === 'paved') {
        this.road.paintPavedCrumbs(context, group.passes, this.waterStrength(group.passes[0]));
      }
    }
    for (const group of groups) this.paintGroup(context, group, options.scale);
  }

  /** Одна лента: перетаскивание и предпросмотр. */
  paintOne(context: CanvasRenderingContext2D, line: MapLine, options: { mapOpacity: number; scale: number }): void {
    const pass = this.passOf(line, options.mapOpacity);
    const group: LineGroup = {
      water: this.ribbon.isWater(line),
      road: this.render.lineRoadKind(line),
      color: line.color,
      opacity: pass.opacity,
      depth: pass.depth,
      depthWidth: pass.depthWidth,
      solid: this.canUnion(line),
      passes: [pass],
    };
    if (!group.water && group.road === 'paved') {
      this.road.paintPavedCrumbs(context, group.passes, this.waterStrength(pass));
    }
    this.paintGroup(context, group, options.scale);
  }

  private waterStrength(pass: LinePass): number {
    return Math.min(1, pass.opacity / 40);
  }

  private passOf(line: MapLine, mapOpacity: number): LinePass {
    return {
      line,
      layout: this.ribbon.layout(line),
      opacity: this.render.lineFillOpacity(line, mapOpacity),
      depth: this.render.lineDepth(line),
      depthWidth: this.render.lineDepthWidth(line),
    };
  }

  /** Объединяет однотонные ленты; ленты с цветными сегментами идут отдельно. */
  private groups(passes: LinePass[]): LineGroup[] {
    const groups: LineGroup[] = [];
    const byKey = new Map<string, LineGroup>();
    for (const pass of passes) {
      const water = this.ribbon.isWater(pass.line);
      const road = this.render.lineRoadKind(pass.line);
      if (!this.canUnion(pass.line)) {
        groups.push({
          water,
          road,
          color: pass.line.color,
          opacity: pass.opacity,
          depth: pass.depth,
          depthWidth: pass.depthWidth,
          solid: false,
          passes: [pass],
        });
        continue;
      }
      const key = [
        water ? 'water' : 'land',
        water ? '' : road,
        pass.line.color.toLowerCase(),
        pass.opacity,
        pass.depth,
        pass.depthWidth,
      ].join('|');
      const existing = byKey.get(key);
      if (existing) {
        existing.passes.push(pass);
        continue;
      }
      const group: LineGroup = {
        water,
        road,
        color: pass.line.color,
        opacity: pass.opacity,
        depth: pass.depth,
        depthWidth: pass.depthWidth,
        solid: true,
        passes: [pass],
      };
      byKey.set(key, group);
      groups.push(group);
    }

    return [...groups.filter((group) => group.water), ...groups.filter((group) => !group.water)];
  }

  /** Лента без смены цвета по сегментам: её можно слить с соседями. */
  private canUnion(line: MapLine): boolean {
    return line.segments.every(
      (segment) => segment.color === null || segment.color.toLowerCase() === line.color.toLowerCase(),
    );
  }

  private paintGroup(context: CanvasRenderingContext2D, group: LineGroup, scale: number): void {
    const strength = this.waterStrength(group.passes[0]);
    if (group.water) {
      this.water.paintBank(context, group.passes, strength, scale);
      this.paintFill(context, group);
      this.paintDepth(context, group);
      this.water.paint(context, group.passes, strength, scale);

      return;
    }

    if (group.road === 'paved') {
      this.road.paintShoulder(context, group.passes, strength, scale);
      this.paintFill(context, group);
      this.paintDepth(context, group);
      this.road.paint(context, group.passes, group.road, strength, scale);
      this.paintEdge(context, group, scale);
      this.road.paintPavedBorder(context, group.passes, strength);
      this.road.paintPavedDust(context, group.passes, strength);

      return;
    }

    // У грунта нет ни обводки, ни жёсткой кромки: дорога тает слоями.
    this.paintDirtGroup(context, group, strength, scale);
  }

  /**
   * Грунт: слои той же земли с падающей прозрачностью.
   *
   * Каждый слой — цвет, подложка и зерно от осевой до доли ширины. В ядре
   * слои накапливаются, к краю остаются единицы, поэтому край прозрачный и
   * не обрывается линией. Волна внешнего края делает изолинии неровными.
   */
  private paintDirtGroup(context: CanvasRenderingContext2D, group: LineGroup, strength: number, scale: number): void {
    const fade = MAP_LINE_ROAD.dirt.fade;
    const alphas = this.road.dirtAlphas(group.opacity / 100, strength);
    const span = Math.max(1, fade.steps - 1);
    context.save();
    for (let step = 0; step < fade.steps; step += 1) {
      const ratio = fade.core + ((fade.outer - fade.core) * step) / span;
      const path = this.road.dirtLayerPath(group.passes, ratio, step + 1);
      context.globalAlpha = Math.max(0, Math.min(1, alphas.color));
      if (group.solid) {
        context.fillStyle = group.color;
        context.fill(path);
      } else {
        // Цветные сегменты: полосы рисуются за пределы слоя, срез делает клип.
        context.save();
        context.clip(path);
        this.fillRunsWide(context, group.passes[0].layout, fade.outer + 0.5);
        context.restore();
      }
      this.road.paintDirtSoil(context, path, alphas);
    }
    context.restore();

    const detail = this.road.dirtDetailStrength(group.passes, scale);
    if (detail <= 0) return;
    const core = this.road.dirtLayerPath(group.passes, fade.core, 0);
    context.save();
    context.clip(core);
    this.road.paintDirtDetails(context, group.passes, strength * detail);
    context.restore();
  }

  /** Заливка участков цвета; однотонные ленты группы — одним путём. */
  private paintFill(context: CanvasRenderingContext2D, group: LineGroup): void {
    context.save();
    context.globalAlpha = Math.max(0, Math.min(1, group.opacity / 100));
    if (group.passes.length === 1) {
      const layout = group.passes[0].layout;
      if (layout.runs.length > 1 || layout.transitions.length > 0) {
        this.fillRuns(context, layout);
        context.restore();

        return;
      }
    }
    const path = new Path2D();
    for (const pass of group.passes) {
      this.traceRange(path, pass.layout.organic.edges, 0, pass.layout.flat.points.length - 1);
    }
    context.fillStyle = group.color;
    context.fill(path);
    context.restore();
  }

  /** Лента с цветными сегментами: участки и градиентные переходы. */
  private fillRuns(context: CanvasRenderingContext2D, layout: RibbonLayout): void {
    for (const run of layout.runs) this.fillRun(context, layout, run);
    for (const transition of layout.transitions) {
      const gradient = this.transitionGradient(context, layout, transition);
      if (!gradient) continue;
      this.traceRange(context, layout.organic.edges, transition.from, transition.to);
      context.fillStyle = gradient;
      context.fill();
    }
  }

  private fillRun(context: CanvasRenderingContext2D, layout: RibbonLayout, run: RibbonRun): void {
    this.traceRange(context, layout.organic.edges, run.from, run.to);
    context.fillStyle = run.color;
    context.fill();
  }

  /** Участки цвета в полосе шире ленты: клип слоя обрежет край. */
  private fillRunsWide(context: CanvasRenderingContext2D, layout: RibbonLayout, ratio: number): void {
    const edges = this.scaledEdges(layout, ratio);
    for (const run of layout.runs) {
      this.traceRange(context, edges, run.from, run.to);
      context.fillStyle = run.color;
      context.fill();
    }
    for (const transition of layout.transitions) {
      const gradient = this.transitionGradient(context, layout, transition);
      if (!gradient) continue;
      this.traceRange(context, edges, transition.from, transition.to);
      context.fillStyle = gradient;
      context.fill();
    }
  }

  /** Кромки, растянутые от осевой: полоса шире живой кромки в `ratio` раз. */
  private scaledEdges(layout: RibbonLayout, ratio: number): RibbonEdges {
    const center = layout.flat.points;
    const scale = (edge: MapPoint[]): MapPoint[] =>
      edge.map((point, index) => {
        const middle = center[index] ?? point;

        return [middle[0] + (point[0] - middle[0]) * ratio, middle[1] + (point[1] - middle[1]) * ratio];
      });

    return { left: scale(layout.organic.edges.left), right: scale(layout.organic.edges.right) };
  }

  /** Профиль русла: затемнение к центру через multiply. */
  private paintDepth(context: CanvasRenderingContext2D, group: LineGroup): void {
    if (group.depth <= 0 || group.opacity <= 0) return;
    const widths = group.passes.flatMap((pass) => pass.layout.flat.widths);
    if (widths.length === 0) return;
    const average = widths.reduce((sum, width) => sum + width, 0) / widths.length;
    if (average < MAP_LINE_DEPTH.minWidth) return;

    // При почти прозрачной заливке профиль гаснет вместе с ней, но на обычных
    // 20–100 % работает в полную силу, иначе глубина теряется.
    const strength = (group.depth / MAP_LINE_DEPTH.max) * Math.min(1, group.opacity / 20);
    const widthRatio = Math.min(1, group.depthWidth / MAP_LINE_DEPTH.max);

    context.save();
    context.globalCompositeOperation = 'multiply';
    context.fillStyle = MAP_LINE_DEPTH.centerColor;
    for (const band of MAP_LINE_DEPTH.centerBands) {
      const edge = widthRatio * band.factor;
      const path = new Path2D();
      for (const pass of group.passes) {
        this.traceBand(path, pass.layout.flat, -edge, edge, pass.layout.organic);
      }
      context.globalAlpha = Math.max(0, Math.min(1, band.alpha * strength));
      context.fill(path);
    }
    context.restore();
  }

  /** Обводка кромок дороги: по живым краям, одной линией на группу. */
  private paintEdge(context: CanvasRenderingContext2D, group: LineGroup, scale: number): void {
    // У мостовой кромка серая: коричневая обводка на сером камне читается
    // чужой полосой от цвета ленты.
    const base = group.road === 'paved' ? MAP_LINE_ROAD.paved.base.color : group.color;
    const color = this.ribbon.shade(base, MAP_LINE_DEPTH.edgeShade);
    const path = new Path2D();
    let traced = false;
    for (const pass of group.passes) {
      const last = pass.layout.flat.points.length - 1;
      if (last < 1) continue;
      this.traceEdge(path, pass.layout.organic.edges.left, 0, last);
      this.traceEdge(path, pass.layout.organic.edges.right, 0, last);
      traced = true;
    }
    if (!traced) return;

    context.save();
    context.lineWidth = MAP_CANVAS_CONFIG.lineStrokeWidth / (scale || 1);
    context.lineJoin = 'round';
    context.lineCap = 'round';
    context.strokeStyle = color;
    context.stroke(path);
    context.restore();
  }

  /** Контур участка ленты: левый край вперёд, правый назад. */
  private traceRange(sink: PathSink, edges: RibbonEdges, from: number, to: number): void {
    const left = this.sliceEdge(edges.left, from, to);
    const right = this.sliceEdge(edges.right, from, to);
    if (left.length < 2 || right.length < 2) return;
    left.forEach((point, index) => {
      if (index === 0) sink.moveTo(point[0], point[1]);
      else sink.lineTo(point[0], point[1]);
    });
    for (let index = right.length - 1; index >= 0; index -= 1) {
      sink.lineTo(right[index][0], right[index][1]);
    }
    sink.closePath();
  }

  /** Кусок края между дробными индексами сэмплов. */
  private sliceEdge(edge: MapPoint[], from: number, to: number): MapPoint[] {
    if (edge.length < 2) return [];
    const points: MapPoint[] = [this.ribbon.edgePoint(edge, from)];
    const start = Math.floor(from);
    const end = Math.ceil(to);
    for (let index = start + 1; index < end; index += 1) {
      if (index > from && index < to) points.push(edge[index]);
    }
    const last = this.ribbon.edgePoint(edge, to);
    const previous = points[points.length - 1];
    if (Math.hypot(last[0] - previous[0], last[1] - previous[1]) > 1e-6) points.push(last);

    return points;
  }

  /** Полоса между долями ширины с живыми кромками. */
  private traceBand(sink: PathSink, flat: RibbonFlat, from: number, to: number, organic: RibbonOrganic): void {
    const points = this.ribbon.ribbonBand(flat, from, to, organic);
    if (points.length < 3) return;
    points.forEach((point, index) => {
      if (index === 0) sink.moveTo(point[0], point[1]);
      else sink.lineTo(point[0], point[1]);
    });
    sink.closePath();
  }

  /** Край ленты куском: обводка без торцевых сечений. */
  private traceEdge(sink: PathSink, edge: MapPoint[], from: number, to: number): void {
    const points = this.sliceEdge(edge, from, to);
    if (points.length < 2) return;
    points.forEach((point, index) => {
      if (index === 0) sink.moveTo(point[0], point[1]);
      else sink.lineTo(point[0], point[1]);
    });
  }

  /** Градиент перехода между цветами вдоль осевой. */
  private transitionGradient(
    context: CanvasRenderingContext2D,
    layout: RibbonLayout,
    transition: RibbonTransition,
  ): CanvasGradient | null {
    const start = this.ribbon.centerPoint(layout.flat, transition.from);
    const end = this.ribbon.centerPoint(layout.flat, transition.to);
    if (Math.hypot(end[0] - start[0], end[1] - start[1]) < 1e-6) return null;
    const gradient = context.createLinearGradient(start[0], start[1], end[0], end[1]);
    gradient.addColorStop(0, transition.fromColor);
    gradient.addColorStop(1, transition.toColor);

    return gradient;
  }
}
