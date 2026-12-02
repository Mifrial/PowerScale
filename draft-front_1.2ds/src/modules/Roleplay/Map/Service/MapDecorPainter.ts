import type { MapDecorSymbol } from '@/modules/Roleplay/Map/Dto/MapAreaDecor';
import { MAP_DECOR_SYMBOL_SIZE } from '@/modules/Roleplay/Map/Constant/Map/MAP_DECOR';
import type { MapDecorPoint } from '@/modules/Roleplay/Map/Service/MapDecorService';
import { mixHex } from '@/modules/Roleplay/Map/Utils/color';

const TAU = Math.PI * 2;

/** Трава, жнивьё и пни — плоские символы, рисуются пачками под деревьями. */
const FLAT_ORDER: MapDecorSymbol[] = ['field', 'grass', 'stump', 'house'];

const TREE_TRUNK = mixHex('#7a5a3c', '#2c211a', 0.45);
const TREE_DEPTHS = [0.28, 0.42, 0.56, 0.7];
const PINE_DEPTHS = [0.3, 0.44, 0.58, 0.72];

/** Всё, что нужно painter'у для одного прохода декора. */
export interface MapDecorPaintOptions {
  points: MapDecorPoint[];
  /** Цвет области: символы выводятся из него. */
  color: string;
  /** Мировой размер, ниже которого символ не опускается: ~3 экранных px. */
  minSize: number;
}

/** Рисует рассыпку декора в статичном слое карты. */
export class MapDecorPainter {
  /** Точка входа: плоские символы пачками, деревья по одному от дальних к ближним. */
  paint(context: CanvasRenderingContext2D, options: MapDecorPaintOptions): void {
    if (options.points.length === 0) return;

    context.save();
    context.lineCap = 'round';
    context.lineJoin = 'round';

    const groups = new Map<MapDecorSymbol, MapDecorPoint[]>();
    for (const point of options.points) {
      const group = groups.get(point.kind);
      if (group) {
        group.push(point);
      } else {
        groups.set(point.kind, [point]);
      }
    }

    for (const kind of FLAT_ORDER) {
      const group = groups.get(kind);
      if (!group) continue;

      const layer = { ...options, points: group };
      if (kind === 'grass') {
        this.grass(context, layer);
      } else if (kind === 'field') {
        this.field(context, layer);
      } else if (kind === 'house') {
        this.houses(context, layer);
      } else {
        this.stump(context, layer);
      }
    }

    // Кроны, ели и сухостой — единый ряд по глубине: больший `y` ближе к
    // зрителю и рисуется позже, поэтому ближнее дерево перекрывает дальнее.
    const treeTones = TREE_DEPTHS.map((depth) => mixHex(options.color, '#16260f', depth));
    const pineTones = PINE_DEPTHS.map((depth) => mixHex(options.color, '#0f2412', depth));
    const deadTones = TREE_DEPTHS.map((depth) => mixHex(options.color, '#241f1a', depth));
    const trees = [...(groups.get('pine') ?? []), ...(groups.get('tree') ?? []), ...(groups.get('dead') ?? [])].sort(
      (left, right) => left.y - right.y,
    );
    // Каждое дерево целиком: ствол, затем крона. Так ближнее (больший `y`)
    // перекрывает дальнее, включая стволы, — без исключений по типу символа.
    for (const point of trees) {
      const layer = { ...options, points: [point] };
      if (point.kind === 'pine') {
        this.pine(context, layer, pineTones);
      } else if (point.kind === 'dead') {
        this.dead(context, layer, deadTones);
      } else {
        this.tree(context, layer, treeTones);
      }
    }

    context.restore();
  }

