import type { MapLine } from '@/modules/Roleplay/Map/Dto/MapLine';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapLineRoad } from '@/modules/Roleplay/Map/Enum/MapLineRoad';
import type {
  RibbonEdges,
  RibbonFlat,
  RibbonLayout,
  RibbonOrganic,
} from '@/modules/Roleplay/Map/Service/MapRibbonService';
import type { MapRibbonService } from '@/modules/Roleplay/Map/Service/MapRibbonService';
import { MAP_LINE_ROAD } from '@/modules/Roleplay/Map/Constant/Map/MAP_LINE_ROAD';

/** Лента, которой нужно дорожное оформление. */
interface RoadRibbon {
  line: MapLine;
  layout: RibbonLayout;
}

/** Мягкое пятно на дороге: пылинка, росчерк или камень. */
interface RoadSpot {
  x: number;
  y: number;
  angle: number;
  length: number;
  width: number;
  color: string;
  alpha: number;
  sprite: 'blob' | 'stone';
  /** Вариант формы камня; у мягких пятен — 0. */
  variant: number;
}

/** Куда трассируется путь: и `Path2D`, и контекст поддерживают одно и то же. */
type PathSink = Pick<CanvasRenderingContext2D, 'moveTo' | 'lineTo' | 'closePath'>;

/**
 * Оформление дорог: обочина, колеи и пыль грунта, булыжник мостовой.
 *
 * Вся фактура считается от живой кромки ленты и не зависит от данных ширины.
 * Обочина рисуется до заливки, чтобы вода и цвет перекрыли её внутреннюю
 * часть; покрытие — после глубины и только на близком плане, иначе на общем
 * виде оно превращается в шум.
 */
export class MapRoadPainter {
  /** Раскладка зависит только от геометрии: считаем один раз. */
  private readonly mottles = new WeakMap<RibbonFlat, RoadSpot[]>();
  private readonly grits = new WeakMap<RibbonFlat, RoadSpot[]>();
  private readonly streaks = new WeakMap<RibbonFlat, RoadSpot[]>();
  private readonly stones = new WeakMap<RibbonFlat, RoadSpot[]>();
  /** Мягкие пятна и камни по цвету и варианту. */
  private readonly blobs = new Map<string, HTMLCanvasElement>();
  private readonly stoneSprites = new Map<string, HTMLCanvasElement>();

  constructor(private readonly ribbon: MapRibbonService) {}

