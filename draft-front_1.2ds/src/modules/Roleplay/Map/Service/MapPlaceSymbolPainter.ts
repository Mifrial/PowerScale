import type { MapPlaceSymbolHouse } from '@/modules/Roleplay/Map/Dto/MapPlaceSymbolLayout';
import type { MapPlaceSymbolLayout } from '@/modules/Roleplay/Map/Dto/MapPlaceSymbolLayout';
import type { MapPlaceKind } from '@/modules/Roleplay/Map/Constant/Map/MAP_PLACE_SYMBOL';
import type { MapPlaceLod } from '@/modules/Roleplay/Map/Constant/Map/MAP_PLACE_SYMBOL';
import { placeSymbolLayout, wallPoint } from '@/modules/Roleplay/Map/Service/MapPlaceSymbolLayout';

const TAU = Math.PI * 2;
/** Поля вокруг знака в долях ширины: сверху больше — там башни и флажок. */
const PAD_X = 0.12;
const PAD_TOP = 0.56;
const PAD_BOTTOM = 0.2;
/** Ограничение кэша: знаков на карте десятки, а не тысячи. */
const CACHE_LIMIT = 64;
/** Силуэт мельче полного знака: он живёт на мелком пятне. */
const SILHOUETTE_SCALE = 0.62;

const STONE = {
  top: '#e2dac8',
  topLight: '#f2ede1',
  face: '#a89a84',
  faceDark: '#7d705e',
  rim: 'rgba(54, 44, 33, 0.75)',
} as const;
const TOWER_ROOFS = [
  { light: '#9c5a43', dark: '#6b3a2b' },
  { light: '#7d6b57', dark: '#5a4b3b' },
] as const;
const ROOFS = [
  { light: '#b04a33', dark: '#80301f' },
  { light: '#8a6238', dark: '#5f4224' },
  { light: '#b8944e', dark: '#8a6c36' },
] as const;
const PLASTER = '#e8dcc4';
const PLASTER_SHADE = '#c4b69c';
const INK = 'rgba(45, 38, 31, 0.5)';
const GATE_DARK = 'rgba(38, 31, 25, 0.78)';
const FLAG = '#b4483a';

export interface MapPlaceSymbolPaintOptions {
  kind: MapPlaceKind;
  /** Зерно раскладки: у каждого места свой рисунок. */
  seed: number;
  /** Ширина знака на экране, CSS-пиксели. */
  width: number;
  dpr: number;
  lod: Exclude<MapPlaceLod, 'dot'>;
}

/**
 * Рисует знак места в 2.5D-манере карты: объект стоит на точке основания,
 * тянется вверх, свет сверху-слева, тень под основанием.
 *
 * Знак экранный, поэтому раскладывается один раз и кэшируется по составу;
 * кадры панорамы только копируют готовую картинку.
 */
export class MapPlaceSymbolPainter {
  private readonly cache = new Map<string, HTMLCanvasElement>();

  /** Ставит знак так, чтобы центр основания пришёлся в точку. */
  paint(context: CanvasRenderingContext2D, point: { x: number; y: number }, options: MapPlaceSymbolPaintOptions): void {
    const dpr = Math.min(3, Math.max(1, options.dpr));
    const width = options.lod === 'silhouette' ? options.width * SILHOUETTE_SCALE : options.width;
    const key = `${options.kind}:${options.seed}:${options.width}:${dpr}:${options.lod}`;
    let layer = this.cache.get(key);
    if (!layer) {
      layer = this.render({ ...options, width, dpr });
      this.cache.set(key, layer);
      if (this.cache.size > CACHE_LIMIT) {
        const oldest = this.cache.keys().next().value;
        if (oldest !== undefined) this.cache.delete(oldest);
      }
    }
    const cssWidth = width * (1 + PAD_X * 2);
    const cssHeight = width * (PAD_TOP + PAD_BOTTOM);
    context.drawImage(layer, point.x - cssWidth / 2, point.y - width * PAD_TOP, cssWidth, cssHeight);
  }

  /** Сбрасывает кэш: нужен после смены DPR или палитры. */
  clear(): void {
    this.cache.clear();
  }

  private render(options: MapPlaceSymbolPaintOptions): HTMLCanvasElement {
    const width = options.width;
    const cssWidth = width * (1 + PAD_X * 2);
    const cssHeight = width * (PAD_TOP + PAD_BOTTOM);
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(cssWidth * options.dpr));
    canvas.height = Math.max(1, Math.round(cssHeight * options.dpr));
    const context = canvas.getContext('2d');
    if (!context) return canvas;
    context.setTransform(options.dpr, 0, 0, options.dpr, 0, 0);
    context.translate(cssWidth / 2, width * PAD_TOP);
    context.lineJoin = 'round';
    context.lineCap = 'round';
    if (options.lod === 'silhouette') {
      drawSilhouette(context, width, options.kind);
    } else {
      drawFull(context, width, placeSymbolLayout(options.kind, options.seed));
    }

