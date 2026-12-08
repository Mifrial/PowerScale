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
import type { MapDirtTexture } from '@/modules/Roleplay/Map/Service/MapDirtTexture';
import { mapDirtTexture } from '@/modules/Roleplay/Map/Service/Instance/mapDirtTexture';
import { seededRandom } from '@/modules/Roleplay/Map/Utils/seededRandom';

/** Лента, которой нужно дорожное оформление. */
export interface RoadRibbon {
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
  private readonly mottles = new WeakMap<RibbonFlat, RoadSpot[]>();
  private readonly grits = new WeakMap<RibbonFlat, RoadSpot[]>();
  private readonly stones = new WeakMap<RibbonFlat, RoadSpot[]>();
  private readonly crumbPaths = new WeakMap<RibbonFlat, Path2D | null>();

  constructor(
    private readonly ribbon: MapRibbonService,
    private readonly texture: MapDirtTexture = mapDirtTexture,
  ) {}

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
   * Крошка грунта по кромкам мостовой.
   *
   * Клочок — кусок того же грунта, что и дорожная подложка: заливается цветом
   * ленты и зерном дороги, поэтому читается землёй, а не плоским пятном.
   * Центр клочка спрятан под полотно, наружу торчит только его край: клочок
   * выползает из-под дороги. Обрезка по контуру полотна (even-odd) не даёт
   * крошке лечь на камень, даже если кусок заходит внутрь.
   */
  paintPavedCrumbs(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], strength: number): void {
    if (strength <= 0.004) return;
    const config = MAP_LINE_ROAD.paved.crumbs;
    const paths = ribbons.map((ribbon) => this.crumbPathOf(ribbon));
    if (paths.every((path) => path === null)) return;
    const pad = config.layers.reduce((reach, layer) => Math.max(reach, layer.radius[1] * 2 + layer.reach), 0) + 2;
    if (!this.clipOutsideRibbons(context, ribbons, pad)) return;

    const grain = this.texture.grainPattern(context, 'dirt');
    context.fillStyle = MAP_LINE_ROAD.dirt.base.color;
    context.globalAlpha = this.clampAlpha(config.alpha * strength);
    for (const path of paths) {
      if (path === null) continue;
      context.fill(path);
    }
    if (grain !== null) {
      context.fillStyle = grain;
      context.globalAlpha = this.clampAlpha(config.grain * strength);
      for (const path of paths) {
        if (path === null) continue;
        context.fill(path);
      }
    }
    context.restore();
  }

  /**
   * Тонкий бордер грунта по кромке мостовой.
   *
   * Идёт по живой кромке, а не по данным ширины, поэтому повторяет ту же
   * границу, что заливка и крошка. Ширина в px мира: у камня шов узкий.
   */
  paintPavedBorder(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], strength: number): void {
    const config = MAP_LINE_ROAD.paved.border;
    const alpha = this.clampAlpha(config.alpha * strength);
    if (alpha <= 0.004) return;

    const path = new Path2D();
    let traced = false;
    for (const ribbon of ribbons) {
      const flat = ribbon.layout.flat;
      if (flat.points.length < 2) continue;
      for (const side of [1, -1]) {
        // Шов лежит снаружи кромки: камень остаётся чистым, а трава получает
        // тонкую земляную линию вплотную к полотну.
        this.traceBand(path, flat, side, side * (1 + config.span), ribbon.layout.organic);
        traced = true;
      }
    }
    if (!traced) return;

    context.save();
    context.fillStyle = MAP_LINE_ROAD.dirt.base.color;
    context.globalAlpha = alpha;
    context.fill(path);
    context.restore();
  }

  /**
   * Пыль у кромки: градиент цвета грунта в обе стороны.
   *
   * От кромки к траве и к центру полотна плотность падает от максимума до
   * нуля. Каждый слой — узкая полоса между соседними долями ширины, поэтому
   * градиент повторяет изгибы дороги, а не режется прямой.
   */
  paintPavedDust(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], strength: number): void {
    const config = MAP_LINE_ROAD.paved.dust;
    const alpha = this.clampAlpha(config.alpha * strength);
    if (alpha <= 0.002) return;

    const steps = Math.max(1, Math.round(config.steps));
    context.save();
    context.fillStyle = MAP_LINE_ROAD.dirt.base.color;
    for (let step = 0; step < steps; step += 1) {
      const from = step / steps;
      const to = (step + 1) / steps;
      const path = new Path2D();
      let traced = false;
      for (const ribbon of ribbons) {
        const flat = ribbon.layout.flat;
        if (flat.points.length < 2) continue;
        for (const side of [1, -1]) {
          for (const direction of [1, -1]) {
            const inner = side * (1 + direction * config.width * from);
            const outer = side * (1 + direction * config.width * to);
            this.traceBand(path, flat, Math.min(inner, outer), Math.max(inner, outer), ribbon.layout.organic);
            traced = true;
          }
        }
      }
      if (!traced) continue;
      context.globalAlpha = alpha * (1 - (from + to) / 2);
      context.fill(path);
    }
    context.restore();
  }

  /**
   * Покрытие мостовой.
   *
   * Тон (подложка) рисуется всегда, поэтому на общем виде и вблизи дорога
   * одного цвета; от зума зависит только мелкая фактура. Грунт рисуется
   * послойно из `MapLinePainter`: у него нет жёсткой кромки.
   */
  paint(
    context: CanvasRenderingContext2D,
    ribbons: RoadRibbon[],
    kind: MapLineRoad,
    strength: number,
    scale: number,
  ): void {
    if (kind !== 'paved') return;
    const screenWidth = this.averageWidth(ribbons) * scale;
    const fade = this.smoothStep(MAP_LINE_ROAD.minScreenWidth, MAP_LINE_ROAD.fullScreenWidth, screenWidth);
    if (!this.clipToRibbons(context, ribbons)) return;
    this.paintPaved(context, ribbons, fade, strength);
    context.restore();
  }

  /**
   * Слой затухания грунта: полоса от осевой до доли `ratio`.
   *
   * Внешний край полосы гуляет по длине, поэтому изолинии прозрачности не
   * повторяют форму ленты. Слои рисуются от узкого к широкому: в ядре они
   * накапливаются, к краю остаются единицы — дорога тает, а не обрывается.
   */
  dirtLayerPath(ribbons: RoadRibbon[], ratio: number, seed: number): Path2D {
    const config = MAP_LINE_ROAD.dirt.fade;
    const path = new Path2D();
    // У каждого слоя своя волна: изолинии прозрачности пересекаются, поэтому
    // затухание не выглядит ровной градиентной полосой.
    const band: RoadFringeBand = {
      inner: 0,
      outer: ratio,
      amplitude: config.amplitude * (0.75 + ((seed * 0.11) % 0.5)),
      wavelength: config.wavelength * (0.7 + ((seed * 0.17) % 0.65)),
    };
    for (const ribbon of ribbons) {
      if (ribbon.layout.flat.points.length < 2) continue;
      for (const side of [1, -1]) this.traceRaggedBand(path, ribbon, side, band, seed);
    }

    return path;
  }

  /** Доли земли в одном слое: сумма слоёв даёт прежнюю плотность покрытия. */
  dirtAlphas(colorOpacity: number, strength: number): { color: number; base: number; grain: number } {
    const { steps } = MAP_LINE_ROAD.dirt.fade;
    const perLayer = (target: number): number => 1 - (1 - this.clampAlpha(target)) ** (1 / steps);

    return {
      color: perLayer(colorOpacity),
      base: perLayer(MAP_LINE_ROAD.dirt.base.alpha * strength),
      // Зерно само полупрозрачное: делим на число слоёв, чтобы накопление
      // вышло на прежнюю плотность, а не в сплошную крапину.
      grain: this.clampAlpha((strength * 1.2) / steps),
    };
  }

  /** Земляная подложка и зерно в одном слое затухания. */
  paintDirtSoil(context: CanvasRenderingContext2D, path: Path2D, alphas: { base: number; grain: number }): void {
    const config = MAP_LINE_ROAD.dirt;
    context.fillStyle = config.base.color;
    context.globalAlpha = this.clampAlpha(alphas.base);
    context.fill(path);
    const grain = this.texture.grainPattern(context, 'dirt');
    if (grain !== null) {
      context.fillStyle = grain;
      context.globalAlpha = this.clampAlpha(alphas.grain);
      context.fill(path);
    }
  }

  /** Пятна и галька внутри непрозрачного ядра: на затухании их не видно. */
  paintDirtDetails(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], strength: number): void {
    for (const ribbon of ribbons) {
      this.paintSpots(context, this.mottlesOf(ribbon), strength);
      this.paintSpots(context, this.gritsOf(ribbon), strength);
    }
  }

  /** Насколько дорога широка на экране: мелкая фактура на общем виде не нужна. */
  dirtDetailStrength(ribbons: RoadRibbon[], scale: number): number {
    const width = this.averageWidth(ribbons) * scale;

    return this.smoothStep(MAP_LINE_ROAD.minScreenWidth, MAP_LINE_ROAD.fullScreenWidth, width);
  }

  /** Мостовая: тёмный раствор под светлыми камнями неровной кладки. */
  private paintPaved(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], fade: number, strength: number): void {
    const config = MAP_LINE_ROAD.paved;
    const grain = this.texture.grainPattern(context, 'paved');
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
        spot.sprite === 'stone'
          ? this.texture.stoneSprite(spot.color, spot.variant)
          : this.texture.blobSprite(spot.color);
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

  /**
   * Путь крошки мостовой: клочки вдоль обеих кромок, спрятанные под полотно.
   *
   * Центр клочка заходит внутрь на долю радиуса, поэтому дорога перекрывает
   * его внутреннюю часть, а наружу торчит рваный край. Дальний отход
   * ограничен: у кромки гуще, дальше — реже. Форма считается радиальной
   * волной в мировых координатах, поэтому силуэт не зависит от зума и кадра.
   */
  private crumbPathOf(ribbon: RoadRibbon): Path2D | null {
    const flat = ribbon.layout.flat;
    const cached = this.crumbPaths.get(flat);
    if (cached !== undefined) return cached;

    const config = MAP_LINE_ROAD.paved.crumbs;
    const total = flat.totalLength;
    if (total < 12 || flat.points.length < 2) {
      this.crumbPaths.set(flat, null);

      return null;
    }

    const random = seededRandom((ribbon.line.id * 2246822519) >>> 0 || 1);
    const path = new Path2D();
    let traced = false;

    config.layers.forEach((layer, layerIndex) => {
      const perSide = Math.max(2, Math.ceil(Math.min(layer.max, Math.round((total * 2) / layer.spacing)) / 2));
      for (const side of [1, -1]) {
        // Стороны и слои идут со сдвигом: крошка не выстраивается напротив
        // друг друга и не читается пунктиром.
        const phase = (side === 1 ? 0.15 : 0.65) + layerIndex * 0.31;
        for (let index = 0; index < perSide; index += 1) {
          const share = (index + phase + random() * 0.4) / perSide;
          const distance = Math.max(0, Math.min(total, share * total));
          if (this.envelopeAt(total, distance, config.endFade / total) <= 0) continue;

          const radius = layer.radius[0] + random() * (layer.radius[1] - layer.radius[0]);
          const halfWidth = Math.max(1, this.halfWidthAt(ribbon, distance));
          // Минус — центр уходит под полотно; наружу торчит только край.
          const offset = -radius * config.tuck + random() ** 1.5 * layer.reach;
          const point = this.pointAt(ribbon, distance, side * (1 + offset / halfWidth));
          const tangent = this.tangentAt(ribbon, distance);
          this.traceCrumb(path, point, Math.atan2(tangent[1], tangent[0]), radius, random);
          traced = true;
        }
      }
    });

    const result = traced ? path : null;
    this.crumbPaths.set(flat, result);

    return result;
  }

  /** Один клочок: амёбовидный контур, вытянутый вдоль кромки. */
  private traceCrumb(
    sink: Pick<CanvasRenderingContext2D, 'moveTo' | 'lineTo' | 'closePath'>,
    center: MapPoint,
    angle: number,
    radius: number,
    random: () => number,
  ): void {
    const along = 1 + random() * 0.25;
    const across = 0.6 + random() * 0.25;
    const wave = 2 + Math.floor(random() * 2);
    const phaseA = random() * Math.PI * 2;
    const phaseB = random() * Math.PI * 2;
    const phaseC = random() * Math.PI * 2;
    const cos = Math.cos(angle);
    const sin = Math.sin(angle);
    const steps = 24;

    for (let index = 0; index <= steps; index += 1) {
      const turn = (index / steps) * Math.PI * 2;
      const bump =
        1 +
        0.18 * Math.sin(3 * turn + phaseA) +
        0.12 * Math.sin(wave * turn + phaseB) +
        0.07 * Math.sin((wave + 4) * turn + phaseC);
      const localX = Math.cos(turn) * radius * bump * along;
      const localY = Math.sin(turn) * radius * bump * across;
      const x = center[0] + localX * cos - localY * sin;
      const y = center[1] + localX * sin + localY * cos;
      if (index === 0) sink.moveTo(x, y);
      else sink.lineTo(x, y);
    }
    sink.closePath();
  }

  /** Половина ширины ленты на расстоянии: нужна для отступа крошки от кромки. */
  private halfWidthAt(ribbon: RoadRibbon, distance: number): number {
    const left = this.pointAt(ribbon, distance, -1);
    const right = this.pointAt(ribbon, distance, 1);

    return Math.hypot(left[0] - right[0], left[1] - right[1]) / 2;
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
   * Клип «всё, кроме полотна»: прямоугольник вокруг лент с вырезанными в нём
   * контурами дорог (even-odd).
   *
   * Нужен крошке: она лежит снаружи кромки, но её спрайт может залезть на
   * мостовую. Вырезанное полотно гарантирует, что на дорогу не попадёт ни
   * пикселя, без подгонки радиусов.
   */
  private clipOutsideRibbons(context: CanvasRenderingContext2D, ribbons: RoadRibbon[], pad: number): boolean {
    let minX = Infinity;
    let minY = Infinity;
    let maxX = -Infinity;
    let maxY = -Infinity;
    for (const ribbon of ribbons) {
      for (const edge of [ribbon.layout.organic.edges.left, ribbon.layout.organic.edges.right]) {
        for (const point of edge) {
          minX = Math.min(minX, point[0]);
          minY = Math.min(minY, point[1]);
          maxX = Math.max(maxX, point[0]);
          maxY = Math.max(maxY, point[1]);
        }
      }
    }
    if (!Number.isFinite(minX) || !Number.isFinite(minY)) return false;

    const path = new Path2D();
    path.moveTo(minX - pad, minY - pad);
    path.lineTo(maxX + pad, minY - pad);
    path.lineTo(maxX + pad, maxY + pad);
    path.lineTo(minX - pad, maxY + pad);
    path.closePath();
    for (const ribbon of ribbons) {
      const flat = ribbon.layout.flat;
      if (flat.points.length < 2) continue;
      this.traceBand(path, flat, -1, 1, ribbon.layout.organic);
    }

    context.save();
    context.clip(path, 'evenodd');

    return true;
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
