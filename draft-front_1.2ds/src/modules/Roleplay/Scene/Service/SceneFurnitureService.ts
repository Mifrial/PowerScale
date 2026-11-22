import { Graphics } from 'pixi.js';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneFurnitureFabric } from '@/modules/Roleplay/Scene/Dto/SceneFurnitureFabric';
import type { SceneRugPattern } from '@/modules/Roleplay/Scene/Enum/SceneRugPattern';
import { SCENE_WALL_MATERIAL } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WALL_MATERIAL';
import {
  SCENE_FURNITURE_COLORS,
  SCENE_FURNITURE_PALETTE,
  sceneFurnitureKind,
  sceneFurnitureMaterial,
} from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FURNITURE';
import { sceneRotation } from '@/modules/Roleplay/Scene/Service/SceneRotation';
import { SceneFireFlame } from '@/modules/Roleplay/Scene/Service/SceneFireAnimation';

/** Мягкая тень под мебелью. */
const SHADOW_COLOR = 0x1d1008;
const SHADOW_ALPHA = 0.28;

/** Ткань постели и ковра: не зависит от материала корпуса. */
const LINEN = 0xe4d6bf;
const BLANKET = 0x8a4b3a;
const METAL = 0x8b8f94;
const EMBER = 0xd97724;
const EMBER_LIGHT = 0xffc45c;
const SOOT = 0x3a332c;
const PAGE = 0xe4d6bf;
const PAGE_LIGHT = 0xf2eadc;
const PAGE_EDGE = 0xc4b399;

/** Обложки книг: цвет корешка и цвет обложки. */
const BOOK_COLORS = [
  { cover: 0x6b7f9a, spine: 0x4a5b73 },
  { cover: 0x8a4b3a, spine: 0x633226 },
  { cover: 0x7d5a3a, spine: 0x5a3f27 },
  { cover: 0x5a7a5a, spine: 0x3d563f },
] as const;

/** Метка детей-пламён: по ней их позже найдёт тикер анимации. */
export const SCENE_FIRE_LABEL = 'fire-flame';

/** Проекция локальных координат рисунка в координаты сцены. */
type FurnitureProjector = (a: number, b: number) => [number, number];

/** Прямоугольник мебели в координатах сцены. */
interface FurnitureBox {
  x: number;
  y: number;
  w: number;
  h: number;
  cx: number;
  cy: number;
  short: number;
  long: number;
  horizontal: boolean;
}

/**
 * Мебель сверху: процедурный рисунок по подтипу.
 *
 * Предмет рисуется в локальных координатах прямоугольника и поворачивается
 * вокруг центра, как стена и настил. Тень падает в ту же сторону, что у стен:
 * свет общий для сцены. Толщины линий — доли короткой стороны, а не экранные
 * пиксели: рисунок не зависит от зума.
 */
export class SceneFurnitureService {
  /** Рисует мебель; `null` — это не мебель или фигура не поддерживается. */
  paint(element: SceneElement): Graphics | null {
    const kind = sceneFurnitureKind(element.props.kind);
    if (kind === null || (element.shape.type !== 'rect' && element.shape.type !== 'circle')) {
      return null;
    }

    const box = this.boxOf(element);
    const graphics = new Graphics();
    const material = sceneFurnitureMaterial(kind, element.props.material);
    const palette = SCENE_FURNITURE_PALETTE[material];
    const colorOption = SCENE_FURNITURE_COLORS[kind];
    const fabric = this.fabricOf(this.parseHex(element.props.color, this.parseHex(colorOption?.defaultColor, BLANKET)));
    const accent = this.parseHex(element.props.accentColor, this.parseHex(colorOption?.defaultAccentColor, LINEN));

    switch (kind) {
      case 'bed':
        this.paintBed(graphics, box, palette, fabric);
        break;
      case 'table':
        this.paintTable(graphics, box, palette);
        break;
      case 'desk':
        this.paintDesk(graphics, box, palette);
        break;
      case 'chair':
        this.paintChair(graphics, box, palette);
        break;
      case 'armchair':
        this.paintArmchair(graphics, box, palette, fabric);
        break;
      case 'sofa':
        this.paintSofa(graphics, box, palette, fabric);
        break;
      case 'stool':
        this.paintStool(graphics, box, palette);
        break;
      case 'bench':
        this.paintBench(graphics, box, palette);
        break;
      case 'chest':
        this.paintChest(graphics, box, palette);
        break;
      case 'dresser':
        this.paintDresser(graphics, box, palette);
        break;
      case 'wardrobe':
        this.paintWardrobe(graphics, box, palette);
        break;
      case 'shelf':
        this.paintShelf(graphics, box, palette);
        break;
      case 'barrel':
        this.paintBarrel(graphics, box, palette);
        break;
      case 'basket':
        this.paintBasket(graphics, box, palette);
        break;
      case 'rug':
        this.paintRug(graphics, box, fabric, accent, element.props.pattern);
        break;
      case 'fireplace':
        this.paintFireplace(graphics, box, palette);
        break;
    }

    this.applyRotation(graphics, element, box);

    return graphics;
  }

  /** Подложка мебели и её оси; круг вписывается в квадрат. */
  private boxOf(element: SceneElement): FurnitureBox {
    if (element.shape.type === 'circle') {
      const { cx, cy, r } = element.shape;

      return { x: cx - r, y: cy - r, w: r * 2, h: r * 2, cx, cy, short: r * 2, long: r * 2, horizontal: true };
    }

    if (element.shape.type !== 'rect') {
      return { x: 0, y: 0, w: 0, h: 0, cx: 0, cy: 0, short: 0, long: 0, horizontal: true };
    }

    const { x, y, w, h } = element.shape;

    return {
      x,
      y,
      w,
      h,
      cx: x + w / 2,
      cy: y + h / 2,
      short: Math.min(w, h),
      long: Math.max(w, h),
      horizontal: w >= h,
    };
  }