    return canvas;
  }
}

function drawFull(context: CanvasRenderingContext2D, width: number, layout: MapPlaceSymbolLayout): void {
  drawShadow(context, width);
  if (layout.wall) {
    drawWallTop(context, width, layout);
    drawCourtyard(context, width, layout);
    for (const tower of layout.towers) {
      if (tower.y < 0) drawTower(context, width, tower);
    }
  }
  if (layout.keep) drawKeep(context, width, layout.keep);
  for (const house of layout.houses) drawHouse(context, width, house);
  if (layout.wall) {
    drawWallFace(context, width, layout);
    drawGate(context, width, layout);
    for (const tower of layout.towers) {
      if (tower.y >= 0) drawTower(context, width, tower);
    }
  }
}

/** Контур стены в экранных координатах: один проход по дуге. */
function traceWall(
  context: CanvasRenderingContext2D,
  wall: NonNullable<MapPlaceSymbolLayout['wall']>,
  width: number,
  side: 'outer' | 'inner',
  from: number,
  to: number,
  samples: number,
): void {
  for (let index = 0; index <= samples; index += 1) {
    const angle = from + ((to - from) * index) / samples;
    const point = wallPoint(wall, angle, side);
    if (index === 0) context.moveTo(point.x * width, point.y * width);
    else context.lineTo(point.x * width, point.y * width);
  }
}

/** Двор: чуть более тёплая площадка внутри стены, чтобы город не пустовал. */
function drawCourtyard(context: CanvasRenderingContext2D, width: number, layout: MapPlaceSymbolLayout): void {
  const wall = layout.wall;
  if (!wall) return;
  context.fillStyle = 'rgba(216, 203, 178, 0.55)';
  context.beginPath();
  traceWall(context, wall, width, 'inner', 0, TAU, 64);
  context.closePath();
  context.fill();
}

/** Мягкая тень под основанием: знак «стоит» на местности, а не висит. */
function drawShadow(context: CanvasRenderingContext2D, width: number): void {
  context.fillStyle = 'rgba(36, 29, 22, 0.1)';
  context.beginPath();
  context.ellipse(0, width * 0.02, width * 0.47, width * 0.18, 0, 0, TAU);
  context.fill();
  context.fillStyle = 'rgba(36, 29, 22, 0.12)';
  context.beginPath();
  context.ellipse(0, width * 0.005, width * 0.43, width * 0.16, 0, 0, TAU);
  context.fill();
}

function drawWallTop(context: CanvasRenderingContext2D, width: number, layout: MapPlaceSymbolLayout): void {
  const wall = layout.wall;
  if (!wall) return;
  const start = Math.PI / 2 + wall.gate;
  const end = Math.PI / 2 - wall.gate + TAU;
  context.beginPath();
  traceWall(context, wall, width, 'outer', start, end, 64);
  traceWall(context, wall, width, 'inner', end, start, 64);
  context.closePath();
  context.fillStyle = STONE.top;
  context.fill('evenodd');
  context.strokeStyle = STONE.rim;
  context.lineWidth = Math.max(0.8, width * 0.018);
  context.stroke();
  // Блик по дальней кромке: у стены появляется верхняя плоскость.
  context.strokeStyle = STONE.topLight;
  context.lineWidth = Math.max(0.5, width * 0.012);
  context.beginPath();
  traceWall(context, wall, width, 'outer', Math.PI * 1.05, Math.PI * 1.95, 24);
  context.stroke();
}

/** Передняя плоскость стены: контур, выдавленный вниз, с разрывом ворот. */
function drawWallFace(context: CanvasRenderingContext2D, width: number, layout: MapPlaceSymbolLayout): void {
  const wall = layout.wall;
  if (!wall) return;
  const height = wall.height * width;
  const gap = wall.gate;
  const ranges: [number, number][] =
    gap > 0
      ? [
          [0, Math.PI / 2 - gap],
          [Math.PI / 2 + gap, Math.PI],
        ]
      : [[0, Math.PI]];
  const gradient = context.createLinearGradient(0, -width * wall.ry, 0, width * wall.ry + height);
  gradient.addColorStop(0, STONE.face);
  gradient.addColorStop(1, STONE.faceDark);
  for (const [from, to] of ranges) {
    context.beginPath();
    traceWall(context, wall, width, 'outer', from, to, 18);
    for (let index = 18; index >= 0; index -= 1) {
      const angle = from + ((to - from) * index) / 18;
      const point = wallPoint(wall, angle, 'outer');
      context.lineTo(point.x * width, point.y * width + height);
    }
    context.closePath();
    context.fillStyle = gradient;
    context.fill();
    context.strokeStyle = STONE.rim;
    context.lineWidth = Math.max(0.5, width * 0.012);
    context.stroke();
  }
}

