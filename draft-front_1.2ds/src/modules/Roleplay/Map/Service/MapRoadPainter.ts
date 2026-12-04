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
import { parseHex, withAlpha } from '@/modules/Roleplay/Map/Utils/color';
import { seededRandom } from '@/modules/Roleplay/Map/Utils/seededRandom';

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

/** Полоса рваной кромки: доля ширины и размах её гуляния. */
interface RoadFringeBand {
  inner: number;
  outer: number;
  alpha: number;
  amplitude: number;
  wavelength: number;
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
  private readonly edgeSpots = new WeakMap<RibbonFlat, RoadSpot[]>();
  private readonly mottles = new WeakMap<RibbonFlat, RoadSpot[]>();
  private readonly grits = new WeakMap<RibbonFlat, RoadSpot[]>();
  private readonly stones = new WeakMap<RibbonFlat, RoadSpot[]>();
  /** Мягкие пятна, камни и зерно по цвету и варианту. */
  private readonly blobs = new Map<string, HTMLCanvasElement>();
  private readonly stoneSprites = new Map<string, HTMLCanvasElement>();
  private readonly grains = new Map<MapLineRoad, HTMLCanvasElement>();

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

  /**
   * Покрытие дороги.
   *
   * Тон (подложка) рисуется всегда, поэтому на общем виде и вблизи дорога
   * одного цвета; от зума зависит только мелкая фактура.
   */
  paint(
    context: CanvasRenderingContext2D,
    ribbons: RoadRibbon[],
    kind: MapLineRoad,
    strength: number,
    scale: number,
  ): void {
    const screenWidth = this.averageWidth(ribbons) * scale;
    const fade = this.smoothStep(MAP_LINE_ROAD.minScreenWidth, MAP_LINE_ROAD.fullScreenWidth, screenWidth);

    if (kind === 'paved') {
      if (!this.clipToRibbons(context, ribbons)) return;
      this.paintPaved(context, ribbons, fade, strength);
      context.restore();

      return;
    }

    // Грунт обрезается по расширенному контуру: распыление выходит за кромку,
    // но не уходит на соседние ленты. Внутренний save/restore гасит альфу
    // распыления, иначе она остаётся на контексте и глушит декор после дорог.
    if (!this.clipToRibbons(context, ribbons, MAP_LINE_ROAD.dirt.spray.clipGrow)) return;
    context.save();
    this.paintDirt(context, ribbons, fade, strength);
    context.restore();
    context.restore();
  }