  /** Поворот вокруг центра; у круга поворот не нужен. */
  private applyRotation(graphics: Graphics, element: SceneElement, box: FurnitureBox): void {
    if (element.shape.type !== 'rect') {
      return;
    }

    const rotation = sceneRotation(element);
    if (rotation % 360 === 0) {
      return;
    }

    graphics.pivot.set(box.cx, box.cy);
    graphics.position.set(box.cx, box.cy);
    graphics.rotation = (rotation * Math.PI) / 180;
  }

  /**
   * Проекция «поперёк / вдоль»: `a` — короткая сторона, `b` — длинная.
   * Передняя грань (где дверцы или корешки) лежит при `a = short`.
   */
  private frontProjector(box: FurnitureBox): FurnitureProjector {
    return box.horizontal ? (a, b) => [box.x + box.w - b, box.y + a] : (a, b) => [box.x + a, box.y + b];
  }

  /**
   * Проекция рисунка камина: `a` идёт вдоль длинной стороны, `b` — поперёк.
   * Площадка перед камином лежит при `b = short`.
   */
  private designProjector(box: FurnitureBox): FurnitureProjector {
    return box.horizontal ? (a, b) => [box.x + a, box.y + b] : (a, b) => [box.x + b, box.y + box.long - a];
  }

  /** Прямоугольник в локальных координатах проекции. */
  private rectOf(p: FurnitureProjector, a: number, b: number, w: number, h: number) {
    const [x1, y1] = p(a, b);
    const [x2, y2] = p(a + w, b + h);

    return {
      x: Math.min(x1, x2),
      y: Math.min(y1, y2),
      w: Math.abs(x2 - x1),
      h: Math.abs(y2 - y1),
    };
  }

  /** Отрезок в локальных координатах проекции. */
  private lineP(
    graphics: Graphics,
    p: FurnitureProjector,
    a1: number,
    b1: number,
    a2: number,
    b2: number,
    color: number,
    width: number,
    alpha: number,
  ): void {
    const [x1, y1] = p(a1, b1);
    const [x2, y2] = p(a2, b2);
    this.line(graphics, x1, y1, x2, y2, color, width, alpha);
  }

  /** Тонкая линия без нижнего ограничения толщины. */
  private hairline(
    graphics: Graphics,
    x1: number,
    y1: number,
    x2: number,
    y2: number,
    color: number,
    width: number,
    alpha: number,
  ): void {
    graphics.moveTo(x1, y1).lineTo(x2, y2).stroke({ color, width, alpha });
  }

  /** Локальные точки многоугольника относительно заданного центра. */
  private polyLocal(
    p: FurnitureProjector,
    origin: [number, number],
    points: readonly (readonly [number, number])[],
  ): number[] {
    const result: number[] = [];
    for (const [a, b] of points) {
      const [x, y] = p(a, b);
      result.push(x - origin[0], y - origin[1]);
    }

    return result;
  }

  /** Залитый многоугольник в локальных координатах проекции. */
  private fillPoly(
    graphics: Graphics,
    p: FurnitureProjector,
    points: readonly (readonly [number, number])[],
    color: number,
    alpha = 1,
  ): void {
    const flat: number[] = [];
    for (const [a, b] of points) {
      flat.push(...p(a, b));
    }
    graphics.poly(flat).closePath().fill({ color, alpha });
  }

  /** Точки полуэллипса: плоская сторона по `b = flat`, выпуклость вниз. */
  private halfEllipse(cx: number, flat: number, rx: number, ry: number, segments = 14): [number, number][] {
    const points: [number, number][] = [];
    for (let index = 0; index <= segments; index += 1) {
      const t = Math.PI - (Math.PI * index) / segments;
      points.push([cx + Math.cos(t) * rx, flat + Math.sin(t) * ry]);
    }

    return points;
  }

  /** Замкнутый эллипс многоугольником — для пятен сажи. */
  private ellipsePoints(cx: number, cy: number, rx: number, ry: number, segments = 14): [number, number][] {
    const points: [number, number][] = [];
    for (let index = 0; index < segments; index += 1) {
      const t = (Math.PI * 2 * index) / segments;
      points.push([cx + Math.cos(t) * rx, cy + Math.sin(t) * ry]);
    }

    return points;
  }

  /** Тень под предметом: сдвиг в сторону, противоположную свету. */
  private shadow(graphics: Graphics, box: FurnitureBox, radius: number, shiftFactor = 0.12): void {
    const [lightX, lightY] = SCENE_WALL_MATERIAL.light;
    const shift = box.short * shiftFactor;
    graphics
      .roundRect(box.x - lightX * shift, box.y - lightY * shift, box.w, box.h, radius)
      .fill({ color: SHADOW_COLOR, alpha: SHADOW_ALPHA });
  }

  /** Разбирает `#RRGGBB` в число для Pixi; неверное значение заменяется умолчанием. */
  private parseHex(value: string | undefined, fallback: number): number {
    if (value === undefined) return fallback;
    const match = /^#?([0-9a-fA-F]{6})$/.exec(value.trim());

    return match === null ? fallback : Number.parseInt(match[1] ?? '000000', 16);
  }

  /** Смешивает два цвета в долях канала. */
  private mixColor(from: number, to: number, share: number): number {
    const part = Math.min(1, Math.max(0, share));
    const channel = (shift: number): number => {
      const left = (from >> shift) & 0xff;
      const right = (to >> shift) & 0xff;

      return Math.round(left + (right - left) * part);
    };

    return (channel(16) << 16) | (channel(8) << 8) | channel(0);
  }

