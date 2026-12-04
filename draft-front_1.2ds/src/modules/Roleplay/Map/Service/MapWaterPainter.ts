import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type {
  RibbonEdges,
  RibbonFlat,
  RibbonLayout,
  RibbonOrganic,
} from '@/modules/Roleplay/Map/Service/MapRibbonService';
import type { MapRibbonService } from '@/modules/Roleplay/Map/Service/MapRibbonService';
import { MAP_LINE_WATER } from '@/modules/Roleplay/Map/Constant/Map/MAP_LINE_WATER';

/** Лента, которой нужно водное оформление. */
export interface WaterRibbon {
  line: { id: number };
  layout: RibbonLayout;
}

/** Готовая рябь: полоса вдоль течения, её ореол, цвет и непрозрачность. */
interface RippleBand {
  points: MapPoint[];
  halo: MapPoint[];
  color: string;
  alpha: number;
}

/** Мягкое пятно тона на воде: эллипс вдоль течения. */
interface WaterMottle {
  x: number;
  y: number;
  angle: number;
  length: number;
  width: number;
  color: string;
  alpha: number;
}

/** Куда трассируется путь: и `Path2D`, и контекст поддерживают одно и то же. */
type PathSink = Pick<CanvasRenderingContext2D, 'moveTo' | 'lineTo' | 'closePath'>;

/** Свет на воде — сверху-слева, как у теней деревьев и построек. */
const WATER_LIGHT: MapPoint = [-0.70710678, -0.70710678];

/**
 * Оформление воды: мокрый берег, поперечный профиль, пятна тона, тень берега
 * и рябь.
 *
 * Всё считается от живой кромки ленты и не зависит от данных ширины. Рябь и
 * пятна включаются только на близком плане: на общем виде они превращаются в
 * шум, а не в текстуру.
 */
export class MapWaterPainter {
  /** Раскладка ряби и пятен зависит только от геометрии: считаем один раз. */
  private readonly ripples = new WeakMap<RibbonFlat, RippleBand[]>();
  private readonly mottles = new WeakMap<RibbonFlat, WaterMottle[]>();
  /** Сторона тени постоянна на ленту: считается один раз. */
  private readonly sides = new WeakMap<RibbonFlat, number>();
  /** Мягкие пятна по цвету: радиальный градиент нужного оттенка. */
  private readonly mottleSprites = new Map<string, HTMLCanvasElement>();

  constructor(private readonly ribbon: MapRibbonService) {}

  /** Мокрый берег рисуется до заливки: вода ложится поверх него. */
  paintShore(context: CanvasRenderingContext2D, ribbons: WaterRibbon[], strength: number): void {
    this.paintRamp(context, ribbons, MAP_LINE_WATER.shore, MAP_LINE_WATER.shoreColor, strength);
  }

  /** Всё, что лежит поверх заливки и профиля глубины. */
  paint(context: CanvasRenderingContext2D, ribbons: WaterRibbon[], strength: number, scale: number): void {
    context.save();
    // Детали профиля лежат только внутри русла. Без обрезки сглаживание
    // ступеней выносит светлую кромку на берег: вдоль реки появляется вторая,
    // «плывущая» граница. `traceWaterPath` сам ставит клип: повторный
    // `clip()` без аргумента обрезал бы всё по уже пустому текущему пути.
    this.traceWaterPath(context, ribbons);

    const shallow = MAP_LINE_WATER.shallow;
    this.paintRamp(context, ribbons, shallow, shallow.color, strength);

    this.paintPointBar(context, ribbons, strength);

    this.paintMottle(context, ribbons, strength, scale);

    this.paintBankShade(context, ribbons, strength);

    const waterline = MAP_LINE_WATER.waterline;
    this.paintRamp(context, ribbons, waterline, waterline.color, strength);

    this.paintRipples(context, ribbons, strength, scale);
    context.restore();

    // Урез рисуется вне обрезки: нить должна лежать на самой кромке, а не
    // внутри неё, и не толстеть от наложения на берег.
    this.paintContact(context, ribbons, strength, scale);
  }