  private grass(context: CanvasRenderingContext2D, options: MapDecorPaintOptions): void {
    const tones = [0.38, 0.52, 0.66];
    const width = Math.max(0.45, this.unit(options, options.points[0]) * 0.085);
    tones.forEach((depth, tone) => {
      context.strokeStyle = mixHex(options.color, '#1d2c18', depth);
      context.lineWidth = width;
      context.beginPath();
      for (const point of options.points) {
        if (point.variant % tones.length !== tone) continue;
        const unit = this.unit(options, point);
        const blades = point.variant % 2 === 0 ? 3 : 4;
        for (let blade = 0; blade < blades; blade += 1) {
          const spread = (blade / Math.max(1, blades - 1) - 0.5) * 1.15 + point.angle;
          const length = unit * (0.5 + ((point.variant + blade) % 3) * 0.18);
          context.moveTo(point.x + Math.sin(spread) * unit * 0.08, point.y);
          context.lineTo(point.x + Math.sin(spread) * length, point.y - Math.cos(spread) * length);
        }
      }
      context.stroke();
    });
  }

  private tree(context: CanvasRenderingContext2D, options: MapDecorPaintOptions, tones: string[]): void {
    const point = options.points[0];
    const unit = this.unit(options, point);

    context.strokeStyle = TREE_TRUNK;
    context.lineWidth = Math.max(0.5, unit * 0.075);
    context.beginPath();
    context.moveTo(point.x, point.y);
    context.lineTo(point.x, point.y - unit * 0.45);
    context.stroke();

    context.fillStyle = tones[point.variant % tones.length];
    context.beginPath();
    treePath(context, point.x, point.y, unit, point.variant);
    context.fill();
  }

  private pine(context: CanvasRenderingContext2D, options: MapDecorPaintOptions, tones: string[]): void {
    const point = options.points[0];
    const unit = this.unit(options, point);

    context.strokeStyle = TREE_TRUNK;
    context.lineWidth = Math.max(0.5, unit * 0.07);
    context.beginPath();
    context.moveTo(point.x, point.y);
    context.lineTo(point.x, point.y - unit * 0.24);
    context.stroke();

    context.fillStyle = tones[point.variant % tones.length];
    context.beginPath();
    pinePath(context, point.x, point.y, unit, point.variant);
    context.fill();
  }

  private field(context: CanvasRenderingContext2D, options: MapDecorPaintOptions): void {
    const tones = [0.4, 0.55];
    tones.forEach((depth, tone) => {
      context.strokeStyle = mixHex(options.color, '#3a3413', depth);
      context.lineWidth = Math.max(0.4, this.unit(options, options.points[0]) * 0.07);
      context.beginPath();
      for (const point of options.points) {
        if (point.variant % tones.length !== tone) continue;
        const unit = this.unit(options, point);
        for (let row = 0; row < 2; row += 1) {
          const offsetY = row * unit * 0.34;
          const half = unit * 0.38;
          const angle = point.angle * 0.4;
          const start = rotate(-half, 0, angle);
          const end = rotate(half, 0, angle);
          context.moveTo(point.x + start[0], point.y + offsetY + start[1]);
          context.lineTo(point.x + end[0], point.y + offsetY + end[1]);
        }
      }
      context.stroke();
    });
  }

  /** Дома: плоские прямоугольники с коньком, пачками по тону. */
  private houses(context: CanvasRenderingContext2D, options: MapDecorPaintOptions): void {
    const tones = [0.3, 0.44, 0.58];
    for (let tone = 0; tone < tones.length; tone += 1) {
      context.fillStyle = mixHex(options.color, '#33251b', tones[tone]);
      context.beginPath();
      let any = false;
      for (const point of options.points) {
        if (point.variant % tones.length !== tone) continue;
        const unit = this.unit(options, point);
        const halfWidth = unit * 0.46;
        const halfHeight = unit * 0.3;
        const cos = Math.cos(point.angle);
        const sin = Math.sin(point.angle);
        for (let corner = 0; corner < 4; corner += 1) {
          const localX = (corner === 1 || corner === 2 ? 1 : -1) * halfWidth;
          const localY = (corner >= 2 ? 1 : -1) * halfHeight;
          const x = point.x + localX * cos - localY * sin;
          const y = point.y + localX * sin + localY * cos;
          if (corner === 0) context.moveTo(x, y);
          else context.lineTo(x, y);
        }
        context.closePath();
        any = true;
      }
      if (any) context.fill();
    }

    // Конёк чуть светлее крыши: на крупном зуме дома не выглядят плиткой.
    context.strokeStyle = mixHex(options.color, '#f4e9d4', 0.35);
    context.lineWidth = Math.max(0.25, this.unit(options, options.points[0]) * 0.05);
    context.beginPath();
    for (const point of options.points) {
      const unit = this.unit(options, point);
      const half = unit * 0.34;
      const cos = Math.cos(point.angle);
      const sin = Math.sin(point.angle);
      context.moveTo(point.x - half * cos, point.y - half * sin);
      context.lineTo(point.x + half * cos, point.y + half * sin);
    }
    context.stroke();
  }