  /** Выводит светлый, тёмный тон и обводку из одного цвета ткани. */
  private fabricOf(base: number): SceneFurnitureFabric {
    return {
      base,
      light: this.mixColor(base, 0xffffff, 0.22),
      dark: this.mixColor(base, 0x000000, 0.22),
      edge: this.mixColor(base, 0x000000, 0.58),
    };
  }

  private paintBed(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
    fabric: SceneFurnitureFabric,
  ): void {
    const r = box.short * 0.06;
    this.shadow(graphics, box, r * 1.4);
    // Рама, матрас, одеяло и подушки: изголовье — север локальной рамки.
    graphics.roundRect(box.x, box.y, box.w, box.h, r).fill({ color: palette.dark });
    graphics
      .roundRect(
        box.x + box.short * 0.06,
        box.y + box.short * 0.14,
        box.w - box.short * 0.12,
        box.h - box.short * 0.2,
        r,
      )
      .fill({ color: LINEN });
    graphics
      .roundRect(box.x + box.short * 0.06, box.y + box.h * 0.42, box.w - box.short * 0.12, box.h * 0.5, r)
      .fill({ color: fabric.base });
    graphics
      .rect(box.x + box.short * 0.06, box.y + box.h * 0.42, box.w - box.short * 0.12, box.short * 0.06)
      .fill({ color: fabric.dark, alpha: 0.7 });
    const pillow = Math.min(box.w * 0.3, box.short * 0.48);
    for (const offset of [0.16, 0.54]) {
      graphics
        .roundRect(box.x + box.w * offset, box.y + box.short * 0.2, pillow, box.short * 0.16, box.short * 0.05)
        .fill({ color: 0xf2eadc });
    }
    this.outline(graphics, box, r, palette.edge);
  }

  private paintTable(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    const r = box.short * 0.07;
    this.shadow(graphics, box, r * 1.2);
    // Ножки выглядывают из-под столешницы тёмными точками по углам.
    for (const [x, y] of [
      [box.x + box.short * 0.1, box.y + box.short * 0.1],
      [box.x + box.w - box.short * 0.1, box.y + box.short * 0.1],
      [box.x + box.short * 0.1, box.y + box.h - box.short * 0.1],
      [box.x + box.w - box.short * 0.1, box.y + box.h - box.short * 0.1],
    ]) {
      graphics.circle(x, y, box.short * 0.055).fill({ color: palette.edge, alpha: 0.8 });
    }
    graphics.roundRect(box.x, box.y, box.w, box.h, r).fill({ color: palette.base });
    graphics
      .roundRect(box.x + r * 0.5, box.y + r * 0.5, box.w - r, box.h - r, r * 0.7)
      .fill({ color: palette.light, alpha: 0.18 });
    // Посуда на столе: без неё столешница читается просто доской.
    graphics.circle(box.cx - box.short * 0.22, box.cy, box.short * 0.14).fill({ color: 0xe4d6bf, alpha: 0.95 });
    graphics.circle(box.cx - box.short * 0.22, box.cy, box.short * 0.08).fill({ color: 0xb98552, alpha: 0.8 });
    graphics.circle(box.cx + box.short * 0.18, box.cy - box.short * 0.12, box.short * 0.07).fill({ color: 0xe4d6bf });
    graphics.circle(box.cx + box.short * 0.18, box.cy - box.short * 0.12, box.short * 0.035).fill({ color: 0x8a5a35 });
    // Швы досок вдоль длинной стороны.
    const lines = 4;
    const axis = box.horizontal ? box.h : box.w;
    const start = box.horizontal ? box.y : box.x;
    for (let index = 1; index < lines; index += 1) {
      const at = start + (axis * index) / lines;
      if (box.horizontal) {
        this.line(graphics, box.x + r, at, box.x + box.w - r, at, palette.dark, box.short * 0.012, 0.55);
      } else {
        this.line(graphics, at, box.y + r, at, box.y + box.h - r, palette.dark, box.short * 0.012, 0.55);
      }
    }
    this.outline(graphics, box, r, palette.edge);
  }

  private paintChair(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    const r = box.short * 0.1;
    this.shadow(graphics, box, r * 1.4);
    graphics
      .roundRect(box.x + box.w * 0.12, box.y + box.h * 0.18, box.w * 0.76, box.h * 0.7, r)
      .fill({ color: palette.base });
    // Спинка с северной стороны и два столбика: поворот разворачивает стул.
    graphics
      .roundRect(box.x + box.w * 0.08, box.y + box.h * 0.06, box.w * 0.84, box.h * 0.14, r * 0.5)
      .fill({ color: palette.dark });
    for (const x of [box.x + box.w * 0.18, box.x + box.w * 0.82]) {
      graphics.circle(x, box.y + box.h * 0.16, box.short * 0.035).fill({ color: palette.edge });
    }
    this.outline(graphics, box, r, palette.edge, 0.08);
  }

  private paintBench(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    const r = box.short * 0.08;
    this.shadow(graphics, box, r * 1.3);
    graphics.roundRect(box.x, box.y + box.h * 0.12, box.w, box.h * 0.76, r).fill({ color: palette.base });
    // Три доски сиденья и ножки по торцам.
    for (let index = 1; index < 3; index += 1) {
      const at = box.y + box.h * (0.12 + (0.76 * index) / 3);
      this.line(graphics, box.x + r, at, box.x + box.w - r, at, palette.dark, box.short * 0.02, 0.5);
    }
    for (const x of [box.x + r, box.x + box.w - r]) {
      graphics.circle(x, box.y + box.h * 0.5, box.short * 0.07).fill({ color: palette.dark });
    }
    this.outline(graphics, box, r, palette.edge);
  }

