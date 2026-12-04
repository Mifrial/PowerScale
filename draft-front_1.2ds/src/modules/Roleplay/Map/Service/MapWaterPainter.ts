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

/** Готовый росчерк течения: мягкое вытянутое пятно вдоль русла. */
interface CurrentBand {
  x: number;
  y: number;
  angle: number;
  length: number;
  width: number;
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
 * Оформление воды: берег, мелководье, отмель, пятна тона, течение и урез.
 *
 * Всё считается от живой кромки ленты и не зависит от данных ширины. Берег,
 * пятна и росчерки включаются только на близком плане: на общем виде они
 * превращаются в шум, а не в текстуру.
 */
export class MapWaterPainter {
  /** Раскладка струй, пятен и берега зависит только от геометрии: считаем один раз. */
  private readonly currents = new WeakMap<RibbonFlat, CurrentBand[]>();
  private readonly mottles = new WeakMap<RibbonFlat, WaterMottle[]>();
  private readonly banks = new WeakMap<RibbonFlat, WaterMottle[]>();
  /** Сторона тени постоянна на ленту: считается один раз. */
  private readonly sides = new WeakMap<RibbonFlat, number>();
  /** Мягкие пятна по цвету: радиальный градиент нужного оттенка. */
  private readonly mottleSprites = new Map<string, HTMLCanvasElement>();

  constructor(private readonly ribbon: MapRibbonService) {}