  /**
   * Мягкая полоса между двумя долями ширины.
   *
   * Ступени узкие идут от прозрачного края к плотному: `from` — начало рампы,
   * `to` — её плотный конец. Одна широкая ступень давала видимую линию.
   */
  private paintRamp(
    context: CanvasRenderingContext2D,
    ribbons: WaterRibbon[],
    ramp: { from: number; to: number; alpha: number; steps: number },
    color: string,
    strength: number,
  ): void {
    context.save();
    context.fillStyle = color;
    const span = ramp.to - ramp.from;
    for (let step = 0; step < ramp.steps; step += 1) {
      const from = ramp.from + (span * step) / ramp.steps;
      const to = ramp.from + (span * (step + 1)) / ramp.steps;
      const alpha = (ramp.alpha * (step + 0.5)) / ramp.steps;
      if (alpha <= 0) continue;

      const path = new Path2D();
      for (const ribbon of ribbons) {
        this.traceBand(path, ribbon.layout.flat, -from, -to, ribbon.layout.organic);
        this.traceBand(path, ribbon.layout.flat, from, to, ribbon.layout.organic);
      }
      context.globalAlpha = Math.max(0, Math.min(1, alpha * strength));
      context.fill(path);
    }
    context.restore();
  }

  /**
   * Крупные мягкие пятна тона вдоль русла.
   *
   * Пятна лежат под общей обрезкой русла и потому не выходят на берег. Без них
   * поперечный профиль выглядит слишком правильным: вода как залитая лента.
   */
  private paintMottle(
    context: CanvasRenderingContext2D,
    ribbons: WaterRibbon[],
    strength: number,
    scale: number,
  ): void {
    const screenWidth = this.averageWidth(ribbons) * scale;
    const config = MAP_LINE_WATER.mottle;
    const fade = this.smoothStep(config.minScreenWidth, config.fullScreenWidth, screenWidth);
    if (fade <= 0) return;

    for (const ribbon of ribbons) {
      for (const mottle of this.mottlesOf(ribbon)) {
        const alpha = Math.max(0, Math.min(1, mottle.alpha * fade * strength));
        if (alpha <= 0.003) continue;
        const sprite = this.mottleSpriteOf(mottle.color);
        if (sprite === null) continue;

        context.save();
        context.translate(mottle.x, mottle.y);
        context.rotate(mottle.angle);
        context.globalAlpha = alpha;
        context.drawImage(sprite, -mottle.length / 2, -mottle.width / 2, mottle.length, mottle.width);
        context.restore();
      }
    }
  }

  /** Тень только на стороне, откуда падает свет: она ложится на воду. */
  private paintBankShade(context: CanvasRenderingContext2D, ribbons: WaterRibbon[], strength: number): void {
    const config = MAP_LINE_WATER.bankShade;
    context.save();
    for (const ribbon of ribbons) {
      const flat = ribbon.layout.flat;
      const last = flat.points.length - 1;
      if (last < 1) continue;
      for (let start = 0; start < last; start += config.chunk) {
        const end = Math.min(last, start + config.chunk);
        const middle = Math.max(0, Math.min(last, Math.round((start + end) / 2)));
        const side = this.bankSide(flat);
        const amount = this.bankAmount(flat, middle);
        const alpha = config.alpha * amount * strength;
        if (alpha <= 0.004) continue;

        this.paintBankRamp(context, ribbon, start, end, config.inner, side, config.color, alpha);
      }
    }
    context.restore();
  }

