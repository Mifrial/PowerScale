import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import type { MapLine } from '@/modules/Roleplay/Map/Dto/MapLine';
import { MapGeometryService } from '@/modules/Roleplay/Map/Service/MapGeometryService';
import { MapRibbonService } from '@/modules/Roleplay/Map/Service/MapRibbonService';
import { MapRenderService } from '@/modules/Roleplay/Map/Service/MapRenderService';
import { MapLinePainter } from '@/modules/Roleplay/Map/Service/MapLinePainter';
import { MAP_LINE_ROAD } from '@/modules/Roleplay/Map/Constant/Map/MAP_LINE_ROAD';

/** Path2D в jsdom нет: заглушка считает, что путь собран. */
class Path2DStub {
  moveTo = vi.fn();
  lineTo = vi.fn();
  closePath = vi.fn();
  addPath = vi.fn();
}

let originalPath2D: typeof Path2D | undefined;
let originalGetContext: typeof HTMLCanvasElement.prototype.getContext;

beforeAll(() => {
  originalPath2D = globalThis.Path2D;
  Object.defineProperty(globalThis, 'Path2D', {
    configurable: true,
    writable: true,
    value: Path2DStub,
  });
  // jsdom не умеет canvas: мягкие пятна воды собираются в offscreen-спрайты.
  originalGetContext = HTMLCanvasElement.prototype.getContext;
  Object.defineProperty(HTMLCanvasElement.prototype, 'getContext', {
    configurable: true,
    writable: true,
    value: () => ({
      createRadialGradient: () => ({ addColorStop: vi.fn() }),
      createImageData: (width: number, height: number) => ({
        data: new Uint8ClampedArray(width * height * 4),
      }),
      putImageData: vi.fn(),
      fillRect: vi.fn(),
      beginPath: vi.fn(),
      moveTo: vi.fn(),
      lineTo: vi.fn(),
      closePath: vi.fn(),
      fill: vi.fn(),
      fillStyle: '',
    }),
  });
});

afterAll(() => {
  if (originalPath2D) {
    Object.defineProperty(globalThis, 'Path2D', {
      configurable: true,
      writable: true,
      value: originalPath2D,
    });
  }
  Object.defineProperty(HTMLCanvasElement.prototype, 'getContext', {
    configurable: true,
    writable: true,
    value: originalGetContext,
  });
});

function line(overrides: Partial<MapLine> = {}): MapLine {
  return {
    id: 1,
    variantId: 1,
    color: '#3f6f8f',
    speed: 400,
    points: [
      [0, 0],
      [120, 20],
      [240, 0],
    ],
    widths: [10, 10, 10],
    handles: [],
    segments: [],
    colorBlend: 16,
    decor: { water: true },
    label: '',
    isPresent: true,
    sortOrder: 0,
    ...overrides,
  };
}

function road(overrides: Partial<MapLine> = {}): MapLine {
  return line({ color: '#9c7b4a', speed: 7000, decor: { water: false }, ...overrides });
}

/** Холст-заглушка: считаем заливки и обводки, а не пиксели. */
function contextStub() {
  return {
    save: vi.fn(),
    restore: vi.fn(),
    fill: vi.fn(),
    stroke: vi.fn(),
    beginPath: vi.fn(),
    moveTo: vi.fn(),
    lineTo: vi.fn(),
    closePath: vi.fn(),
    clip: vi.fn(),
    createLinearGradient: () => ({ addColorStop: vi.fn() }),
    createPattern: vi.fn(() => ({})),
    translate: vi.fn(),
    rotate: vi.fn(),
    drawImage: vi.fn(),
    globalAlpha: 1,
    fillStyle: '',
    strokeStyle: '',
    lineWidth: 1,
    lineJoin: 'miter',
    lineCap: 'butt',
    globalCompositeOperation: 'source-over',
  };
}

function fillStyles(context: ReturnType<typeof contextStub>): unknown[] {
  const styles: unknown[] = [];
  (context as unknown as { fill: (this: { fillStyle: unknown }) => void }).fill = vi.fn(function (this: {
    fillStyle: unknown;
  }) {
    styles.push(this.fillStyle);
  });

  return styles;
}

function painter(): MapLinePainter {
  return new MapLinePainter(new MapRibbonService(new MapGeometryService()), new MapRenderService());
}

