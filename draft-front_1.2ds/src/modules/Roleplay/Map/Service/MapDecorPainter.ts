import type { MapDecorSymbol } from '@/modules/Roleplay/Map/Dto/MapAreaDecor';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import { MAP_DECOR_SYMBOL_SIZE } from '@/modules/Roleplay/Map/Constant/Map/MAP_DECOR';
import type { MapDecorPoint } from '@/modules/Roleplay/Map/Service/MapDecorService';
import { mixHex } from '@/modules/Roleplay/Map/Utils/color';

const TAU = Math.PI * 2;

/** Трава, жнивьё и пни — плоские символы, рисуются пачками под деревьями. */
const FLAT_ORDER: MapDecorSymbol[] = ['field', 'grass', 'stump'];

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
  /** Общее направление борозд области, радианы; 0 — вдоль оси X. */
  angle?: number;
  /** Контур области: борозды режутся по нему, а не по прямоугольнику. */
  clip?: Path2D;
  /** Вершины контура: по ним считается размах борозд. */
  polygon?: MapPoint[];
  /** Расстояние между бороздами, px мира. */
  rowStep?: number;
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
    // Жнивьё — это ряды борозд, а не отдельные штрихи: точки рассыпки стоят
    // на сетке, и штрих на точку читался палками, разбросанными по полю.
    // Борозды идут одной стороной на область и режутся её контуром.
    const clip = options.clip;
    const polygon = options.polygon;
    if (clip && polygon && polygon.length >= 3) {
      this.furrows(context, options, clip, polygon);

      return;
    }

    const tones = [0.38, 0.54];
    tones.forEach((depth, tone) => {
      context.strokeStyle = mixHex(options.color, '#3a3413', depth);
      context.lineWidth = Math.max(0.4, this.unit(options, options.points[0]) * 0.07);
      context.beginPath();
      for (const point of options.points) {
        if (point.variant % tones.length !== tone) continue;
        const unit = this.unit(options, point);
        const half = unit * (0.85 + (point.variant % 3) * 0.12);
        const angle = options.angle ?? 0;
        const start = rotate(-half, 0, angle);
        const end = rotate(half, 0, angle);
        context.moveTo(point.x + start[0], point.y + start[1]);
        context.lineTo(point.x + end[0], point.y + end[1]);
      }
      context.stroke();
    });
  }

  /** Ряды борозд через весь контур: чередование тона, поводок и разрывы. */
  private furrows(
    context: CanvasRenderingContext2D,
    options: MapDecorPaintOptions,
    clip: Path2D,
    polygon: MapPoint[],
  ): void {
    const angle = options.angle ?? 0;
    const dirX = Math.cos(angle);
    const dirY = Math.sin(angle);
    // Нормаль к борозде: по ней отсчитываются ряды.
    const normX = -dirY;
    const normY = dirX;

    let minT = Number.POSITIVE_INFINITY;
    let maxT = Number.NEGATIVE_INFINITY;
    let minS = Number.POSITIVE_INFINITY;
    let maxS = Number.NEGATIVE_INFINITY;
    for (const [x, y] of polygon) {
      const t = x * normX + y * normY;
      const s = x * dirX + y * dirY;
      if (t < minT) minT = t;
      if (t > maxT) maxT = t;
      if (s < minS) minS = s;
      if (s > maxS) maxS = s;
    }
    if (!Number.isFinite(minT) || maxT <= minT) return;

    const step = Math.max(4, Math.min(18, options.rowStep ?? 10));
    const tones = [mixHex(options.color, '#3a3413', 0.24), mixHex(options.color, '#6b5c2e', 0.1)];

    context.save();
    context.clip(clip);
    context.lineCap = 'round';
    context.lineWidth = Math.max(0.5, step * 0.13);
    // Ряды выходят за контур с запасом: лишнее срежет клип.
    const from = minS - step;
    const to = maxS + step;
    let row = 0;
    for (let t = minT + step * 0.5; t <= maxT; t += step, row += 1) {
      const random = seeded(row * 1.618 + 0.37);
      context.strokeStyle = tones[row % 2];
      context.setLineDash([step * (4 + random * 4), step * (0.08 + random * 0.16)]);
      context.lineDashOffset = random * step * 2;
      const x = normX * t;
      const y = normY * t;
      context.beginPath();
      context.moveTo(x + dirX * from, y + dirY * from);
      context.lineTo(x + dirX * to, y + dirY * to);
      context.stroke();
    }
    context.setLineDash([]);
    context.restore();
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

/** Детерминированная доля 0..1 из номера ряда: разрывы борозд не пляшут. */
function seeded(value: number): number {
  const x = Math.sin(value * 127.1) * 43758.5453;

  return x - Math.floor(x);
}

function rotate(x: number, y: number, angle: number): [number, number] {
  const cos = Math.cos(angle);
  const sin = Math.sin(angle);

  return [x * cos - y * sin, x * sin + y * cos];
}