  /**
   * Светлая отмель у берега, отвёрнутого от света.
   *
   * Без неё светлое мелководье идёт по обеим кромкам, русло выглядит трубой:
   * у реки один берег подмыт и тёмен, у другого поднимается отмель.
   */
  private paintPointBar(context: CanvasRenderingContext2D, ribbons: WaterRibbon[], strength: number): void {
    const config = MAP_LINE_WATER.bar;
    context.save();
    for (const ribbon of ribbons) {
      const flat = ribbon.layout.flat;
      const last = flat.points.length - 1;
      if (last < 1) continue;
      for (let start = 0; start < last; start += config.chunk) {
        const end = Math.min(last, start + config.chunk);
        const middle = Math.max(0, Math.min(last, Math.round((start + end) / 2)));
        const side = this.bankSide(flat);
        const amount = this.bankAmount(flat, middle);
        const alpha = config.alpha * amount * strength;
        if (alpha <= 0.004) continue;

        // Отмель — с противоположной стороны от тени.
        this.paintBankRamp(context, ribbon, start, end, config.inner, -side, config.color, alpha);
      }
    }
    context.restore();
  }

  /**
   * Полоса от доли `inner` до самой кромки: у края плотная, к середине тает.
   *
   * Градиент строится поперёк русла на весь его охват, а прозрачным стоит до
   * доли `inner`. Так полоса не получается отдельным кольцом и не зависит от
   * того, с какой стороны света лежит тень.
   */
  private paintBankRamp(
    context: CanvasRenderingContext2D,
    ribbon: WaterRibbon,
    start: number,
    end: number,
    inner: number,
    side: number,
    color: string,
    alpha: number,
  ): void {
    const flat = ribbon.layout.flat;
    const last = flat.points.length - 1;
    const from = Math.max(0, start);
    const to = Math.min(last, end);
    if (to - from < 1) return;

    const middle = Math.max(0, Math.min(last, Math.round((from + to) / 2)));
    const tangent = flat.tangents[middle] ?? [1, 0];
    const normal: MapPoint = [-tangent[1], tangent[0]];
    const halfWidth = Math.max(1, flat.widths[middle] ?? 1) / 2;
    const center = flat.points[middle];
    // Градиент идёт от противоположного берега к нужному: доля `inner` — это
    // середина между осевой и кромкой.
    const farBank: MapPoint = [
      center[0] - normal[0] * side * halfWidth,
      center[1] - normal[1] * side * halfWidth,
    ];
    const nearBank: MapPoint = [
      center[0] + normal[0] * side * halfWidth,
      center[1] + normal[1] * side * halfWidth,
    ];
    const gradient = context.createLinearGradient(farBank[0], farBank[1], nearBank[0], nearBank[1]);
    const startAt = Math.max(0, Math.min(1, (inner + 1) / 2));
    gradient.addColorStop(0, this.rgbaOf(color, 0));
    gradient.addColorStop(startAt, this.rgbaOf(color, 0));
    gradient.addColorStop(1, this.rgbaOf(color, 1));

    const path = new Path2D();
    this.traceRange(path, ribbon.layout.organic.edges, from, to);

    context.save();
    context.globalAlpha = alpha;
    context.fillStyle = gradient;
    context.fill(path);
    context.restore();
  }

  /**
   * Сторона тени постоянна на всю ленту: если выбирать её по каждому сэмплу,
   * на реке, текущей вдоль луча, знак перескакивает и тёмный берег меняется
   * посреди русла. Сумма нормалей даёт устойчивую сторону, как у света
   * сверху-слева: тень всегда на одном и том же берегу.
   */
  private bankSide(flat: RibbonFlat): number {
    const cached = this.sides.get(flat);
    if (cached !== undefined) return cached;

    let sum = 0;
    for (const tangent of flat.tangents) {
      const normal: MapPoint = [-tangent[1], tangent[0]];
      sum += normal[0] * WATER_LIGHT[0] + normal[1] * WATER_LIGHT[1];
    }
    const side = sum >= 0 ? 1 : -1;
    this.sides.set(flat, side);

    return side;
  }