/** Проём ворот: тёмный порог между краями разрыва. */
function drawGate(context: CanvasRenderingContext2D, width: number, layout: MapPlaceSymbolLayout): void {
  const wall = layout.wall;
  if (!wall) return;
  const left = wallPoint(wall, Math.PI / 2 - wall.gate, 'outer');
  const right = wallPoint(wall, Math.PI / 2 + wall.gate, 'outer');
  const bottom = wall.height * width * 1.05;
  context.fillStyle = GATE_DARK;
  context.beginPath();
  context.moveTo(left.x * width, left.y * width);
  context.lineTo(right.x * width, right.y * width);
  context.lineTo(right.x * width, right.y * width + bottom);
  context.lineTo(left.x * width, left.y * width + bottom);
  context.closePath();
  context.fill();
}

function drawTower(
  context: CanvasRenderingContext2D,
  width: number,
  tower: MapPlaceSymbolLayout['towers'][number],
): void {
  const w = tower.width * width;
  const h = tower.height * width;
  const x = tower.x * width;
  const y = tower.y * width;
  context.fillStyle = STONE.face;
  context.beginPath();
  context.rect(x - w / 2, y - h, w, h);
  context.fill();
  context.fillStyle = STONE.top;
  context.beginPath();
  context.rect(x - w / 2, y - h, w * 0.42, h);
  context.fill();
  context.strokeStyle = STONE.rim;
  context.lineWidth = Math.max(0.4, width * 0.01);
  context.strokeRect(x - w / 2, y - h, w, h);
  context.fillStyle = STONE.topLight;
  context.beginPath();
  context.ellipse(x, y - h, w / 2, w * 0.22, 0, 0, TAU);
  context.fill();
  context.stroke();
  if (!tower.roof) {
    context.fillStyle = STONE.topLight;
    for (let notch = -1; notch <= 1; notch += 1) {
      context.fillRect(x + notch * w * 0.3 - w * 0.09, y - h - w * 0.12, w * 0.18, w * 0.12);
    }

    return;
  }
  const roof = TOWER_ROOFS[tower.gate ? 0 : 1];
  context.fillStyle = roof.light;
  context.beginPath();
  context.moveTo(x - w * 0.78, y - h - w * 0.06);
  context.lineTo(x + w * 0.78, y - h - w * 0.06);
  context.lineTo(x, y - h - w * 1.3);
  context.closePath();
  context.fill();
  context.stroke();
  context.fillStyle = roof.dark;
  context.beginPath();
  context.moveTo(x, y - h - w * 1.3);
  context.lineTo(x + w * 0.78, y - h - w * 0.06);
  context.lineTo(x + w * 0.24, y - h - w * 0.06);
  context.closePath();
  context.fill();
}

function drawKeep(
  context: CanvasRenderingContext2D,
  width: number,
  keep: NonNullable<MapPlaceSymbolLayout['keep']>,
): void {
  const w = keep.width * width;
  const h = keep.height * width;
  const x = keep.x * width;
  const y = keep.y * width;
  context.fillStyle = STONE.top;
  context.beginPath();
  context.rect(x - w / 2, y - h, w, h);
  context.fill();
  context.strokeStyle = STONE.rim;
  context.lineWidth = Math.max(0.4, width * 0.01);
  context.strokeRect(x - w / 2, y - h, w, h);
  context.fillStyle = STONE.face;
  context.beginPath();
  context.rect(x + w * 0.06, y - h, w * 0.44, h);
  context.fill();
  context.fillStyle = STONE.topLight;
  context.beginPath();
  context.ellipse(x, y - h, w / 2, w * 0.2, 0, 0, TAU);
  context.fill();
  context.stroke();
  const roof = ROOFS[0];
  context.fillStyle = roof.light;
  context.beginPath();
  context.moveTo(x - w * 0.72, y - h);
  context.lineTo(x + w * 0.72, y - h);
  context.lineTo(x, y - h - w * 0.95);
  context.closePath();
  context.fill();
  context.stroke();
  context.fillStyle = roof.dark;
  context.beginPath();
  context.moveTo(x, y - h - w * 0.95);
  context.lineTo(x + w * 0.72, y - h);
  context.lineTo(x + w * 0.2, y - h);
  context.closePath();
  context.fill();
  context.strokeStyle = 'rgba(45, 38, 31, 0.8)';
  context.lineWidth = Math.max(0.5, width * 0.01);
  const top = y - h - w * 0.95;
  context.beginPath();
  context.moveTo(x, top);
  context.lineTo(x, top - w * 0.6);
  context.stroke();
  context.fillStyle = FLAG;
  context.beginPath();
  context.moveTo(x, top - w * 0.6);
  context.lineTo(x + w * 0.55, top - w * 0.46);
  context.lineTo(x, top - w * 0.3);
  context.closePath();
  context.fill();
}