  private paintChest(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    const r = box.short * 0.08;
    this.shadow(graphics, box, r * 1.2);
    graphics.roundRect(box.x, box.y, box.w, box.h, r).fill({ color: palette.base });
    graphics
      .rect(box.x + box.w * 0.04, box.y + box.h * 0.16, box.w * 0.92, box.h * 0.16)
      .fill({ color: palette.light, alpha: 0.8 });
    for (const x of [box.x + box.w * 0.22, box.x + box.w * 0.78]) {
      graphics.rect(x - box.short * 0.025, box.y, box.short * 0.05, box.h).fill({ color: METAL, alpha: 0.85 });
    }
    graphics.circle(box.x + box.w * 0.5, box.y + box.h * 0.46, box.short * 0.09).fill({ color: METAL });
    graphics.circle(box.x + box.w * 0.5, box.y + box.h * 0.46, box.short * 0.03).fill({ color: palette.edge });
    this.outline(graphics, box, r, palette.edge);
  }

  private paintWardrobe(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    const p = this.frontProjector(box);
    const short = box.short;
    const long = box.long;
    const r = short * 0.05;
    this.shadow(graphics, box, r * 1.6);

    // Две тонкие полоски — верха двероц. Они идут по длинной стороне.
    const doorWidth = short * 0.09;
    for (const [from, to] of [
      [0.025, 0.49],
      [0.51, 0.975],
    ]) {
      const strip = this.rectOf(p, short - doorWidth, long * from, doorWidth, long * (to - from));
      graphics.roundRect(strip.x, strip.y, strip.w, strip.h, r * 0.4).fill({ color: palette.base });
      graphics
        .roundRect(strip.x, strip.y, strip.w, strip.h, r * 0.4)
        .stroke({ color: palette.edge, width: Math.max(0.5, short * 0.012), alpha: 0.8 });
    }

    // Основная доска верха.
    const board = this.rectOf(p, short * 0.03, long * 0.02, short * 0.86, long * 0.96);
    graphics.roundRect(board.x, board.y, board.w, board.h, r).fill({ color: palette.light });
    graphics
      .roundRect(board.x, board.y, board.w, board.h, r)
      .stroke({ color: palette.edge, width: Math.max(1, short * 0.022), alpha: 0.75 });

    // Направление древесины вдоль длинной стороны.
    for (const share of [0.24, 0.5, 0.76]) {
      this.lineP(
        graphics,
        p,
        short * share,
        long * 0.05,
        short * share,
        long * 0.95,
        palette.dark,
        short * 0.012,
        0.25,
      );
    }
  }

  private paintShelf(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    const p = this.frontProjector(box);
    const short = box.short;
    const long = box.long;
    this.shadow(graphics, box, short * 0.08);

    // Открытый книжный шкаф: задняя стенка, верх, низ и полка.
    // Передней стенки нет — корешки и страницы видны сверху.
    for (const wall of [
      this.rectOf(p, 0, 0, short * 0.08, long),
      this.rectOf(p, 0, 0, short, long * 0.035),
      this.rectOf(p, 0, long * 0.965, short, long * 0.035),
    ]) {
      graphics.rect(wall.x, wall.y, wall.w, wall.h).fill({ color: palette.dark });
    }
    const shelf = this.rectOf(p, short * 0.08, long * 0.035, short * 0.92, long * 0.93);
    graphics.roundRect(shelf.x, shelf.y, shelf.w, shelf.h, short * 0.02).fill({ color: palette.base });
    for (const share of [0.16, 0.83]) {
      this.lineP(graphics, p, short * share, long * 0.08, short * share, long * 0.92, palette.dark, short * 0.012, 0.4);
    }

    // Книги разной толщины, от стенки к переду.
    const books = [
      { v: 0.054, h: 0.071 },
      { v: 0.146, h: 0.143 },
      { v: 0.311, h: 0.054 },
      { v: 0.386, h: 0.161 },
      { v: 0.568, h: 0.089 },
      { v: 0.679, h: 0.107 },
      { v: 0.807, h: 0.107 },
    ];
    books.forEach((book, index) => {
      const color = BOOK_COLORS[index % BOOK_COLORS.length];
      const cover = this.rectOf(p, short * 0.139, long * book.v, short * 0.833, long * book.h);
      graphics.rect(cover.x, cover.y, cover.w, cover.h).fill({ color: color.cover });
      const spine = this.rectOf(p, short * 0.139, long * book.v, short * 0.083, long * book.h);
      graphics.rect(spine.x, spine.y, spine.w, spine.h).fill({ color: color.spine });
      const pageV = long * (book.v + 0.009);
      const pageH = long * (book.h - 0.018);
      const pages = this.rectOf(p, short * 0.222, pageV, short * 0.739, pageH);
      graphics.rect(pages.x, pages.y, pages.w, pages.h).fill({ color: PAGE });
      const upper = this.rectOf(p, short * 0.222, pageV, short * 0.739, pageH * 0.45);
      graphics.rect(upper.x, upper.y, upper.w, upper.h).fill({ color: PAGE_LIGHT, alpha: 0.5 });

      const step = long * 0.018;
      for (let at = pageV + step * 1.4; at < pageV + pageH - step * 0.8; at += step) {
        const [x1, y1] = p(short * 0.228, at);
        const [x2, y2] = p(short * 0.955, at);
        this.hairline(graphics, x1, y1, x2, y2, PAGE_EDGE, short * 0.01, 0.9);
      }
    });
  }