  /**
   * Обочина: пыльная земля снаружи кромки.
   *
   * Рисуется до заливки: дорога перекрывает внутреннюю часть, снаружи
   * остаётся мягкий переход в траву. Постоянная и слабая — это утоптанный
   * край, а не тень от ленты.
   */
  paintShoulder(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], strength: number, scale: number): void {
    const config = MAP_LINE_ROAD.shoulder;
    const screenWidth = this.averageWidth(ribbons) * scale;
    const fade = this.smoothStep(3, 6, screenWidth);
    if (fade <= 0) return;

    for (const ribbon of ribbons) {
      if (this.averageWidth([ribbon]) < config.minWorldWidth) continue;
      for (const side of [1, -1]) {
        this.paintSideRamp(
          context,
          ribbon,
          config.from,
          config.to,
          side,
          config.color,
          config.alpha * strength * fade,
          config.steps,
        );
      }
    }
  }

  /** Фактура покрытия: на общем виде не рисуется. */
  paint(
    context: CanvasRenderingContext2D,
    ribbons: RoadRibbon[],
    kind: MapLineRoad,
    strength: number,
    scale: number,
  ): void {
    const screenWidth = this.averageWidth(ribbons) * scale;
    const fade = this.smoothStep(MAP_LINE_ROAD.minScreenWidth, MAP_LINE_ROAD.fullScreenWidth, screenWidth);
    if (fade <= 0 || !this.clipToRibbons(context, ribbons)) return;

    if (kind === 'paved') this.paintPaved(context, ribbons, fade, strength);
    else this.paintDirt(context, ribbons, fade, strength);
    context.restore();
  }

  /** Грунт: светлый гребень, две колеи, пыль и галька. */
  private paintDirt(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], fade: number, strength: number): void {
    const config = MAP_LINE_ROAD.dirt;
    for (const ribbon of ribbons) {
      const flat = ribbon.layout.flat;
      if (flat.points.length < 2) continue;

      context.fillStyle = config.base.color;
      context.globalAlpha = this.clampAlpha(config.base.alpha * strength * fade);
      context.fill(this.bandOf(ribbon, -1, 1));

      context.fillStyle = config.crown.color;
      context.globalAlpha = this.clampAlpha(config.crown.alpha * strength * fade);
      context.fill(this.bandOf(ribbon, -config.crown.half, config.crown.half));

      this.paintSpots(context, this.mottlesOf(ribbon), fade * strength);

      context.fillStyle = config.rut.color;
      context.globalAlpha = this.clampAlpha(config.rut.alpha * strength * fade);
      for (const side of [1, -1]) {
        const from = side * (config.rut.offset - config.rut.width / 2);
        const to = side * (config.rut.offset + config.rut.width / 2);
        context.fill(this.bandOf(ribbon, from, to));
      }

      context.fillStyle = config.edge.color;
      context.globalAlpha = this.clampAlpha(config.edge.alpha * strength * fade);
      for (const side of [1, -1]) {
        context.fill(this.bandOf(ribbon, side * config.edge.inner, side));
      }
    }

    for (const ribbon of ribbons) {
      this.paintSpots(context, this.gritsOf(ribbon), fade * strength);
      this.paintSpots(context, this.streaksOf(ribbon), fade * strength);
    }
  }

  /** Мостовая: тёмный раствор под светлыми камнями неровной кладки. */
  private paintPaved(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], fade: number, strength: number): void {
    const config = MAP_LINE_ROAD.paved;
    for (const ribbon of ribbons) {
      if (ribbon.layout.flat.points.length < 2) continue;
      // Подложка нейтрализует цвет ленты: мостовая должна читаться камнем,
      // а не грунтом с белыми точками.
      context.fillStyle = config.base.color;
      context.globalAlpha = this.clampAlpha(config.base.alpha * strength * fade);
      context.fill(this.bandOf(ribbon, -1, 1));
      context.fillStyle = config.mortar.color;
      context.globalAlpha = this.clampAlpha(config.mortar.alpha * strength * fade);
      context.fill(this.bandOf(ribbon, -1, 1));
    }

    for (const ribbon of ribbons) this.paintSpots(context, this.stonesOf(ribbon), fade * strength);
  }

  private paintSpots(context: CanvasRenderingContext2D, spots: RoadSpot[], strength: number): void {
    for (const spot of spots) {
      const alpha = this.clampAlpha(spot.alpha * strength);
      if (alpha <= 0.004) continue;
      const sprite =
        spot.sprite === 'stone' ? this.stoneSpriteOf(spot.color, spot.variant) : this.blobSpriteOf(spot.color);
      if (sprite === null) continue;

      context.save();
      context.translate(spot.x, spot.y);
      context.rotate(spot.angle);
      context.globalAlpha = alpha;
      context.drawImage(sprite, -spot.length / 2, -spot.width / 2, spot.length, spot.width);
      context.restore();
    }
  }

  /** Пятна земли вдоль дороги: ровная заливка без них выглядит наклейкой. */
  private mottlesOf(ribbon: RoadRibbon): RoadSpot[] {
    const flat = ribbon.layout.flat;
    const cached = this.mottles.get(flat);
    if (cached !== undefined) return cached;

    const config = MAP_LINE_ROAD.dirt.mottle;
    const total = flat.totalLength;
    if (total < 8 || flat.points.length < 2) {
      this.mottles.set(flat, []);

      return [];
    }

    const random = this.seededRandom((ribbon.line.id * 374761393) >>> 0 || 1);
    const count = Math.max(2, Math.min(config.maxCount, Math.round(total / config.spacing)));
    const spots: RoadSpot[] = [];

    for (let index = 0; index < count; index += 1) {
      const distance = random() * total;
      const envelope = this.envelopeAt(total, distance, config.endFade);
      const alpha = (config.alpha.min + random() * (config.alpha.max - config.alpha.min)) * envelope;
      if (alpha <= 0.004) continue;
      const point = this.pointAt(ribbon, distance, random() * 1.7 - 0.85);
      const tangent = this.tangentAt(ribbon, distance);

      spots.push({
        x: point[0],
        y: point[1],
        angle: Math.atan2(tangent[1], tangent[0]) + (random() - 0.5) * 0.2,
        length: config.length.min + random() * (config.length.max - config.length.min),
        width: config.width.min + random() * (config.width.max - config.width.min),
        color: random() < config.darkShare ? config.darkColor : config.lightColor,
        alpha,
        sprite: 'blob',
        variant: 0,
      });
    }

    this.mottles.set(flat, spots);

    return spots;
  }

  /** Галька грунта: чаще у краёв, где земля осыпается. */
  private gritsOf(ribbon: RoadRibbon): RoadSpot[] {
    const flat = ribbon.layout.flat;
    const cached = this.grits.get(flat);
    if (cached !== undefined) return cached;

    const config = MAP_LINE_ROAD.dirt.grit;
    const total = flat.totalLength;
    if (total < 8 || flat.points.length < 2) {
      this.grits.set(flat, []);

      return [];
    }

    const random = this.seededRandom((ribbon.line.id * 3266489917) >>> 0 || 1);
    const count = Math.max(2, Math.min(config.maxCount, Math.round(total / config.spacing)));
    const spots: RoadSpot[] = [];

    for (let index = 0; index < count; index += 1) {
      const distance = random() * total;
      const envelope = this.envelopeAt(total, distance, config.endFade);
      const alpha = (config.alpha.min + random() * (config.alpha.max - config.alpha.min)) * envelope;
      if (alpha <= 0.004) continue;
      const lateral =
        random() < config.edgeBias ? (random() < 0.5 ? -1 : 1) * (0.72 + random() * 0.2) : random() * 1.4 - 0.7;
      const size = config.size.min + random() * (config.size.max - config.size.min);
      const point = this.pointAt(ribbon, distance, lateral);
      const tangent = this.tangentAt(ribbon, distance);

      spots.push({
        x: point[0],
        y: point[1],
        angle: Math.atan2(tangent[1], tangent[0]),
        length: size * (0.8 + random() * 0.5),
        width: size,
        color: random() < config.lightShare ? config.lightColor : config.darkColor,
        alpha,
        sprite: 'blob',
        variant: 0,
      });
    }

    this.grits.set(flat, spots);

    return spots;
  }

  /** Длинные пыльные штрихи вдоль грунта. */
  private streaksOf(ribbon: RoadRibbon): RoadSpot[] {
    const flat = ribbon.layout.flat;
    const cached = this.streaks.get(flat);
    if (cached !== undefined) return cached;

    const config = MAP_LINE_ROAD.dirt.streak;
    const total = flat.totalLength;
    if (total < 8 || flat.points.length < 2) {
      this.streaks.set(flat, []);

      return [];
    }

    const random = this.seededRandom((ribbon.line.id * 2246822519) >>> 0 || 1);
    const count = Math.max(2, Math.min(config.maxCount, Math.round(total / config.spacing)));
    const spots: RoadSpot[] = [];

    for (let index = 0; index < count; index += 1) {
      const distance = random() * total;
      const envelope = this.envelopeAt(total, distance, config.endFade);
      const alpha = (config.alpha.min + random() * (config.alpha.max - config.alpha.min)) * envelope;
      if (alpha <= 0.004) continue;
      const point = this.pointAt(ribbon, distance, random() * 1.2 - 0.6);
      const tangent = this.tangentAt(ribbon, distance);

      spots.push({
        x: point[0],
        y: point[1],
        angle: Math.atan2(tangent[1], tangent[0]),
        length: config.length.min + random() * (config.length.max - config.length.min),
        width: config.width.min + random() * (config.width.max - config.width.min),
        color: config.color,
        alpha,
        sprite: 'blob',
        variant: 0,
      });
    }

    this.streaks.set(flat, spots);

    return spots;
  }

  /** Булыжник: ряды со сдвигом, крупнее и темнее у кромки. */
  private stonesOf(ribbon: RoadRibbon): RoadSpot[] {
    const flat = ribbon.layout.flat;
    const cached = this.stones.get(flat);
    if (cached !== undefined) return cached;

    const config = MAP_LINE_ROAD.paved.stone;
    const total = flat.totalLength;
    if (total < 8 || flat.points.length < 2) {
      this.stones.set(flat, []);

      return [];
    }

    const averageSize = (config.size.min + config.size.max) / 2;
    const averageWidth = this.averageWidth([ribbon]);
    const columns = Math.max(1, Math.round(averageWidth / (averageSize * 0.9)));
    const step = averageSize * 0.86;
    const rows = Math.min(Math.ceil(total / step), Math.ceil(config.maxCount / columns));
    const random = this.seededRandom((ribbon.line.id * 2654435761) >>> 0 || 1);
    const spots: RoadSpot[] = [];

    for (let row = 0; row < rows; row += 1) {
      const distance = (row + 0.5) * step + (random() - 0.5) * step * 0.35;
      if (distance > total) break;
      const envelope = this.envelopeAt(total, distance, config.endFade);
      const tangent = this.tangentAt(ribbon, distance);

      for (let column = 0; column < columns; column += 1) {
        const stagger = (row % 2) * 0.5;
        const base = -1 + ((column + 0.5 + stagger) / columns) * 2;
        const lateral = base + (random() - 0.5) * (1.2 / columns);
        if (lateral <= -0.96 || lateral >= 0.96) continue;

        const edge = Math.abs(lateral) > 0.72;
        const size = config.size.min + random() * (config.size.max - config.size.min);
        const alpha =
          (config.alpha.min + random() * (config.alpha.max - config.alpha.min) + (edge ? 0.015 : 0)) * envelope;
        if (alpha <= 0.004) continue;

        const point = this.pointAt(ribbon, distance, lateral);
        const color = edge && random() < 0.55 ? config.darkColor : this.stoneColorOf(random, config);

        spots.push({
          x: point[0] + (random() - 0.5) * size * 0.25,
          y: point[1] + (random() - 0.5) * size * 0.25,
          angle: Math.atan2(tangent[1], tangent[0]) + (random() - 0.5) * 0.35,
          length: size * (0.9 + random() * 0.3),
          width: size * (0.78 + random() * 0.28),
          color,
          alpha,
          sprite: 'stone',
          variant: Math.floor(random() * 3),
        });
      }
    }

    this.stones.set(flat, spots);

    return spots;
  }

  private stoneColorOf(random: () => number, config: typeof MAP_LINE_ROAD.paved.stone): string {
    const share = random();
    if (share < config.lightShare) return config.lightColor;
    if (share < config.lightShare + config.warmShare) return config.warmColor;

    return config.darkColor;
  }

  /** Общая рампа обочины: ступенями от внешней границы к кромке. */
  private paintSideRamp(
    context: CanvasRenderingContext2D,
    ribbon: RoadRibbon,
    from: number,
    to: number,
    side: number,
    color: string,
    alpha: number,
    steps: number,
  ): void {
    const flat = ribbon.layout.flat;
    if (flat.points.length < 2 || alpha <= 0.004 || steps < 1) return;

    const span = to - from;
    if (Math.abs(span) < 1e-6) return;

    context.save();
    context.fillStyle = color;
    for (let step = 0; step < steps; step += 1) {
      const first = from + (span * step) / steps;
      const second = from + (span * (step + 1)) / steps;
      const path = new Path2D();
      this.traceBand(path, flat, side * first, side * second, ribbon.layout.organic);
      context.globalAlpha = this.clampAlpha((alpha * (step + 1)) / steps);
      context.fill(path);
    }
    context.restore();
  }

  private bandOf(ribbon: RoadRibbon, from: number, to: number): Path2D {
    const path = new Path2D();
    this.traceBand(path, ribbon.layout.flat, from, to, ribbon.layout.organic);

    return path;
  }

  /** Клип по объединённому контуру группы: фактура не выходит за кромку. */
  private clipToRibbons(context: CanvasRenderingContext2D, ribbons: RoadRibbon[]): boolean {
    const path = new Path2D();
    let traced = false;
    for (const ribbon of ribbons) {
      const last = ribbon.layout.flat.points.length - 1;
      if (last < 1) continue;
      this.traceRange(path, ribbon.layout.organic.edges, 0, last);
      traced = true;
    }
    if (!traced) return false;

    context.save();
    context.clip(path);

    return true;
  }

  /** Мягкое пятно нужного цвета: к краю альфа сходит на нет. */
  private blobSpriteOf(color: string): HTMLCanvasElement | null {
    const cached = this.blobs.get(color);
    if (cached !== undefined) return cached;

    const size = 64;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) return null;
    const center = size / 2;
    const gradient = context.createRadialGradient(center, center, 0, center, center, center);
    gradient.addColorStop(0, this.rgbaOf(color, 1));
    gradient.addColorStop(0.45, this.rgbaOf(color, 0.7));
    gradient.addColorStop(0.75, this.rgbaOf(color, 0.22));
    gradient.addColorStop(1, this.rgbaOf(color, 0));
    context.fillStyle = gradient;
    context.fillRect(0, 0, size, size);
    this.blobs.set(color, canvas);

    return canvas;
  }

  /** Камень: неровный многоугольник, достаточно крупный для мягкого края. */
  private stoneSpriteOf(color: string, variant: number): HTMLCanvasElement | null {
    const key = `${color}:${variant}`;
    const cached = this.stoneSprites.get(key);
    if (cached !== undefined) return cached;

    const size = 32;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) return null;
    const random = this.seededRandom(((variant + 1) * 7919 + 17) >>> 0 || 1);
    const center = size / 2;
    const radius = size * 0.46;
    const corners = 5 + Math.floor(random() * 3);
    const turn = random() * Math.PI;

    context.beginPath();
    for (let index = 0; index < corners; index += 1) {
      const angle = turn + (index / corners) * Math.PI * 2;
      const distance = radius * (0.78 + random() * 0.3);
      const x = center + Math.cos(angle) * distance;
      const y = center + Math.sin(angle) * distance;
      if (index === 0) context.moveTo(x, y);
      else context.lineTo(x, y);
    }
    context.closePath();
    context.fillStyle = color;
    context.fill();
    this.stoneSprites.set(key, canvas);

    return canvas;
  }

  /** Точка на доле ширины: -1 — правая кромка, 1 — левая. */
  private pointAt(ribbon: RoadRibbon, distance: number, ratio: number): MapPoint {
    const flat = ribbon.layout.flat;
    const position = this.ribbon.positionAtDistance(flat, distance);
    const left = this.ribbon.edgePoint(ribbon.layout.organic.edges.left, position);
    const right = this.ribbon.edgePoint(ribbon.layout.organic.edges.right, position);
    const share = (ratio + 1) / 2;

    return [right[0] + (left[0] - right[0]) * share, right[1] + (left[1] - right[1]) * share];
  }

  private tangentAt(ribbon: RoadRibbon, distance: number): MapPoint {
    const flat = ribbon.layout.flat;
    const position = this.ribbon.positionAtDistance(flat, distance);
    const index = Math.max(0, Math.min(flat.points.length - 1, Math.round(position)));

    return flat.tangents[index] ?? [1, 0];
  }

  /** Затухание у концов ленты: срез не обрастает фактурой. */
  private envelopeAt(total: number, distance: number, endFade: number): number {
    const fade = Math.min(total * endFade, 56);

    return Math.min(this.smoothStep(0, fade, distance), 1 - this.smoothStep(total - fade, total, distance));
  }

  private averageWidth(ribbons: RoadRibbon[]): number {
    let sum = 0;
    let count = 0;
    for (const ribbon of ribbons) {
      for (const width of ribbon.layout.flat.widths) {
        sum += width;
        count += 1;
      }
    }

    return count === 0 ? 0 : sum / count;
  }

  private clampAlpha(value: number): number {
    return Math.max(0, Math.min(1, value));
  }

  private smoothStep(start: number, end: number, value: number): number {
    if (end <= start) return value < start ? 0 : 1;
    const t = Math.max(0, Math.min(1, (value - start) / (end - start)));

    return t * t * (3 - 2 * t);
  }

  private seededRandom(seed: number): () => number {
    let state = seed >>> 0;

    return () => {
      state = (state + 0x6d2b79f5) >>> 0;
      let value = state;
      value = Math.imul(value ^ (value >>> 15), value | 1);
      value ^= value + Math.imul(value ^ (value >>> 7), value | 61);

      return ((value ^ (value >>> 14)) >>> 0) / 4294967296;
    };
  }

  private rgbaOf(color: string, alpha: number): string {
    const match = /^#([0-9a-fA-F]{6})$/.exec(color.trim());
    if (match === null) return `rgba(0, 0, 0, ${alpha})`;
    const value = Number.parseInt(match[1], 16);

    return `rgba(${(value >> 16) & 255}, ${(value >> 8) & 255}, ${value & 255}, ${alpha})`;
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
}