  /** Грунт: распыление, земляная подложка, зерно, пятна и галька. */
  private paintDirt(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], fade: number, strength: number): void {
    const config = MAP_LINE_ROAD.dirt;
    const grain = this.grainPatternOf(context, 'dirt');
    // Распыление ложится первым: заливка перекрывает его изнутри, снаружи
    // остаётся пыль, уходящая в траву фактурой. Один проход на все ленты —
    // иначе распыление поздней ленты ложилось бы на покрытие ранней.
    for (const ribbon of ribbons) this.paintDirtSpray(context, ribbon, strength, grain);

    for (const ribbon of ribbons) {
      if (ribbon.layout.flat.points.length < 2) continue;
      const band = new Path2D();
      this.traceRaggedRoad(band, ribbon);
      context.fillStyle = config.base.color;
      context.globalAlpha = this.clampAlpha(config.base.alpha * strength);
      context.fill(band);
      if (grain !== null) {
        context.fillStyle = grain;
        context.globalAlpha = this.clampAlpha(strength);
        context.fill(band);
      }
    }
    if (fade <= 0) return;

    for (const ribbon of ribbons) {
      this.paintSpots(context, this.edgeSpotsOf(ribbon), strength * fade);
      this.paintSpots(context, this.mottlesOf(ribbon), fade * strength);
      this.paintSpots(context, this.gritsOf(ribbon), fade * strength);
    }
  }

  /**
   * Распыление грунта: пыль снаружи кромки.
   *
   * Не полоса цвета, а рваные слои зерна: на траву ложатся редкие земляные
   * крупинки. Внутренняя часть уходит под заливку, наружная тает в траве.
   */
  private paintDirtSpray(
    context: CanvasRenderingContext2D,
    ribbon: RoadRibbon,
    strength: number,
    grain: CanvasPattern | null,
  ): void {
    const config = MAP_LINE_ROAD.dirt.spray;
    if (grain === null || this.averageWidth([ribbon]) < config.minWorldWidth || strength <= 0) return;

    context.save();
    config.bands.forEach((band, index) => {
      for (const side of [1, -1]) {
        const path = new Path2D();
        this.traceRaggedBand(path, ribbon, side, band, index + 1);
        context.fillStyle = grain;
        context.globalAlpha = this.clampAlpha(band.alpha * strength);
        context.fill(path);
      }
    });
    context.restore();
  }

  /** Земля у кромки: пятна внахлёст через край ломают ровный силуэт. */
  private edgeSpotsOf(ribbon: RoadRibbon): RoadSpot[] {
    const flat = ribbon.layout.flat;
    const cached = this.edgeSpots.get(flat);
    if (cached !== undefined) return cached;

    const config = MAP_LINE_ROAD.dirt.edgeSpots;
    const total = flat.totalLength;
    if (total < 8 || flat.points.length < 2) {
      this.edgeSpots.set(flat, []);

      return [];
    }

    const random = seededRandom((ribbon.line.id * 1597334677) >>> 0 || 1);
    const count = Math.max(4, Math.min(config.maxCount, Math.round(total / config.spacing)));
    const spots: RoadSpot[] = [];

    for (let index = 0; index < count; index += 1) {
      const distance = random() * total;
      const envelope = this.envelopeAt(total, distance, config.endFade);
      const alpha = (config.alpha.min + random() * (config.alpha.max - config.alpha.min)) * envelope;
      if (alpha <= 0.004) continue;
      const side = random() < 0.5 ? -1 : 1;
      const ratio = config.lateral.min + random() * (config.lateral.max - config.lateral.min);
      const point = this.pointAt(ribbon, distance, side * ratio);
      const tangent = this.tangentAt(ribbon, distance);
      const size = config.size.min + random() * (config.size.max - config.size.min);
      const tone = random();
      const color = tone < 0.4 ? config.darkColor : tone < 0.8 ? config.midColor : config.lightColor;

      spots.push({
        x: point[0],
        y: point[1],
        angle: Math.atan2(tangent[1], tangent[0]) + (random() - 0.5) * 0.5,
        length: size * (1.2 + random() * 0.8),
        width: size * (0.8 + random() * 0.4),
        color,
        alpha,
        sprite: 'blob',
        variant: 0,
      });
    }

    this.edgeSpots.set(flat, spots);

    return spots;
  }

  /** Мостовая: тёмный раствор под светлыми камнями неровной кладки. */
  private paintPaved(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], fade: number, strength: number): void {
    const config = MAP_LINE_ROAD.paved;
    const grain = this.grainPatternOf(context, 'paved');
    for (const ribbon of ribbons) {
      if (ribbon.layout.flat.points.length < 2) continue;
      // Подложка нейтрализует цвет ленты: мостовая должна читаться камнем,
      // а не грунтом с белыми точками. Тон не зависит от зума.
      const band = this.bandOf(ribbon, -1, 1);
      context.fillStyle = config.base.color;
      context.globalAlpha = this.clampAlpha(config.base.alpha * strength);
      context.fill(band);
      context.fillStyle = config.mortar.color;
      context.globalAlpha = this.clampAlpha(config.mortar.alpha * strength);
      context.fill(band);
      if (grain !== null) {
        context.fillStyle = grain;
        context.globalAlpha = this.clampAlpha(strength);
        context.fill(band);
      }
    }
    if (fade <= 0) return;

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

    const random = seededRandom((ribbon.line.id * 374761393) >>> 0 || 1);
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

    const random = seededRandom((ribbon.line.id * 3266489917) >>> 0 || 1);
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
    const random = seededRandom((ribbon.line.id * 2654435761) >>> 0 || 1);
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

  /**
   * Заливка ленты с рваными кромками.
   *
   * Обе стороны гуляют независимо, поэтому край дороги — не линейка. Короткая
   * волна добавляет мелкий зубчик, длинная — плавный изгиб.
   */
  private traceRaggedRoad(sink: PathSink, ribbon: RoadRibbon): void {
    const flat = ribbon.layout.flat;
    if (flat.points.length < 2) return;
    const config = MAP_LINE_ROAD.dirt.edge;
    const total = flat.totalLength;
    const endFade = Math.min(total * 0.06, 40);
    const left: MapPoint[] = [];
    const right: MapPoint[] = [];
    const waveAt = (seed: number, distance: number, envelope: number): number =>
      ((this.valueNoise(seed, distance / config.wavelength) - 0.5) * 0.7 +
        (this.valueNoise(seed + 37, distance / (config.wavelength * 0.41)) - 0.5) * 0.3) *
      2 *
      config.amplitude *
      envelope;

    flat.points.forEach((point, index) => {
      const distance = flat.lengths[index] ?? 0;
      const envelope = Math.min(
        this.smoothStep(0, endFade, distance),
        1 - this.smoothStep(total - endFade, total, distance),
      );
      left.push(this.pointAt(ribbon, distance, 1 + waveAt(13, distance, envelope)));
      right.push(this.pointAt(ribbon, distance, -1 - waveAt(29, distance, envelope)));
    });

    left.forEach(([x, y], index) => {
      if (index === 0) sink.moveTo(x, y);
      else sink.lineTo(x, y);
    });
    for (let index = right.length - 1; index >= 0; index -= 1) {
      sink.lineTo(right[index][0], right[index][1]);
    }
    sink.closePath();
  }

  /** Полоса кромки: внутренний край по дороге, внешний гуляет по длине. */
  private traceRaggedBand(sink: PathSink, ribbon: RoadRibbon, side: number, band: RoadFringeBand, seed: number): void {
    const flat = ribbon.layout.flat;
    if (flat.points.length < 2) return;
    const total = flat.totalLength;
    const endFade = Math.min(total * 0.06, 40);
    const inner: MapPoint[] = [];
    const outer: MapPoint[] = [];

    flat.points.forEach((point, index) => {
      const distance = flat.lengths[index] ?? 0;
      const envelope = Math.min(
        this.smoothStep(0, endFade, distance),
        1 - this.smoothStep(total - endFade, total, distance),
      );
      const wave =
        (this.valueNoise(seed * 7919, distance / band.wavelength) - 0.5) * 0.7 +
        (this.valueNoise(seed * 7919 + 37, distance / (band.wavelength * 0.41)) - 0.5) * 0.3;
      const outerRatio = band.outer + wave * 2 * band.amplitude * envelope;
      inner.push(this.pointAt(ribbon, distance, side * band.inner));
      outer.push(this.pointAt(ribbon, distance, side * Math.max(band.inner + 0.04, outerRatio)));
    });

    inner.forEach(([x, y], index) => {
      if (index === 0) sink.moveTo(x, y);
      else sink.lineTo(x, y);
    });
    for (let index = outer.length - 1; index >= 0; index -= 1) {
      sink.lineTo(outer[index][0], outer[index][1]);
    }
    sink.closePath();
  }

  /** Гладкий шум 0..1 по длине: узлы через единицу, между ними — сглаживание. */
  private valueNoise(seed: number, position: number): number {
    const index = Math.floor(position);
    const t = position - index;
    const smooth = t * t * (3 - 2 * t);
    const start = this.hash01(seed, index);
    const end = this.hash01(seed, index + 1);

    return start + (end - start) * smooth;
  }

  private hash01(seed: number, index: number): number {
    let value = Math.imul(index ^ seed, 0x27d4eb2d);
    value ^= value >>> 15;
    value = Math.imul(value, 0x85ebca6b);
    value ^= value >>> 13;

    return (value >>> 0) / 4294967296;
  }

  /** Клип по объединённому контуру группы: фактура не уходит на соседние ленты. */
  private clipToRibbons(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], grow = 1): boolean {
    const path = new Path2D();
    let traced = false;
    for (const ribbon of ribbons) {
      const flat = ribbon.layout.flat;
      const last = flat.points.length - 1;
      if (last < 1) continue;
      if (grow === 1) {
        this.traceRange(path, ribbon.layout.organic.edges, 0, last);
      } else {
        // Распыление выходит за кромку: контур обрезки расширяется на ту же
        // величину, иначе рваный край снова срезается ровной линией.
        this.traceBand(path, flat, -grow, grow, ribbon.layout.organic);
      }
      traced = true;
    }
    if (!traced) return false;

    context.save();
    context.clip(path);

    return true;
  }

  /**
   * Зерно покрытия: бесшовный тайл гладкого шума в мировом масштабе.
   *
   * Ровная заливка рядом с шумной травой читается наклейкой; тайл даёт
   * дороге ту же многослойную фактуру, что и земля под ней. Координаты
   * мировые, поэтому при зуме зерно не перескакивает.
   */
  private grainPatternOf(context: CanvasRenderingContext2D, kind: MapLineRoad): CanvasPattern | null {
    const tile = this.grainOf(kind);
    if (tile === null) return null;
    const pattern = context.createPattern(tile, 'repeat');
    if (pattern === null) return null;
    // Тайл плотнее мира: 2 пикселя на мировую единицу. Иначе на 4× каждая
    // крупа растягивается в мягкое пятно и дорога выглядит расфокусом.
    if (typeof DOMMatrix !== 'undefined' && typeof pattern.setTransform === 'function') {
      pattern.setTransform(new DOMMatrix().scale(0.5));
    }

    return pattern;
  }

  private grainOf(kind: MapLineRoad): HTMLCanvasElement | null {
    const cached = this.grains.get(kind);
    if (cached !== undefined) return cached;
    const config = kind === 'paved' ? MAP_LINE_ROAD.paved.grain : MAP_LINE_ROAD.dirt.grain;
    const light = parseHex(config.lightColor);
    const dark = parseHex(config.darkColor);
    const litter = parseHex(config.litterColor);
    if (light === null || dark === null || litter === null) return null;

    const size = 1024;
    const smoothSize = 256;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) return null;

    const random = seededRandom(kind === 'paved' ? 0x51f3a7 : 0x2f6e2b1);
    const octaves: { grid: NoiseGrid; weight: number }[] = [
      { grid: createNoiseGrid(random, 12), weight: 0.05 },
      { grid: createNoiseGrid(random, 28), weight: 0.08 },
      { grid: createNoiseGrid(random, 64), weight: 0.12 },
      { grid: createNoiseGrid(random, 140), weight: 0.2 },
      { grid: createNoiseGrid(random, 300), weight: 0.25 },
      { grid: createNoiseGrid(random, 480), weight: 0.3 },
    ];
    // Гладкую часть считаем вчетверо мельче и растягиваем: она всё равно
    // размытая, а полный шум на 1024² стоил бы кадр при первом показе.
    const smooth = context.createImageData(smoothSize, smoothSize);
    const smoothData = smooth.data;
    const smoothStep = 1 / smoothSize;
    let smoothCursor = 0;
    for (let y = 0; y < smoothSize; y += 1) {
      for (let x = 0; x < smoothSize; x += 1) {
        let noise = 0;
        for (const octave of octaves) {
          const cells = octave.grid.cells;
          noise += sampleNoise(octave.grid, x * smoothStep * cells, y * smoothStep * cells) * octave.weight;
        }
        const delta = Math.max(-1, Math.min(1, (noise - 0.5) * config.contrast));
        const color = delta < -config.litterCut ? litter : delta < 0 ? dark : light;
        smoothData[smoothCursor] = color[0];
        smoothData[smoothCursor + 1] = color[1];
        smoothData[smoothCursor + 2] = color[2];
        smoothData[smoothCursor + 3] = Math.round(Math.min(config.max, Math.abs(delta) * config.gain) * 255);
        smoothCursor += 4;
      }
    }

    const image = context.createImageData(size, size);
    const data = image.data;
    const ratio = smoothSize / size;
    let cursor = 0;
    for (let y = 0; y < size; y += 1) {
      const sourceY = y * ratio;
      const y0 = Math.floor(sourceY);
      const y1 = (y0 + 1) % smoothSize;
      const ty = sourceY - y0;
      for (let x = 0; x < size; x += 1) {
        const sourceX = x * ratio;
        const x0 = Math.floor(sourceX);
        const x1 = (x0 + 1) % smoothSize;
        const tx = sourceX - x0;
        const a = (y0 * smoothSize + x0) * 4;
        const b = (y0 * smoothSize + x1) * 4;
        const c = (y1 * smoothSize + x0) * 4;
        const d = (y1 * smoothSize + x1) * 4;
        const w00 = (1 - tx) * (1 - ty);
        const w10 = tx * (1 - ty);
        const w01 = (1 - tx) * ty;
        const w11 = tx * ty;
        // Крупа: редкие одиночные пиксели. Гладкий шум на 4× размывается в
        // дымку, а дорога должна читаться землёй с зёрнами.
        const speck = pixelHash(x, y);
        let red = smoothData[a] * w00 + smoothData[b] * w10 + smoothData[c] * w01 + smoothData[d] * w11;
        let green =
          smoothData[a + 1] * w00 + smoothData[b + 1] * w10 + smoothData[c + 1] * w01 + smoothData[d + 1] * w11;
        let blue =
          smoothData[a + 2] * w00 + smoothData[b + 2] * w10 + smoothData[c + 2] * w01 + smoothData[d + 2] * w11;
        let alpha =
          smoothData[a + 3] * w00 + smoothData[b + 3] * w10 + smoothData[c + 3] * w01 + smoothData[d + 3] * w11;
        if (speck < config.speck.darkShare) {
          red = dark[0];
          green = dark[1];
          blue = dark[2];
          alpha = config.speck.darkAlpha * 255;
        } else if (speck > 1 - config.speck.lightShare) {
          red = light[0];
          green = light[1];
          blue = light[2];
          alpha = config.speck.lightAlpha * 255;
        }
        data[cursor] = red;
        data[cursor + 1] = green;
        data[cursor + 2] = blue;
        data[cursor + 3] = alpha;
        cursor += 4;
      }
    }
    context.putImageData(image, 0, 0);
    this.grains.set(kind, canvas);

    return canvas;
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
    gradient.addColorStop(0, withAlpha(color, 1));
    gradient.addColorStop(0.45, withAlpha(color, 0.7));
    gradient.addColorStop(0.75, withAlpha(color, 0.22));
    gradient.addColorStop(1, withAlpha(color, 0));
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
    const random = seededRandom(((variant + 1) * 7919 + 17) >>> 0 || 1);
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