  private paintBarrel(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    const radius = box.short / 2;
    this.shadow(graphics, box, radius);
    graphics.circle(box.cx, box.cy, radius).fill({ color: palette.base });
    // Клёпки: радиальные швы и два обруча.
    for (let index = 0; index < 8; index += 1) {
      const angle = (Math.PI * index) / 4;
      this.line(
        graphics,
        box.cx + Math.cos(angle) * radius * 0.25,
        box.cy + Math.sin(angle) * radius * 0.25,
        box.cx + Math.cos(angle) * radius * 0.95,
        box.cy + Math.sin(angle) * radius * 0.95,
        palette.dark,
        radius * 0.025,
        0.55,
      );
    }
    for (const share of [0.55, 0.9]) {
      graphics.circle(box.cx, box.cy, radius * share).stroke({
        color: METAL,
        width: Math.max(1, radius * 0.055),
        alpha: 0.85,
      });
    }
    graphics.circle(box.cx, box.cy, radius * 0.2).fill({ color: palette.dark, alpha: 0.55 });
    graphics.circle(box.cx, box.cy, radius).stroke({
      color: palette.edge,
      width: Math.max(1, radius * 0.04),
      alpha: 0.8,
    });
  }

  private paintDesk(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    /** `a` идёт вдоль длинной стороны стола, `b` — поперёк. */
    const p = this.designProjector(box);
    const short = box.short;
    const long = box.long;
    const r = short * 0.06;
    this.shadow(graphics, box, r * 1.2);

    // Ножки выглядывают из-под столешницы тёмными точками по углам.
    for (const [a, b] of [
      [short * 0.1, short * 0.1],
      [long - short * 0.1, short * 0.1],
      [short * 0.1, short * 0.9],
      [long - short * 0.1, short * 0.9],
    ]) {
      const [x, y] = p(a, b);
      graphics.circle(x, y, short * 0.055).fill({ color: palette.edge, alpha: 0.85 });
    }

    const top = this.rectOf(p, 0, 0, long, short);
    graphics.roundRect(top.x, top.y, top.w, top.h, r).fill({ color: palette.base });
    graphics.roundRect(top.x + r * 0.5, top.y + r * 0.5, top.w - r, top.h - r, r * 0.7).fill({
      color: palette.light,
      alpha: 0.18,
    });
    // Швы досок вдоль длинной стороны.
    for (let index = 1; index < 4; index += 1) {
      const b = (short * index) / 4;
      this.lineP(graphics, p, short * 0.05, b, long - short * 0.05, b, palette.dark, short * 0.012, 0.5);
    }

    // Откидная доска письменного стола и ящики у торца.
    const drawerWidth = Math.min(long * 0.26, short * 0.5);
    const drawerStart = long - drawerWidth - short * 0.06;
    const panelStart = short * 0.1;
    const panelLength = drawerStart - short * 0.06 - panelStart;
    const panel = this.rectOf(p, panelStart, short * 0.1, panelLength, short * 0.8);
    graphics.roundRect(panel.x, panel.y, panel.w, panel.h, r * 0.8).fill({ color: palette.light, alpha: 0.3 });
    graphics.roundRect(panel.x, panel.y, panel.w, panel.h, r * 0.8).stroke({
      color: palette.edge,
      width: Math.max(1, short * 0.018),
      alpha: 0.75,
    });

    // Лист пергамента с тремя строками текста.
    const paper = this.rectOf(p, panelStart + panelLength * 0.06, short * 0.22, panelLength * 0.45, short * 0.52);
    graphics.roundRect(paper.x, paper.y, paper.w, paper.h, r * 0.4).fill({ color: PAGE_LIGHT, alpha: 0.95 });
    graphics.roundRect(paper.x, paper.y, paper.w, paper.h, r * 0.4).stroke({
      color: PAGE_EDGE,
      width: Math.max(0.5, short * 0.01),
      alpha: 0.8,
    });
    for (let index = 1; index <= 3; index += 1) {
      const b = short * (0.3 + index * 0.11);
      this.lineP(
        graphics,
        p,
        panelStart + panelLength * 0.1,
        b,
        panelStart + panelLength * 0.45,
        b,
        PAGE_EDGE,
        short * 0.012,
        0.65,
      );
    }

    // Чернильница, перо и сургучная печать — по ним стол читается как письменный.
    const [inkX, inkY] = p(panelStart + panelLength * 0.68, short * 0.3);
    graphics.circle(inkX, inkY, short * 0.1).fill({ color: palette.edge, alpha: 0.9 });
    graphics.circle(inkX, inkY, short * 0.055).fill({ color: SOOT });
    const [quillX, quillY] = p(panelStart + panelLength * 0.62, short * 0.66);
    const [tipX, tipY] = p(panelStart + panelLength * 0.86, short * 0.28);
    this.line(graphics, quillX, quillY, tipX, tipY, PAGE_LIGHT, short * 0.025, 0.95);
    graphics.circle(tipX, tipY, short * 0.03).fill({ color: PAGE_LIGHT, alpha: 0.9 });
    const [sealX, sealY] = p(panelStart + panelLength * 0.78, short * 0.62);
    graphics.circle(sealX, sealY, short * 0.05).fill({ color: 0x9b2c2c, alpha: 0.9 });

    // Три выдвижных ящика с металлическими ручками.
    const drawers = this.rectOf(p, drawerStart, short * 0.06, drawerWidth, short * 0.88);
    graphics.roundRect(drawers.x, drawers.y, drawers.w, drawers.h, r * 0.7).fill({ color: palette.dark });
    graphics.roundRect(drawers.x, drawers.y, drawers.w, drawers.h, r * 0.7).stroke({
      color: palette.edge,
      width: Math.max(1, short * 0.018),
      alpha: 0.8,
    });
    for (let index = 0; index < 3; index += 1) {
      const from = drawerStart + (drawerWidth * index) / 3 + short * 0.012;
      const to = drawerStart + (drawerWidth * (index + 1)) / 3 - short * 0.012;
      const front = this.rectOf(p, from, short * 0.1, to - from, short * 0.8);
      graphics.roundRect(front.x, front.y, front.w, front.h, r * 0.5).fill({ color: palette.light, alpha: 0.75 });
      graphics.roundRect(front.x, front.y, front.w, front.h, r * 0.5).stroke({
        color: palette.edge,
        width: Math.max(0.5, short * 0.01),
        alpha: 0.6,
      });
      const handle = this.rectOf(p, from, short * 0.44, to - from, short * 0.1);
      graphics.rect(handle.x, handle.y, handle.w, handle.h).fill({ color: METAL, alpha: 0.95 });
    }

    this.outline(graphics, box, r, palette.edge);
  }