  /**
   * Берег: неровные пятна сырой земли снаружи русла.
   *
   * Рисуются до заливки: вода ложится поверх внутренней части пятна. Пятна
   * длиннее шага и перекрываются, поэтому вдоль русла получается не отдельная
   * клякса, а влажная кромка с неровной внешней границей. Сплошная полоса
   * читалась тенью от фигуры, а не берегом.
   */
  paintBank(context: CanvasRenderingContext2D, ribbons: WaterRibbon[], strength: number, scale: number): void {
    const screenWidth = this.averageWidth(ribbons) * scale;
    const config = MAP_LINE_WATER.bank;
    const fade = this.smoothStep(config.minScreenWidth, config.fullScreenWidth, screenWidth);
    if (fade <= 0) return;

    for (const ribbon of ribbons) {
      for (const spot of this.banksOf(ribbon)) {
        const alpha = Math.max(0, Math.min(1, spot.alpha * fade * strength));
        if (alpha <= 0.003) continue;
        const sprite = this.mottleSpriteOf(spot.color);
        if (sprite === null) continue;

        context.save();
        context.translate(spot.x, spot.y);
        context.rotate(spot.angle);
        context.globalAlpha = alpha;
        context.drawImage(sprite, -spot.length / 2, -spot.width / 2, spot.length, spot.width);
        context.restore();
      }
    }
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

    this.paintCurrent(context, ribbons, strength, scale);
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

  /**
   * Светлая отмель у берега, отвёрнутого от света.
   *
   * Без неё светлое мелководье идёт по обеим кромкам, русло выглядит трубой:
   * у реки один берег подмыт, у другого поднимается отмель. Тёмной береговой
   * тени при этом нет: она давала воде абрис.
   */
  private paintPointBar(context: CanvasRenderingContext2D, ribbons: WaterRibbon[], strength: number): void {
    const config = MAP_LINE_WATER.bar;
    for (const ribbon of ribbons) {
      const flat = ribbon.layout.flat;
      if (flat.points.length < 2) continue;
      const alpha = config.alpha * this.averageBarAmount(flat) * strength;
      this.paintBankRamp(context, ribbon, config.inner, -this.bankSide(flat), config.color, alpha, config.steps);
    }
  }

  /**
   * Полоса от доли `inner` до самой кромки: у края плотная, к середине тает.
   *
   * Полоса рисуется продольными ступенями на всю длину ленты. Раньше она
   * собиралась из кусков по 8 сэмплов, и градиент в каждом куске строился по
   * своему сэмплу: на прямых участках шва не было, а на повороте направление
   * градиента менялось скачком, и поперёк русла появлялся видимый стык.
   */
  private paintBankRamp(
    context: CanvasRenderingContext2D,
    ribbon: WaterRibbon,
    inner: number,
    side: number,
    color: string,
    alpha: number,
    steps: number,
  ): void {
    const flat = ribbon.layout.flat;
    const organic = ribbon.layout.organic;
    if (flat.points.length < 2 || alpha <= 0.004 || steps < 1) return;

    const span = 1 - inner;
    if (span <= 0) return;

    context.save();
    context.fillStyle = color;
    for (let step = 0; step < steps; step += 1) {
      const from = inner + (span * step) / steps;
      const to = inner + (span * (step + 1)) / steps;
      const path = new Path2D();
      this.traceBand(path, flat, side * from, side * to, organic);
      context.globalAlpha = Math.max(0, Math.min(1, (alpha * (step + 1)) / steps));
      context.fill(path);
    }
    context.restore();
  }

  /**
   * Сторона отмели постоянна на всю ленту: если выбирать её по каждому
   * сэмплу, на реке, текущей вдоль луча, знак перескакивает и светлый берег
   * меняется посреди русла. Сумма нормалей даёт устойчивую сторону.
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
   * Сила отмели: у берега, вставшего к лучу боком, она слабее, но не
   * исчезает — иначе на длинных прямых участках вода снова становится
   * симметричной.
   */
  private bankAmount(flat: RibbonFlat, index: number): number {
    const tangent = flat.tangents[index] ?? [1, 0];
    const normal: MapPoint = [-tangent[1], tangent[0]];
    const facing = normal[0] * WATER_LIGHT[0] + normal[1] * WATER_LIGHT[1];

    return 0.5 + 0.5 * Math.min(1, Math.abs(facing));
  }

  /**
   * Средняя сила отмели по ленте: полоса рисуется на всю длину, поэтому сила
   * не может меняться от сэмпла к сэмплу — иначе на повороте снова появился
   * бы поперечный шов.
   */
  private averageBarAmount(flat: RibbonFlat): number {
    if (flat.tangents.length === 0) return 1;
    let sum = 0;
    for (let index = 0; index < flat.tangents.length; index += 1) {
      sum += this.bankAmount(flat, index);
    }

    return sum / flat.tangents.length;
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

  /** Детерминированные пятна берега по обе стороны русла. */
  private banksOf(ribbon: WaterRibbon): WaterMottle[] {
    const flat = ribbon.layout.flat;
    const cached = this.banks.get(flat);
    if (cached !== undefined) return cached;

    const config = MAP_LINE_WATER.bank;
    const total = flat.totalLength;
    if (total < 8 || flat.points.length < 2) {
      this.banks.set(flat, []);

      return [];
    }

    const random = this.seededRandom((ribbon.line.id * 3266489917) >>> 0 || 1);
    const count = Math.max(2, Math.min(config.maxCount, Math.round(total / config.spacing)));
    const fade = Math.min(total * config.endFade, 48);
    const spots: WaterMottle[] = [];
    const left = ribbon.layout.organic.edges.left;
    const right = ribbon.layout.organic.edges.right;

    for (let index = 0; index < count; index += 1) {
      const distance = random() * total;
      const position = this.ribbon.positionAtDistance(flat, distance);
      const indexAt = Math.max(0, Math.min(flat.points.length - 1, Math.round(position)));
      const tangent = flat.tangents[indexAt] ?? [1, 0];
      const normal: MapPoint = [-tangent[1], tangent[0]];
      const halfWidth = Math.max(1, flat.widths[indexAt] ?? 1) / 2;
      const envelope = Math.min(
        this.smoothStep(0, fade, distance),
        1 - this.smoothStep(total - fade, total, distance),
      );
      const angle = Math.atan2(tangent[1], tangent[0]);

      for (const side of [1, -1]) {
        const alpha = (config.alpha.min + random() * (config.alpha.max - config.alpha.min)) * envelope;
        if (alpha <= 0.003) continue;

        // Пятно вытянуто вдоль берега и сдвинуто наружу: внешняя половина
        // остаётся на траве, внутренняя уходит под заливку. Длина, ширина и
        // сила у берегов разные — иначе пятна шли бы зеркальными парами.
        const length = halfWidth * (config.length.min + random() * (config.length.max - config.length.min));
        const width = halfWidth * (config.width.min + random() * (config.width.max - config.width.min));
        const overlap = halfWidth * (config.overlap.min + random() * (config.overlap.max - config.overlap.min));
        const outward = width / 2 - overlap;
        const edge = side > 0 ? left : right;
        const point = this.ribbon.edgePoint(edge, position);
        spots.push({
          x: point[0] + normal[0] * side * outward,
          y: point[1] + normal[1] * side * outward,
          angle,
          length,
          width,
          color: config.color,
          alpha,
        });
      }
    }

    this.banks.set(flat, spots);

    return spots;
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
    gradient.addColorStop(0.4, this.rgbaOf(color, 0.72));
    gradient.addColorStop(0.72, this.rgbaOf(color, 0.24));
    gradient.addColorStop(1, this.rgbaOf(color, 0));
    context.fillStyle = gradient;
    context.fillRect(0, 0, size, size);
    this.mottleSprites.set(color, canvas);

    return canvas;
  }

  /**
   * Течение: длинные мягкие росчерки вдоль русла.
   *
   * Короткие случайные штрихи читались рябью, а не потоком: по ним не видно,
   * куда река течёт. Жёсткие полосы-полигоны вблизи выглядели царапинами,
   * поэтому росчерк — вытянутое мягкое пятно с растушёванными концами.
   * На общем плане русло уже — деталь превратилась бы в шум, поэтому она
   * плавно включается только на близком масштабе. Геометрия росчерков не
   * зависит от зума: при перерисовке меняется лишь их видимость.
   */
  private paintCurrent(
    context: CanvasRenderingContext2D,
    ribbons: WaterRibbon[],
    strength: number,
    scale: number,
  ): void {
    const screenWidth = this.averageWidth(ribbons) * scale;
    const config = MAP_LINE_WATER.current;
    const fade = this.smoothStep(config.minScreenWidth, config.fullScreenWidth, screenWidth);
    if (fade <= 0) return;

    for (const ribbon of ribbons) {
      for (const stream of this.streamsOf(ribbon)) {
        const alpha = Math.max(0, Math.min(1, stream.alpha * fade * strength));
        if (alpha <= 0.004) continue;
        const sprite = this.mottleSpriteOf(stream.color);
        if (sprite === null) continue;

        context.save();
        context.translate(stream.x, stream.y);
        context.rotate(stream.angle);
        context.globalAlpha = alpha;
        context.drawImage(sprite, -stream.length / 2, -stream.width / 2, stream.length, stream.width);
        context.restore();
      }
    }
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

  /** Постоянные росчерки ленты: раскладка детерминирована id и геометрией. */
  private streamsOf(ribbon: WaterRibbon): CurrentBand[] {
    const flat = ribbon.layout.flat;
    const cached = this.currents.get(flat);
    if (cached !== undefined) return cached;

    const config = MAP_LINE_WATER.current;
    const total = flat.totalLength;
    if (total < 8 || flat.points.length < 2) {
      this.currents.set(flat, []);

      return [];
    }

    const random = this.seededRandom((ribbon.line.id * 2654435761) >>> 0 || 1);
    const count = Math.max(2, Math.min(config.maxCount, Math.round(total / config.spacing)));
    const fade = Math.min(total * config.endFade, 48);
    const bands: CurrentBand[] = [];

    for (let index = 0; index < count; index += 1) {
      const distance = random() * total;
      const position = this.ribbon.positionAtDistance(flat, distance);
      const centerIndex = Math.max(0, Math.min(flat.widths.length - 1, Math.round(position)));
      const halfWidth = Math.max(1, flat.widths[centerIndex] ?? 1) / 2;
      const length = halfWidth * (config.length.min + random() * (config.length.max - config.length.min));
      const width = config.width.min + random() * (config.width.max - config.width.min);
      const lateral = random() * 1.5 - 0.75;
      const envelope = Math.min(
        this.smoothStep(0, fade, distance),
        1 - this.smoothStep(total - fade, total, distance),
      );
      const alpha = (config.alpha.min + random() * (config.alpha.max - config.alpha.min)) * envelope;
      if (alpha <= 0.004) continue;

      const center = this.ribbon.centerPoint(flat, position);
      const tangent = flat.tangents[centerIndex] ?? [1, 0];
      const normal: MapPoint = [-tangent[1], tangent[0]];
      // Росчерк лежит вдоль течения и смещён в сторону: они не должны идти
      // одной ниткой по осевой.
      const shift = lateral * halfWidth * 0.8;

      bands.push({
        x: center[0] + normal[0] * shift,
        y: center[1] + normal[1] * shift,
        angle: Math.atan2(tangent[1], tangent[0]),
        length,
        width,
        color: random() < config.shadeShare ? config.shadeColor : config.color,
        alpha,
      });
    }

    this.currents.set(flat, bands);

    return bands;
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
