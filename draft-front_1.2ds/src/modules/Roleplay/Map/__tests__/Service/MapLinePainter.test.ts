import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import type { MapLine } from '@/modules/Roleplay/Map/Dto/MapLine';
import { MapGeometryService } from '@/modules/Roleplay/Map/Service/MapGeometryService';
import { MapRibbonService } from '@/modules/Roleplay/Map/Service/MapRibbonService';
import { MapRenderService } from '@/modules/Roleplay/Map/Service/MapRenderService';
import { MapLinePainter } from '@/modules/Roleplay/Map/Service/MapLinePainter';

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
      fillRect: vi.fn(),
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

function painter(): MapLinePainter {
  return new MapLinePainter(new MapRibbonService(new MapGeometryService()), new MapRenderService());
}

describe('MapLinePainter', () => {
  it('заливает однотонные ленты группы одним путём: шва и двойной плотности нет', () => {
    const context = contextStub();
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 1 }), road({ id: 2, points: [[0, 60], [120, 40], [240, 60]] })],
      mapOpacity: 55,
      scale: 1,
    });

    expect(context.fill).toHaveBeenCalledTimes(1);
    expect(context.stroke).toHaveBeenCalledTimes(1);
  });

  it('разные цвета остаются отдельными группами', () => {
    const context = contextStub();
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 1 }), road({ id: 2, color: '#c5c6c6' })],
      mapOpacity: 55,
      scale: 1,
    });

    expect(context.fill).toHaveBeenCalledTimes(2);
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

  it('берег рисуется пятнами до заливки, а не сплошной полосой', () => {
    const context = contextStub();
    const order: string[] = [];
    (
      context as unknown as { fill: () => void; drawImage: () => void }
    ).fill = vi.fn(() => {
      order.push('fill');
    });
    (
      context as unknown as { drawImage: () => void }
    ).drawImage = vi.fn(() => {
      order.push('drawImage');
    });
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [line({ id: 1, decor: { water: true, depth: 50, depthWidth: 88 } })],
      mapOpacity: 55,
      scale: 9,
    });

    // Пятна берега ложатся на траву до заливки: вода перекрывает их
    // внутреннюю часть, и отдельной полосы-тени у русла нет.
    expect(order).toContain('drawImage');
    expect(order.indexOf('drawImage')).toBeLessThan(order.indexOf('fill'));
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
    (
      context as unknown as { createLinearGradient: typeof linear }
    ).createLinearGradient = linear;
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [line({ id: 1, decor: { water: true, depth: 50, depthWidth: 88 } })],
      mapOpacity: 55,
      scale: 9,
    });

    // Градиент строился на каждый кусок ленты по своему сэмплу: на прямой шва
    // не было, а на повороте направление скакало. Теперь градиентов нет.
    expect(linear).not.toHaveBeenCalled();
  });

  it('пропускает ленту под перетаскиванием', () => {
    const context = contextStub();
    painter().paint(context as unknown as CanvasRenderingContext2D, {
      lines: [road({ id: 1 }), road({ id: 2 })],
      mapOpacity: 55,
      scale: 1,
      skipId: 2,
    });

    expect(context.fill).toHaveBeenCalledTimes(1);
    expect(context.stroke).toHaveBeenCalledTimes(1);
  });

  it('рисует перетаскиваемую ленту тем же путём', () => {
    const context = contextStub();
    painter().paintOne(context as unknown as CanvasRenderingContext2D, road({ id: 7 }), {
      mapOpacity: 55,
      scale: 2,
    });

    expect(context.fill).toHaveBeenCalledTimes(1);
    expect(context.stroke).toHaveBeenCalledTimes(1);
    expect(context.lineWidth).toBeCloseTo(0.5);
  });

  it('держит сегментные ленты отдельно и с градиентом перехода', () => {
    const context = contextStub();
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

    // Два участка цвета и переход между ними.
    expect(context.fill).toHaveBeenCalledTimes(3);
  });
});