  private paintArmchair(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
    fabric: SceneFurnitureFabric,
  ): void {
    const r = box.short * 0.12;
    this.shadow(graphics, box, r * 1.3);
    graphics.roundRect(box.x, box.y, box.w, box.h, r).fill({ color: palette.dark });
    graphics
      .roundRect(box.x + box.short * 0.14, box.y + box.short * 0.1, box.w - box.short * 0.28, box.short * 0.34, r * 0.7)
      .fill({ color: fabric.dark });
    graphics
      .roundRect(
        box.x + box.short * 0.16,
        box.y + box.short * 0.44,
        box.w - box.short * 0.32,
        box.h - box.short * 0.54,
        r * 0.7,
      )
      .fill({ color: fabric.base });
    for (const x of [box.x + box.short * 0.04, box.x + box.w - box.short * 0.2]) {
      graphics
        .roundRect(x, box.y + box.short * 0.12, box.short * 0.16, box.h - box.short * 0.24, r * 0.6)
        .fill({ color: fabric.light });
    }
    this.outline(graphics, box, r, palette.edge, 0.7);
  }

  private paintSofa(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
    fabric: SceneFurnitureFabric,
  ): void {
    const r = box.short * 0.1;
    this.shadow(graphics, box, r * 1.3);
    graphics.roundRect(box.x, box.y, box.w, box.h, r).fill({ color: palette.dark });
    graphics
      .roundRect(
        box.x + box.short * 0.12,
        box.y + box.short * 0.08,
        box.w - box.short * 0.24,
        box.short * 0.28,
        r * 0.6,
      )
      .fill({ color: fabric.dark });
    graphics
      .roundRect(
        box.x + box.short * 0.12,
        box.y + box.short * 0.38,
        box.w - box.short * 0.24,
        box.h - box.short * 0.48,
        r * 0.6,
      )
      .fill({ color: fabric.base });
    for (const x of [box.x + box.short * 0.03, box.x + box.w - box.short * 0.17]) {
      graphics
        .roundRect(x, box.y + box.short * 0.1, box.short * 0.14, box.h - box.short * 0.2, r * 0.5)
        .fill({ color: fabric.light });
    }
    const seats = Math.max(2, Math.round(box.long / box.short));
    for (let index = 1; index < seats; index += 1) {
      if (box.horizontal) {
        const at = box.x + (box.w * index) / seats;
        this.line(
          graphics,
          at,
          box.y + box.short * 0.4,
          at,
          box.y + box.h - box.short * 0.12,
          fabric.dark,
          box.short * 0.014,
          0.6,
        );
      } else {
        const at = box.y + (box.h * index) / seats;
        this.line(
          graphics,
          box.x + box.short * 0.4,
          at,
          box.x + box.w - box.short * 0.12,
          at,
          fabric.dark,
          box.short * 0.014,
          0.6,
        );
      }
    }
    this.outline(graphics, box, r, palette.edge, 0.7);
  }

  private paintStool(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    const radius = box.short * 0.44;
    this.shadow(graphics, box, radius * 0.9);
    for (let index = 0; index < 4; index += 1) {
      const angle = (Math.PI * index) / 2 + Math.PI / 4;
      graphics
        .circle(box.cx + Math.cos(angle) * radius * 0.68, box.cy + Math.sin(angle) * radius * 0.68, radius * 0.12)
        .fill({ color: palette.dark });
    }
    graphics.circle(box.cx, box.cy, radius).fill({ color: palette.base });
    graphics.circle(box.cx, box.cy, radius * 0.8).fill({ color: palette.light, alpha: 0.55 });
    graphics.circle(box.cx, box.cy, radius).stroke({
      color: palette.edge,
      width: Math.max(1, radius * 0.06),
      alpha: 0.8,
    });
  }

  private paintDresser(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    const p = this.frontProjector(box);
    const short = box.short;
    const long = box.long;
    const r = short * 0.05;
    this.shadow(graphics, box, r * 1.5);
    const body = this.rectOf(p, short * 0.03, long * 0.02, short * 0.86, long * 0.96);
    graphics.roundRect(body.x, body.y, body.w, body.h, r).fill({ color: palette.base });
    graphics.roundRect(body.x, body.y, body.w, body.h, r).stroke({
      color: palette.edge,
      width: Math.max(1, short * 0.022),
      alpha: 0.75,
    });
    for (let index = 0; index < 3; index += 1) {
      const from = 0.05 + index * 0.31;
      const to = from + 0.28;
      const drawer = this.rectOf(p, short * 0.08, long * from, short * 0.76, long * (to - from));
      graphics.roundRect(drawer.x, drawer.y, drawer.w, drawer.h, r * 0.6).fill({ color: palette.light, alpha: 0.8 });
      graphics.roundRect(drawer.x, drawer.y, drawer.w, drawer.h, r * 0.6).stroke({
        color: palette.edge,
        width: Math.max(0.5, short * 0.012),
        alpha: 0.6,
      });
      const handle = this.rectOf(p, short * 0.71, long * (from + (to - from) / 2), short * 0.09, long * 0.018);
      graphics.rect(handle.x, handle.y, handle.w, handle.h).fill({ color: METAL, alpha: 0.9 });
    }
  }