interface NoiseGrid {
  cells: number;
  values: Float32Array;
}

/** Случайные значения в узлах решётки; одинаковое зерно даёт тот же тайл. */
function createNoiseGrid(random: () => number, cells: number): NoiseGrid {
  const values = new Float32Array(cells * cells);
  for (let index = 0; index < values.length; index += 1) values[index] = random();

  return { cells, values };
}

/** Гладкая выборка шума с заворотом координат: тайл сходится по краям. */
function sampleNoise(grid: NoiseGrid, x: number, y: number): number {
  const cells = grid.cells;
  const x0 = Math.floor(x) % cells;
  const y0 = Math.floor(y) % cells;
  const fx = x - Math.floor(x);
  const fy = y - Math.floor(y);
  const sx = fx * fx * (3 - 2 * fx);
  const sy = fy * fy * (3 - 2 * fy);
  const x1 = (x0 + 1) % cells;
  const y1 = (y0 + 1) % cells;
  const values = grid.values;
  const top = values[y0 * cells + x0] + (values[y0 * cells + x1] - values[y0 * cells + x0]) * sx;
  const bottom = values[y1 * cells + x0] + (values[y1 * cells + x1] - values[y1 * cells + x0]) * sx;

  return top + (bottom - top) * sy;
}

/** Детерминированный шум пикселя 0..1: крупа не зависит от кадра. */
function pixelHash(x: number, y: number): number {
  let hash = (x * 374761393 + y * 668265263) >>> 0;
  hash = Math.imul(hash ^ (hash >>> 13), 1274126177) >>> 0;

  return ((hash ^ (hash >>> 16)) >>> 0) / 4294967296;
}