function drawHouse(context: CanvasRenderingContext2D, width: number, house: MapPlaceSymbolHouse): void {
  const w = house.width * width;
  const h = house.height * width;
  const x = house.x * width;
  const y = house.y * width;
  const facade = h * 0.58;
  const roofHeight = h * 0.42;
  const roof = ROOFS[house.tone % ROOFS.length];
  context.fillStyle = PLASTER;
  context.beginPath();
  context.rect(x - w / 2, y - facade, w, facade);
  context.fill();
  context.fillStyle = PLASTER_SHADE;
  context.beginPath();
  context.rect(x + w * 0.16, y - facade, w * 0.34, facade);
  context.fill();
  context.fillStyle = roof.light;
  context.beginPath();
  context.moveTo(x - w * 0.6, y - facade);
  context.lineTo(x + w * 0.6, y - facade);
  context.lineTo(x, y - facade - roofHeight);
  context.closePath();
  context.fill();
  context.fillStyle = roof.dark;
  context.beginPath();
  context.moveTo(x, y - facade - roofHeight);
  context.lineTo(x + w * 0.6, y - facade);
  context.lineTo(x + w * 0.12, y - facade);
  context.closePath();
  context.fill();
  // Дверной проём: на 60 px дом читается домом именно по нему.
  context.fillStyle = 'rgba(62, 50, 38, 0.7)';
  context.fillRect(x - w * 0.12, y - facade * 0.55, w * 0.24, facade * 0.55);
  context.strokeStyle = INK;
  context.lineWidth = Math.max(0.35, width * 0.008);
  context.strokeRect(x - w / 2, y - facade, w, facade);
  context.beginPath();
  context.moveTo(x - w * 0.6, y - facade);
  context.lineTo(x + w * 0.6, y - facade);
  context.stroke();
}

/** Силуэт для среднего зума: стена, крыши и донжон без деталей. */
function drawSilhouette(context: CanvasRenderingContext2D, width: number, kind: MapPlaceKind): void {
  drawShadow(context, width);
  const layout = placeSymbolLayout(kind, 7);
  if (layout.wall) {
    context.fillStyle = STONE.face;
    context.beginPath();
    traceWall(context, layout.wall, width, 'outer', 0, TAU, 48);
    context.closePath();
    context.fill();
    context.fillStyle = STONE.top;
    context.beginPath();
    traceWall(context, layout.wall, width, 'inner', 0, TAU, 48);
    context.closePath();
    context.fill();
    context.strokeStyle = STONE.rim;
    context.lineWidth = Math.max(0.6, width * 0.016);
    context.beginPath();
    traceWall(context, layout.wall, width, 'outer', 0, TAU, 48);
    context.closePath();
    context.stroke();
  }
  // Крыши крупными пятнами: на 20–30 px детали всё равно не читаются.
  const roofs: [number, number, number][] = [
    [-0.1, 0.05, 0.2],
    [0.06, 0.02, 0.22],
    [0.18, 0.06, 0.16],
  ];
  for (const [x, y, scale] of roofs) {
    context.fillStyle = ROOFS[0].light;
    context.beginPath();
    context.moveTo((x - scale / 2) * width, y * width);
    context.lineTo((x + scale / 2) * width, y * width);
    context.lineTo(x * width, (y - scale) * width);
    context.closePath();
    context.fill();
  }
  if (layout.keep) {
    context.fillStyle = STONE.top;
    context.fillRect(width * 0.1, width * -0.08, width * 0.11, width * 0.16);
    context.fillStyle = ROOFS[0].dark;
    context.beginPath();
    context.moveTo(width * 0.08, width * -0.08);
    context.lineTo(width * 0.23, width * -0.08);
    context.lineTo(width * 0.155, width * -0.22);
    context.closePath();
    context.fill();
  }
  if (!layout.wall) {
    context.fillStyle = STONE.top;
    context.beginPath();
    context.arc(0, width * 0.06, width * 0.05, 0, TAU);
    context.fill();
  }
}