  private paintBasket(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    const radius = box.short / 2;
    this.shadow(graphics, box, radius * 0.9);
    graphics.circle(box.cx, box.cy, radius).fill({ color: palette.base });
    for (let index = 0; index < 8; index += 1) {
      const angle = (Math.PI * index) / 4;
      this.line(
        graphics,
        box.cx + Math.cos(angle) * radius * 0.22,
        box.cy + Math.sin(angle) * radius * 0.22,
        box.cx + Math.cos(angle) * radius * 0.92,
        box.cy + Math.sin(angle) * radius * 0.92,
        palette.dark,
        radius * 0.025,
        0.45,
      );
    }
    graphics.circle(box.cx, box.cy, radius * 0.58).stroke({
      color: palette.dark,
      width: Math.max(1, radius * 0.04),
      alpha: 0.5,
    });
    graphics.circle(box.cx, box.cy, radius * 0.2).fill({ color: palette.dark, alpha: 0.45 });
    graphics.circle(box.cx, box.cy, radius).stroke({
      color: palette.edge,
      width: Math.max(1, radius * 0.06),
      alpha: 0.8,
    });
  }

  private paintRug(
    graphics: Graphics,
    box: FurnitureBox,
    fabric: SceneFurnitureFabric,
    accent: number,
    pattern: SceneRugPattern | undefined,
  ): void {
    const r = box.short * 0.03;
    graphics.roundRect(box.x, box.y, box.w, box.h, r).fill({ color: fabric.base, alpha: 0.9 });
    const inset = box.short * 0.08;
    graphics
      .rect(box.x + inset, box.y + inset, box.w - inset * 2, box.h - inset * 2)
      .stroke({ color: accent, width: Math.max(1, box.short * 0.018), alpha: 0.75 });
    const width = Math.max(1, box.short * 0.014);

    switch (pattern ?? 'diamond') {
      case 'diamond':
        this.line(graphics, box.cx, box.y + inset * 1.4, box.x + box.w - inset * 1.4, box.cy, accent, width, 0.55);
        this.line(graphics, box.cx, box.y + inset * 1.4, box.x + inset * 1.4, box.cy, accent, width, 0.55);
        this.line(
          graphics,
          box.cx,
          box.y + box.h - inset * 1.4,
          box.x + box.w - inset * 1.4,
          box.cy,
          accent,
          width,
          0.55,
        );
        this.line(graphics, box.cx, box.y + box.h - inset * 1.4, box.x + inset * 1.4, box.cy, accent, width, 0.55);
        graphics.circle(box.cx, box.cy, box.short * 0.05).fill({ color: accent, alpha: 0.55 });
        break;
      case 'stripes': {
        const count = 6;
        for (let index = 1; index < count; index += 1) {
          if (box.horizontal) {
            const at = box.y + (box.h * index) / count;
            this.line(graphics, box.x + inset, at, box.x + box.w - inset, at, accent, width, 0.5);
          } else {
            const at = box.x + (box.w * index) / count;
            this.line(graphics, at, box.y + inset, at, box.y + box.h - inset, accent, width, 0.5);
          }
        }
        break;
      }
      case 'checker': {
        const areaX = box.x + inset;
        const areaY = box.y + inset;
        const areaW = box.w - inset * 2;
        const areaH = box.h - inset * 2;
        const columns = 6;
        const rows = Math.max(2, Math.round((areaH / areaW) * columns));
        const cellW = areaW / columns;
        const cellH = areaH / rows;
        for (let column = 0; column < columns; column += 1) {
          for (let row = 0; row < rows; row += 1) {
            if ((column + row) % 2 !== 0) continue;
            graphics
              .rect(areaX + column * cellW, areaY + row * cellH, cellW, cellH)
              .fill({ color: accent, alpha: 0.45 });
          }
        }
        break;
      }
      case 'border': {
        const second = inset * 2.2;
        graphics
          .rect(box.x + second, box.y + second, box.w - second * 2, box.h - second * 2)
          .stroke({ color: accent, width, alpha: 0.55 });
        break;
      }
      case 'solid':
        break;
    }
  }