describe('MapLinePainter', () => {
  it('заливает однотонные ленты группы одним путём: шва и двойной плотности нет', () => {
    const context = contextStub();
    const styles = fillStyles(context);
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [
        road({ id: 1 }),
        road({
          id: 2,
          points: [
            [0, 60],
            [120, 40],
            [240, 60],
          ],
        }),
      ],
      mapOpacity: 55,
      scale: 1,
    });

    // Слоёв затухания ровно `steps` на обе ленты: слияние не удваивает
    // заливку, иначе на стыке была бы двойная плотность.
    expect(styles.filter((style) => style === '#9c7b4a')).toHaveLength(MAP_LINE_ROAD.dirt.fade.steps);
  });

  it('разные цвета остаются отдельными группами', () => {
    const context = contextStub();
    const styles = fillStyles(context);
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [
        road({ id: 1, decor: { water: false, road: 'paved' } }),
        road({ id: 2, color: '#c5c6c6', decor: { water: false, road: 'paved' } }),
      ],
      mapOpacity: 55,
      scale: 1,
    });

    expect(styles.filter((style) => style === '#9c7b4a')).toHaveLength(1);
    expect(styles.filter((style) => style === '#c5c6c6')).toHaveLength(1);
    expect(context.stroke).toHaveBeenCalledTimes(2);
  });

  it('у реки есть мелководье и отмель вместо обводки', () => {
    const context = contextStub();
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [line({ id: 1, decor: { water: true, depth: 50, depthWidth: 88 } })],
      mapOpacity: 55,
      scale: 1,
    });

    // Заливка, профиль глубины, мелководье и отмель — мелкими ступенями.
    // Обводки у воды нет: на общем виде урез ещё не включается.
    expect(context.fill.mock.calls.length).toBeGreaterThan(20);
    expect(context.stroke).not.toHaveBeenCalled();
  });

  it('берег — сплошная мягкая тень, а не отдельные пятна', () => {
    const context = contextStub();
    const styles: string[] = [];
    (
      context as unknown as {
        fill: (this: { fillStyle: string }) => void;
      }
    ).fill = vi.fn(function (this: { fillStyle: string }) {
      styles.push(this.fillStyle);
    });
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [line({ id: 1, decor: { water: true, depth: 50, depthWidth: 88 } })],
      mapOpacity: 55,
      scale: 9,
    });

    // Тень берега заливается ступенями на всю длину: сплошной наклон от
    // воды к траве, без просветов между пятнами.
    expect(styles.filter((style) => style === '#3a3323').length).toBeGreaterThan(1);
  });

  it('течение появляется только на близком плане', () => {
    const far = contextStub();
    const near = contextStub();
    const options = {
      lines: [line({ id: 1, decor: { water: true, depth: 50, depthWidth: 88 } })],
      mapOpacity: 55,
    };
    painter().paint(far as unknown as CanvasRenderingContext2D, { ...options, scale: 0.7 });
    painter().paint(near as unknown as CanvasRenderingContext2D, { ...options, scale: 5 });

    // Росчерки течения — мягкие спрайты: вблизи их заметно больше.
    expect(near.drawImage.mock.calls.length).toBeGreaterThan(far.drawImage.mock.calls.length);
  });

  it('обрезает детали воды контуром русла: светлая кромка не выходит на берег', () => {
    const context = contextStub();
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [line({ id: 1, decor: { water: true, depth: 50, depthWidth: 88 } })],
      mapOpacity: 55,
      scale: 9,
    });

    expect(context.clip).toHaveBeenCalled();
  });

  it('урез появляется только на близком плане', () => {
    const far = contextStub();
    const near = contextStub();
    const options = {
      lines: [line({ id: 1, decor: { water: true, depth: 50, depthWidth: 88 } })],
      mapOpacity: 55,
    };
    painter().paint(far as unknown as CanvasRenderingContext2D, { ...options, scale: 1 });
    painter().paint(near as unknown as CanvasRenderingContext2D, { ...options, scale: 9 });

    expect(far.stroke).not.toHaveBeenCalled();
    expect(near.stroke).toHaveBeenCalled();
    // Ширина нити задана в экранных px: на 9× это ~0.75 px.
    expect(near.lineWidth).toBeCloseTo(0.75 / 9, 3);
  });

  it('отмель светлая, а тёмной береговой тени нет', () => {
    const context = contextStub();
    const styles: string[] = [];
    (
      context as unknown as {
        fill: (this: { fillStyle: string }) => void;
      }
    ).fill = vi.fn(function (this: { fillStyle: string }) {
      styles.push(this.fillStyle);
    });
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [line({ id: 1, decor: { water: true, depth: 50, depthWidth: 88 } })],
      mapOpacity: 55,
      scale: 9,
    });

    // Тёмная береговая тень превращала край в абрис. Остаётся только
    // светлая отмель на одном берегу — её и проверяем.
    expect(styles).toContain('#c6dfe0');
    expect(styles).not.toContain('#1d3b42');
  });

  it('отмель — продольная полоса, а не куски с градиентом: шва на повороте нет', () => {
    const context = contextStub();
    const linear = vi.fn(() => ({ addColorStop: vi.fn() }));
    (context as unknown as { createLinearGradient: typeof linear }).createLinearGradient = linear;
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [line({ id: 1, decor: { water: true, depth: 50, depthWidth: 88 } })],
      mapOpacity: 55,
      scale: 9,
    });

    // Градиент строился на каждый кусок ленты по своему сэмплу: на прямой шва
    // не было, а на повороте направление скакало. Теперь градиентов нет.
    expect(linear).not.toHaveBeenCalled();
  });

  it('кладёт обочину мостовой до заливки, чтобы дорога перекрыла её изнутри', () => {
    const context = contextStub();
    const styles = fillStyles(context);
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 1, decor: { water: false, road: 'paved' } })],
      mapOpacity: 55,
      scale: 4,
    });

    const shoulder = styles.indexOf(MAP_LINE_ROAD.shoulder.color);
    const fill = styles.indexOf('#9c7b4a');
    expect(shoulder).toBeGreaterThanOrEqual(0);
    expect(fill).toBeGreaterThan(shoulder);
  });

  it('сыплет крошку грунта из-под полотна и не на камень', () => {
    const context = contextStub();
    const styles = fillStyles(context);
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 1, decor: { water: false, road: 'paved' } })],
      mapOpacity: 55,
      scale: 4,
    });

    // Крошка обрезается полотном: клип по прямоугольнику с вырезанными
    // дорогами, поэтому на мостовую она не попадает.
    const evenOdd = context.clip.mock.calls.some((call) => call[1] === 'evenodd');
    expect(evenOdd).toBe(true);

    // Крошка — тот же грунт: цвет дорожной подложки и зерно грунта.
    const crumb = styles.indexOf(MAP_LINE_ROAD.dirt.base.color);
    const fill = styles.indexOf('#9c7b4a');
    expect(crumb).toBeGreaterThanOrEqual(0);
    expect(fill).toBeGreaterThan(crumb);
    expect(context.createPattern).toHaveBeenCalled();
  });

  it('кладёт поверх мостовой бордер и пыль цвета грунта', () => {
    const context = contextStub();
    const layers: { style: unknown; alpha: number }[] = [];
    context.fill = vi.fn(function (this: { fillStyle: unknown; globalAlpha: number }) {
      layers.push({ style: this.fillStyle, alpha: this.globalAlpha });
    });
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 1, decor: { water: false, road: 'paved' } })],
      mapOpacity: 55,
      scale: 4,
    });

    const ground = layers.filter((layer) => layer.style === MAP_LINE_ROAD.dirt.base.color);
    // Крошка, бордер и слои пыли — всё того же грунта.
    expect(ground.length).toBeGreaterThan(2);
    // Пыль — самый прозрачный слой: к краю градиента она сходит на нет.
    expect(Math.min(...ground.map((layer) => layer.alpha))).toBeLessThan(MAP_LINE_ROAD.paved.dust.alpha * 0.2);
  });

  it('тон и зерно грунта не зависят от зума', () => {
    for (const scale of [0.4, 4]) {
      const context = contextStub();
      const styles = fillStyles(context);
      painter().paint(context as unknown as CanvasRenderingContext2D, {
        lines: [road({ id: 1 })],
        mapOpacity: 55,
        scale,
      });

      expect(styles).toContain(MAP_LINE_ROAD.dirt.base.color);
      expect(context.createPattern).toHaveBeenCalled();
    }
  });

  it('у грунта край тает слоями той же земли, а не обводкой', () => {
    const context = contextStub();
    const styles = fillStyles(context);
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 1 })],
      mapOpacity: 55,
      scale: 4,
    });

    const steps = MAP_LINE_ROAD.dirt.fade.steps;
    const color = styles.filter((style) => style === '#9c7b4a').length;
    const base = styles.filter((style) => style === MAP_LINE_ROAD.dirt.base.color).length;
    // Каждый слой — цвет и подложка заново: прозрачность нарастает к ядру,
    // а не обрывается кромкой. Материал у края тот же, поэтому обводки нет.
    expect(color).toBe(steps);
    expect(base).toBe(steps);
    expect(context.createPattern).toHaveBeenCalled();
    expect(context.stroke).not.toHaveBeenCalled();
    expect(context.drawImage).toHaveBeenCalled();
  });

  it('гасит альфу распыления: декор после дорог не становится прозрачным', () => {
    const context = contextStub();
    const alphas: number[] = [];
    context.save = vi.fn(() => alphas.push(context.globalAlpha));
    context.restore = vi.fn(() => {
      const previous = alphas.pop();
      if (previous !== undefined) context.globalAlpha = previous;
    });
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 1 })],
      mapOpacity: 55,
      scale: 4,
    });

    // Раньше последняя полоса кромки оставляла альфу 0.06 на контексте, и
    // города с лесом после дорог рисовались почти невидимыми.
    expect(context.globalAlpha).toBe(1);
  });

  it('на мостовой кладёт раствор и камни, а не грунтовое распыление', () => {
    const context = contextStub();
    const styles = fillStyles(context);
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 2, decor: { water: false, road: 'paved' } })],
      mapOpacity: 55,
      scale: 4,
    });

    expect(styles).toContain(MAP_LINE_ROAD.paved.mortar.color);
    expect(styles).toContain(MAP_LINE_ROAD.paved.base.color);
    expect(context.drawImage).toHaveBeenCalled();
  });

  it('обрезает фактуру дороги контуром ленты', () => {
    const context = contextStub();
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 3 })],
      mapOpacity: 55,
      scale: 4,
    });

    expect(context.clip).toHaveBeenCalled();
    const clipOrder = context.clip.mock.invocationCallOrder[0];
    const imageOrder = context.drawImage.mock.invocationCallOrder[0];
    expect(clipOrder).toBeLessThan(imageOrder);
  });

  it('на общем виде не рисует фактуру покрытия', () => {
    const context = contextStub();
    const styles = fillStyles(context);
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 4 })],
      mapOpacity: 55,
      scale: 0.4,
    });

    expect(styles).toContain(MAP_LINE_ROAD.dirt.base.color);
    expect(context.drawImage).not.toHaveBeenCalled();
  });

  it('грунт и мостовая одного цвета остаются разными группами', () => {
    const context = contextStub();
    const styles = fillStyles(context);
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 5 }), road({ id: 6, decor: { water: false, road: 'paved' } })],
      mapOpacity: 55,
      scale: 1,
    });

    // Разное покрытие нельзя сливать в одну группу: у каждой своя подложка.
    expect(styles).toContain(MAP_LINE_ROAD.dirt.base.color);
    expect(styles).toContain(MAP_LINE_ROAD.paved.base.color);
  });

  it('пропускает ленту под перетаскиванием', () => {
    const context = contextStub();
    const styles = fillStyles(context);
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [
        road({ id: 1, decor: { water: false, road: 'paved' } }),
        road({ id: 2, decor: { water: false, road: 'paved' } }),
      ],
      mapOpacity: 55,
      scale: 1,
      skipId: 2,
    });

    expect(styles.filter((style) => style === '#9c7b4a')).toHaveLength(1);
    expect(context.stroke).toHaveBeenCalledTimes(1);
  });

  it('рисует перетаскиваемую ленту тем же путём', () => {
    const context = contextStub();
    const styles = fillStyles(context);
    painter().paintOne(
      context as unknown as CanvasRenderingContext2D,
      road({ id: 7, decor: { water: false, road: 'paved' } }),
      {
        mapOpacity: 55,
        scale: 2,
      },
    );

    expect(styles.filter((style) => style === '#9c7b4a')).toHaveLength(1);
    expect(context.stroke).toHaveBeenCalledTimes(1);
    expect(context.lineWidth).toBeCloseTo(0.5);
  });

  it('держит сегментные ленты отдельно и с градиентом перехода', () => {
    const context = contextStub();
    const styles = fillStyles(context);
    const linear = vi.fn(() => ({ addColorStop: vi.fn() }));
    (context as unknown as { createLinearGradient: typeof linear }).createLinearGradient = linear;
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [
        road({
          id: 1,
          segments: [
            { speed: 7000, color: null },
            { speed: 1000, color: '#b7a98a' },
          ],
        }),
      ],
      mapOpacity: 55,
      scale: 1,
    });

    // Два участка цвета и переход-градиент между ними; фактура дороги
    // красит своими цветами и в счёт не идёт.
    expect(styles.filter((style) => style === '#9c7b4a')).toHaveLength(MAP_LINE_ROAD.dirt.fade.steps);
    expect(styles.filter((style) => style === '#b7a98a')).toHaveLength(MAP_LINE_ROAD.dirt.fade.steps);
    expect(linear).toHaveBeenCalled();
  });
});