  /**
   * Сила тени: у берега, вставшего к лучу боком, она слабее, но не исчезает —
   * иначе на длинных прямых участках вода снова становится симметричной.
   */
  private bankAmount(flat: RibbonFlat, index: number): number {
    const tangent = flat.tangents[index] ?? [1, 0];
    const normal: MapPoint = [-tangent[1], tangent[0]];
    const facing = normal[0] * WATER_LIGHT[0] + normal[1] * WATER_LIGHT[1];

    return 0.5 + 0.5 * Math.min(1, Math.abs(facing));
  }

  /**
   * Урез: тонкая тёмная нить по живому краю воды.
   *
   * Ширина задана в экранных px, поэтому на приближении нить остаётся нитью,
   * а не превращается в обводку. На общем виде урез гаснет: там он только
   * дробит кромку.
   */
  private paintContact(
    context: CanvasRenderingContext2D,
    ribbons: WaterRibbon[],
    strength: number,
    scale: number,
  ): void {
    const config = MAP_LINE_WATER.contact;
    const screenWidth = this.averageWidth(ribbons) * scale;
    const fade = this.smoothStep(config.minScreenWidth, config.fullScreenWidth, screenWidth);
    if (fade <= 0) return;

    const alpha = Math.max(0, Math.min(1, config.alpha * fade * strength));
    if (alpha <= 0.004) return;

    context.save();
    context.strokeStyle = config.color;
    context.lineWidth = config.width / Math.max(0.0001, scale);
    context.lineJoin = 'round';
    context.lineCap = 'round';
    context.globalAlpha = alpha;
    for (const ribbon of ribbons) {
      const last = ribbon.layout.flat.points.length - 1;
      if (last < 1) continue;
      const path = new Path2D();
      this.traceEdge(path, ribbon.layout.organic.edges.left, 0, last);
      this.traceEdge(path, ribbon.layout.organic.edges.right, 0, last);
      context.stroke(path);
    }
    context.restore();
  }

  /** `#rrggbb` с нужной альфой для стопов градиента. */
  private rgbaOf(color: string, alpha: number): string {
    const match = /^#([0-9a-fA-F]{6})$/.exec(color.trim());
    if (!match) return color;
    const value = Number.parseInt(match[1], 16);

    return `rgba(${(value >> 16) & 255}, ${(value >> 8) & 255}, ${value & 255}, ${alpha})`;
  }

  /** Контур заливки группы: им обрезаются пятна воды. */
  private traceWaterPath(context: CanvasRenderingContext2D, ribbons: WaterRibbon[]): void {
    const path = new Path2D();
    for (const ribbon of ribbons) {
      this.traceRange(path, ribbon.layout.organic.edges, 0, ribbon.layout.flat.points.length - 1);
    }
    context.beginPath();
    context.clip(path);
  }

  /** Детерминированные пятна тона на ленте. */
  private mottlesOf(ribbon: WaterRibbon): WaterMottle[] {
    const flat = ribbon.layout.flat;
    const cached = this.mottles.get(flat);
    if (cached !== undefined) return cached;

    const config = MAP_LINE_WATER.mottle;
    const total = flat.totalLength;
    if (total < 8 || flat.points.length < 2) {
      this.mottles.set(flat, []);

      return [];
    }

    const random = this.seededRandom((ribbon.line.id * 2246822519) >>> 0 || 1);
    const count = Math.max(2, Math.min(config.maxCount, Math.round(total / config.spacing)));
    const fade = Math.min(total * config.endFade, 56);
    const spots: WaterMottle[] = [];

    for (let index = 0; index < count; index += 1) {
      const distance = random() * total;
      const position = this.ribbon.positionAtDistance(flat, distance);
      const indexAt = Math.max(0, Math.min(flat.points.length - 1, Math.round(position)));
      const center = this.ribbon.centerPoint(flat, position);
      const tangent = flat.tangents[indexAt] ?? [1, 0];
      const normal: MapPoint = [-tangent[1], tangent[0]];
      const halfWidth = Math.max(1, flat.widths[indexAt] ?? 1) / 2;
      const shift = (random() * 1.2 - 0.6) * halfWidth;
      const envelope = Math.min(
        this.smoothStep(0, fade, distance),
        1 - this.smoothStep(total - fade, total, distance),
      );
      const alpha = (config.alpha.min + random() * (config.alpha.max - config.alpha.min)) * envelope;
      if (alpha <= 0.003) continue;

      spots.push({
        x: center[0] + normal[0] * shift,
        y: center[1] + normal[1] * shift,
        angle: Math.atan2(tangent[1], tangent[0]),
        length: halfWidth * (config.length.min + random() * (config.length.max - config.length.min)),
        width: halfWidth * (config.width.min + random() * (config.width.max - config.width.min)),
        color: random() < config.darkShare ? config.darkColor : config.lightColor,
        alpha,
      });
    }

    this.mottles.set(flat, spots);

    return spots;
  }