  private paintFireplace(
    graphics: Graphics,
    box: FurnitureBox,
    palette: (typeof SCENE_FURNITURE_PALETTE)[keyof typeof SCENE_FURNITURE_PALETTE],
  ): void {
    const p = this.designProjector(box);
    const short = box.short;
    const long = box.long;

    // Тень показывает пятно препятствия, но не расползается за него:
    // большой сдвинутый прямоугольник читался как лишняя непроходимая зона.
    this.shadow(graphics, box, short * 0.05, 0.05);

    // Каменный массив почти заполняет пятно: иначе камин выглядит мельче
    // соседней лавки, хотя его короткая сторона больше.
    const mass = this.rectOf(p, long * 0.02, 0, long * 0.96, short * 0.78);
    graphics.roundRect(mass.x, mass.y, mass.w, mass.h, short * 0.05).fill({ color: palette.base });
    for (const b of [0.26, 0.52]) {
      this.lineP(graphics, p, long * 0.04, short * b, long * 0.96, short * b, palette.dark, short * 0.018, 0.45);
    }
    for (const [a, from, to] of [
      [0.32, 0, 0.26],
      [0.64, 0, 0.26],
      [0.48, 0.26, 0.52],
      [0.83, 0.26, 0.52],
      [0.32, 0.52, 0.78],
      [0.64, 0.52, 0.78],
    ]) {
      this.lineP(graphics, p, long * a, short * from, long * a, short * to, palette.dark, short * 0.018, 0.45);
    }
    graphics.roundRect(mass.x, mass.y, mass.w, mass.h, short * 0.05).stroke({
      color: palette.edge,
      width: Math.max(1, short * 0.022),
      alpha: 0.75,
    });

    // Видимая южная грань массива: она и читается как толщина.
    const face = this.rectOf(p, long * 0.02, short * 0.78, long * 0.96, short * 0.1);
    graphics.rect(face.x, face.y, face.w, face.h).fill({ color: 0x6f6b63 });
    this.lineP(graphics, p, long * 0.02, short * 0.78, long * 0.98, short * 0.78, palette.edge, short * 0.014, 0.5);

    // Сплошной дымоход, уходящий вверх: без проёма и свечения внутри.
    const stack = this.rectOf(p, long * 0.33, short * 0.06, long * 0.34, short * 0.5);
    graphics.roundRect(stack.x, stack.y, stack.w, stack.h, short * 0.036).fill({ color: palette.light });
    graphics.roundRect(stack.x, stack.y, stack.w, stack.h, short * 0.036).stroke({
      color: palette.dark,
      width: Math.max(0.5, short * 0.018),
      alpha: 0.8,
    });
    for (const b of [0.25, 0.43]) {
      this.lineP(graphics, p, long * 0.36, short * b, long * 0.64, short * b, palette.dark, short * 0.014, 0.5);
    }
    for (const [a, from, to] of [
      [0.5, 0.06, 0.25],
      [0.41, 0.25, 0.43],
      [0.59, 0.25, 0.43],
      [0.5, 0.43, 0.56],
    ]) {
      this.lineP(graphics, p, long * a, short * from, long * a, short * to, palette.dark, short * 0.014, 0.5);
    }
    const stackFace = this.rectOf(p, long * 0.33, short * 0.56, long * 0.34, short * 0.07);
    graphics.rect(stackFace.x, stackFace.y, stackFace.w, stackFace.h).fill({ color: palette.dark });

    // Площадка перед камином: плоская дуга на всю ширину массива.
    const flat = short * 0.88;
    const cx = long * 0.5;
    this.fillPoly(graphics, p, this.halfEllipse(cx, flat, long * 0.16, short * 0.1), palette.light);
    const inner = this.halfEllipse(cx, short * 0.9, long * 0.135, short * 0.075);
    const innerFlat = p(inner[0][0], inner[0][1]);
    graphics.moveTo(innerFlat[0], innerFlat[1]);
    for (const point of inner.slice(1)) {
      const [x, y] = p(point[0], point[1]);
      graphics.lineTo(x, y);
    }
    graphics.stroke({ color: palette.base, width: Math.max(0.5, short * 0.014), alpha: 0.8 });
    const shadowArc = this.halfEllipse(cx, short * 0.985, long * 0.105, short * 0.015);
    const shadowStart = p(shadowArc[0][0], shadowArc[0][1]);
    graphics.moveTo(shadowStart[0], shadowStart[1]);
    for (const point of shadowArc.slice(1)) {
      const [x, y] = p(point[0], point[1]);
      graphics.lineTo(x, y);
    }
    graphics.stroke({ color: palette.edge, width: Math.max(0.5, short * 0.014), alpha: 0.3 });

    // Чаша с огнём: растянута вдоль камина.
    const bowlB = short * 0.94;
    this.fillPoly(graphics, p, this.ellipsePoints(cx, bowlB, long * 0.1, short * 0.03), SOOT, 0.28);

    // Пламя — отдельные Graphics с меткой: тикер будет качать их масштаб.
    const origin = p(cx, bowlB);
    const flames: { points: [number, number][]; color: number; alpha: number }[] = [
      {
        points: [
          [-3.5, 0.9],
          [-4.5, -0.6],
          [-2.5, -1.7],
          [-1, -0.4],
          [-0.5, -2.1],
          [1.5, -0.4],
          [0, 0.9],
        ],
        color: EMBER,
        alpha: 0.95,
      },
      {
        points: [
          [1.5, 0.9],
          [1, -0.4],
          [3, -1.1],
          [4, -0.1],
          [4, 0.9],
        ],
        color: EMBER,
        alpha: 0.9,
      },
      {
        points: [
          [-2, 0.9],
          [-2.5, 0.1],
          [-1, -0.7],
          [-0.2, 0.1],
          [-0.5, 0.9],
        ],
        color: EMBER_LIGHT,
        alpha: 1,
      },
    ];
    for (const [index, flame] of flames.entries()) {
      const local = this.polyLocal(
        p,
        origin,
        flame.points.map(([dx, dy]) => [cx + dx, bowlB + dy] as [number, number]),
      );
      const node = new SceneFireFlame(origin[0], origin[1], index, flame.alpha);
      node.poly(local).closePath().fill({ color: flame.color });
      node.label = SCENE_FIRE_LABEL;
      graphics.addChild(node);
    }

    for (const [a, b, size] of [
      [0.458, 0.965, 0.021],
      [0.549, 0.965, 0.018],
    ]) {
      const [x, y] = p(long * a, short * b);
      graphics.circle(x, y, short * size).fill({ color: EMBER, alpha: 0.85 });
    }
  }

  /** Обводка прямоугольника по краю. */
  private outline(graphics: Graphics, box: FurnitureBox, radius: number, color: number, alpha = 0.75): void {
    graphics.roundRect(box.x, box.y, box.w, box.h, radius).stroke({
      color,
      width: Math.max(1, box.short * 0.022),
      alpha,
    });
  }

  /** Отрезок с постоянной толщиной в единицах сцены. */
  private line(
    graphics: Graphics,
    x1: number,
    y1: number,
    x2: number,
    y2: number,
    color: number,
    width: number,
    alpha: number,
  ): void {
    graphics
      .moveTo(x1, y1)
      .lineTo(x2, y2)
      .stroke({ color, width: Math.max(0.5, width), alpha });
  }
}