  private stump(context: CanvasRenderingContext2D, options: MapDecorPaintOptions): void {
    const tones = [0.45, 0.62];
    for (const point of options.points) {
      const tone = tones[point.variant % tones.length];
      const unit = this.unit(options, point);
      context.fillStyle = mixHex(options.color, '#4a3524', tone);
      context.beginPath();
      context.ellipse(point.x, point.y, unit * 0.18, unit * 0.1, point.angle, 0, TAU);
      context.fill();
      context.strokeStyle = mixHex(options.color, '#241a12', 0.55);
      context.lineWidth = Math.max(0.35, unit * 0.04);
      context.beginPath();
      context.ellipse(point.x, point.y - unit * 0.02, unit * 0.11, unit * 0.06, point.angle, 0, TAU);
      context.stroke();
    }
  }

  private dead(context: CanvasRenderingContext2D, options: MapDecorPaintOptions, tones: string[]): void {
    const point = options.points[0];
    const unit = this.unit(options, point);
    context.strokeStyle = mixHex(options.color, '#2a241f', 0.55);
    context.lineWidth = Math.max(0.5, unit * 0.06);
    context.beginPath();
    context.moveTo(point.x, point.y);
    context.lineTo(point.x, point.y - unit * 0.6);
    context.moveTo(point.x, point.y - unit * 0.34);
    context.lineTo(point.x - unit * 0.2, point.y - unit * 0.55);
    context.moveTo(point.x, point.y - unit * 0.45);
    context.lineTo(point.x + unit * 0.18, point.y - unit * 0.66);
    context.stroke();
    context.fillStyle = tones[point.variant % tones.length];
    context.beginPath();
    context.arc(point.x, point.y - unit * 0.6, unit * 0.07, 0, TAU);
    context.fill();
  }

  private unit(options: MapDecorPaintOptions, point: MapDecorPoint): number {
    const base = Math.max(MAP_DECOR_SYMBOL_SIZE[point.kind], options.minSize);

    return base * point.size;
  }
}

/** Крона: три-четыре круга, собранные в один путь. */
function treePath(context: CanvasRenderingContext2D, x: number, y: number, unit: number, variant: number): void {
  const radius = unit * 0.3;
  const top = y - unit * 0.55;
  circlePath(context, x, top, radius);
  circlePath(context, x - radius * 0.85, top + radius * 0.6, radius * 0.72);
  circlePath(context, x + radius * 0.85, top + radius * 0.55, radius * 0.7);
  if (variant % 2 === 0) {
    circlePath(context, x + radius * 0.15, top - radius * 0.55, radius * 0.55);
  }
}

/** Ель: три-четыре яруса треугольников. */
function pinePath(context: CanvasRenderingContext2D, x: number, y: number, unit: number, variant: number): void {
  const tiers = variant % 2 === 0 ? 3 : 4;
  for (let tier = 0; tier < tiers; tier += 1) {
    const baseY = y - unit * (0.16 + tier * 0.19);
    const tipY = baseY - unit * 0.34;
    const half = unit * (0.3 - tier * 0.045);
    context.moveTo(x - half, baseY);
    context.lineTo(x, tipY);
    context.lineTo(x + half, baseY);
    context.closePath();
  }
}

function circlePath(context: CanvasRenderingContext2D, x: number, y: number, radius: number): void {
  context.moveTo(x + radius, y);
  context.arc(x, y, radius, 0, TAU);
}

function rotate(x: number, y: number, angle: number): [number, number] {
  const cos = Math.cos(angle);
  const sin = Math.sin(angle);

  return [x * cos - y * sin, x * sin + y * cos];
}