  /** Мягкий эллипс нужного цвета: к краю альфа сходит на нет. */
  private mottleSpriteOf(color: string): HTMLCanvasElement | null {
    const cached = this.mottleSprites.get(color);
    if (cached !== undefined) return cached;

    const size = 128;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) return null;
    const center = size / 2;
    const gradient = context.createRadialGradient(center, center, 0, center, center, center);
    gradient.addColorStop(0, this.rgbaOf(color, 1));
    gradient.addColorStop(0.55, this.rgbaOf(color, 1));
    gradient.addColorStop(0.85, this.rgbaOf(color, 0));
    gradient.addColorStop(1, this.rgbaOf(color, 0));
    context.fillStyle = gradient;
    context.fillRect(0, 0, size, size);
    this.mottleSprites.set(color, canvas);

    return canvas;
  }

  /**
   * Рябь вдоль течения.
   *
   * На общем плане русло уже — штрихи превратились бы в шум, поэтому они
   * плавно включаются только на близком масштабе. Геометрия штрихов не зависит
   * от зума: при перерисовке меняется лишь их видимость.
   */
  private paintRipples(
    context: CanvasRenderingContext2D,
    ribbons: WaterRibbon[],
    strength: number,
    scale: number,
  ): void {
    const screenWidth = this.averageWidth(ribbons) * scale;
    const config = MAP_LINE_WATER.ripples;
    const fade = this.smoothStep(config.minScreenWidth, config.fullScreenWidth, screenWidth);
    if (fade <= 0) return;

    context.save();
    for (const ribbon of ribbons) {
      for (const ripple of this.ripplesOf(ribbon)) {
        const alpha = Math.max(0, Math.min(1, ripple.alpha * fade * strength));
        if (alpha <= 0.004) continue;
        const core = this.pathOf(ripple.points);
        const halo = this.pathOf(ripple.halo);
        context.fillStyle = ripple.color;
        context.globalAlpha = alpha * config.halo.alpha;
        context.fill(halo);
        context.globalAlpha = alpha;
        context.fill(core);
      }
    }
    context.restore();
  }

  private pathOf(points: MapPoint[]): Path2D {
    const path = new Path2D();
    points.forEach((point, index) => {
      if (index === 0) path.moveTo(point[0], point[1]);
      else path.lineTo(point[0], point[1]);
    });
    path.closePath();

    return path;
  }

  private averageWidth(ribbons: WaterRibbon[]): number {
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

  /** Постоянная рябь ленты: раскладка детерминирована id и геометрией. */
  private ripplesOf(ribbon: WaterRibbon): RippleBand[] {
    const flat = ribbon.layout.flat;
    const cached = this.ripples.get(flat);
    if (cached !== undefined) return cached;

    const config = MAP_LINE_WATER.ripples;
    const total = flat.totalLength;
    if (total < 8 || flat.points.length < 2) {
      this.ripples.set(flat, []);

      return [];
    }

    const random = this.seededRandom((ribbon.line.id * 2654435761) >>> 0 || 1);
    const count = Math.max(2, Math.min(config.maxCount, Math.round(total / config.spacing)));
    const fade = Math.min(total * config.endFade, 48);
    const bands: RippleBand[] = [];

    for (let index = 0; index < count; index += 1) {
      const distance = random() * total;
      const position = this.ribbon.positionAtDistance(flat, distance);
      const centerIndex = Math.max(0, Math.min(flat.widths.length - 1, Math.round(position)));
      const halfWidth = Math.max(1, flat.widths[centerIndex] ?? 1) / 2;
      const length = halfWidth * (config.length.min + random() * (config.length.max - config.length.min));
      const thickness = halfWidth * (config.thickness.min + random() * (config.thickness.max - config.thickness.min));
      const lateral = random() * 1.4 - 0.7;
      const drift = (random() * 2 - 1) * config.drift;
      const bow = (random() * 2 - 1) * config.bow;
      const envelope = Math.min(
        this.smoothStep(0, fade, distance),
        1 - this.smoothStep(total - fade, total, distance),
      );
      const alpha = (config.alpha.min + random() * (config.alpha.max - config.alpha.min)) * envelope;
      if (alpha <= 0.004) continue;
      const points = this.rippleBand(flat, distance, length, lateral, drift, bow, thickness);
      if (points.points.length < 3) continue;

      bands.push({
        points: points.points,
        halo: points.halo,
        color: random() < config.shadeShare ? config.shadeColor : config.color,
        alpha,
      });
    }

    this.ripples.set(flat, bands);

    return bands;
  }

  /** Изогнутая вдоль русла полоса ряби: толщина тает к обоим концам. */
  private rippleBand(
    flat: RibbonFlat,
    distance: number,
    length: number,
    lateral: number,
    drift: number,
    bow: number,
    thickness: number,
  ): { points: MapPoint[]; halo: MapPoint[] } {
    const steps = 6;
    const inner: MapPoint[] = [];
    const outer: MapPoint[] = [];
    const haloInner: MapPoint[] = [];
    const haloOuter: MapPoint[] = [];
    const haloScale = MAP_LINE_WATER.ripples.halo.scale;
    for (let step = 0; step <= steps; step += 1) {
      const t = step / steps;
      const current = Math.max(0, Math.min(flat.totalLength, distance - length / 2 + length * t));
      const position = this.ribbon.positionAtDistance(flat, current);
      const index = Math.max(0, Math.min(flat.points.length - 1, Math.round(position)));
      const center = this.ribbon.centerPoint(flat, position);
      const tangent = flat.tangents[index] ?? [1, 0];
      const normal: MapPoint = [-tangent[1], tangent[0]];
      const halfWidth = Math.max(1, flat.widths[index] ?? 1) / 2;
      // Лёгкий снос и изгиб вдоль штриха: рябь не лежит идеально параллельно
      // осевой и не читается прямой царапиной.
      const shift = (lateral + drift * (t - 0.5) + bow * Math.sin(Math.PI * t)) * halfWidth;
      const half = (thickness * Math.sin(Math.PI * t)) / 2;
      const haloHalf = half * haloScale;
      inner.push([center[0] + normal[0] * (shift + half), center[1] + normal[1] * (shift + half)]);
      outer.push([center[0] + normal[0] * (shift - half), center[1] + normal[1] * (shift - half)]);
      haloInner.push([center[0] + normal[0] * (shift + haloHalf), center[1] + normal[1] * (shift + haloHalf)]);
      haloOuter.push([center[0] + normal[0] * (shift - haloHalf), center[1] + normal[1] * (shift - haloHalf)]);
    }

    return {
      points: [...inner, ...outer.reverse()],
      halo: [...haloInner, ...haloOuter.reverse()],
    };
  }

  /** Плавный переход 0..1 между двумя границами. */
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

  /** Край ленты куском: обводка без торцевых сечений. */
  private traceEdge(sink: PathSink, edge: MapPoint[], from: number, to: number): void {
    const points = this.sliceEdge(edge, from, to);
    if (points.length < 2) return;
    points.forEach((point, index) => {
      if (index === 0) sink.moveTo(point[0], point[1]);
      else sink.lineTo(point[0], point[1]);
    });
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
