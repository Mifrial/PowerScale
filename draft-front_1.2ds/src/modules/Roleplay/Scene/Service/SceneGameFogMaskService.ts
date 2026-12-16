import { SCENE_FOG_OVERLAY } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FOG_OVERLAY';

/** Точка контура в единицах сцены. */
export interface SceneGameFogPoint {
  x: number;
  y: number;
}

interface BoundaryEdge {
  sx: number;
  sy: number;
  ex: number;
  ey: number;
  dir: number;
  used: boolean;
}

/**
 * Отрисовка маски тумана войны боя в текстуру.
 *
 * Сервер отдаёт битовую маску в occupancy-клетках. Вместо заливки клеток
 * квадратами клиент извлекает границы областей (видимой, известной) и
 * превращает их в гладкие кривые: углы и ступени клеток сглаживаются
 * гауссовым сглаживанием контура в единицах сцены, поэтому линия не зависит
 * от размера клетки. Это только отображение: форма видимости на сервере не
 * меняется.
 */
export class SceneGameFogMaskService {
  /**
   * Рисует сглаженную маску на канве.
   *
   * @param context Контекст канвы.
   * @param canvasWidth Ширина канвы, пиксели.
   * @param canvasHeight Высота канвы, пиксели.
   * @param gridWidth Ширина маски, клетки.
   * @param gridHeight Высота маски, клетки.
   * @param cell Размер клетки маски, единицы сцены.
   * @param resolution Единиц сцены в ипари.
   * @param visible Биты видимых клеток.
   * @param explored Биты разведанных клеток.
   * @param marginPx Запас вокруг поля под размытие, пиксели.
   */
  draw(
    context: CanvasRenderingContext2D,
    canvasWidth: number,
    canvasHeight: number,
    gridWidth: number,
    gridHeight: number,
    cell: number,
    resolution: number,
    visible: Uint8Array,
    explored: Uint8Array,
    marginPx = 0,
  ): void {
    const sceneWidth = Math.max(1, gridWidth * cell);
    const sceneHeight = Math.max(1, gridHeight * cell);
    const knownBytes = new Uint8Array(visible.length);
    for (let index = 0; index < knownBytes.length; index += 1) {
      knownBytes[index] = visible[index] | explored[index];
    }

    const known = this.contours(gridWidth, gridHeight, cell, resolution, knownBytes);
    const shown = this.contours(gridWidth, gridHeight, cell, resolution, visible);

    const surfaceWidth = canvasWidth + marginPx * 2;
    const surfaceHeight = canvasHeight + marginPx * 2;
    context.save();
    context.setTransform(1, 0, 0, 1, 0, 0);
    context.clearRect(0, 0, surfaceWidth, surfaceHeight);
    context.fillStyle = this.rgba(SCENE_FOG_OVERLAY.unknownColor, SCENE_FOG_OVERLAY.unknownAlpha);
    context.fillRect(0, 0, surfaceWidth, surfaceHeight);
    context.setTransform(
      canvasWidth / sceneWidth,
      0,
      0,
      canvasHeight / sceneHeight,
      marginPx,
      marginPx,
    );

    if (known.length > 0) {
      context.globalCompositeOperation = 'destination-out';
      context.fillStyle = '#000';
      this.fillLoops(context, known);
      context.globalCompositeOperation = 'source-over';
      context.fillStyle = this.rgba(SCENE_FOG_OVERLAY.exploredColor, SCENE_FOG_OVERLAY.exploredAlpha);
      this.fillLoops(context, known);
    }

    if (shown.length > 0) {
      context.globalCompositeOperation = 'destination-out';
      context.fillStyle = '#000';
      this.fillLoops(context, shown);
    }

    context.restore();
  }

  /**
   * Извлекает сглаженные замкнутые контуры области.
   *
   * @param width Ширина маски unpadded, клетки.
   * @param height Высота маски, клетки.
   * @param cell Размер клетки маски, единицы сцены.
   * @param resolution Единиц сцены в ипари.
   * @param bytes Биты области.
   * @returns Замкнутые контуры в единицах сцены.
   */
  contours(
    width: number,
    height: number,
    cell: number,
    resolution: number,
    bytes: Uint8Array,
  ): SceneGameFogPoint[][] {
    if (width <= 0 || height <= 0) {
      return [];
    }

    const ipariPerCell = cell / Math.max(1, resolution);
    const sigmaIpari = Math.max(
      SCENE_FOG_OVERLAY.edgeSmoothIpari,
      SCENE_FOG_OVERLAY.edgeSmoothCellFactor * ipariPerCell,
    );
    const sigmaCells = Math.max(0.25, sigmaIpari / Math.max(0.000001, ipariPerCell));
    const pad = Math.max(2, Math.ceil(sigmaCells * 4) + 2);
    const paddedWidth = width + pad * 2;
    const paddedHeight = height + pad * 2;
    const samples = new Uint8Array(paddedWidth * paddedHeight);
    for (let row = 0; row < paddedHeight; row += 1) {
      const sourceRow = Math.max(0, Math.min(height - 1, row - pad));
      for (let column = 0; column < paddedWidth; column += 1) {
        const sourceColumn = Math.max(0, Math.min(width - 1, column - pad));
        samples[row * paddedWidth + column] = this.maskBit(
          bytes,
          sourceRow * width + sourceColumn,
        )
          ? 1
          : 0;
      }
    }

    const edges: BoundaryEdge[] = [];
    const outgoing = new Map<number, number[]>();
    const vertexKey = (x: number, y: number): number => y * (paddedWidth + 1) + x;
    const addEdge = (sx: number, sy: number, ex: number, ey: number, dir: number): void => {
      const id = edges.length;
      edges.push({ sx, sy, ex, ey, dir, used: false });
      const key = vertexKey(sx, sy);
      const list = outgoing.get(key);
      if (list === undefined) {
        outgoing.set(key, [id]);
      } else {
        list.push(id);
      }
    };

    for (let row = 0; row < paddedHeight; row += 1) {
      for (let column = 0; column < paddedWidth; column += 1) {
        if (samples[row * paddedWidth + column] !== 1) {
          continue;
        }
        if (row === 0 || samples[(row - 1) * paddedWidth + column] === 0) {
          addEdge(column, row, column + 1, row, 0);
        }
        if (column === paddedWidth - 1 || samples[row * paddedWidth + column + 1] === 0) {
          addEdge(column + 1, row, column + 1, row + 1, 1);
        }
        if (row === paddedHeight - 1 || samples[(row + 1) * paddedWidth + column] === 0) {
          addEdge(column + 1, row + 1, column, row + 1, 2);
        }
        if (column === 0 || samples[row * paddedWidth + column - 1] === 0) {
          addEdge(column, row + 1, column, row, 3);
        }
      }
    }

    const result: SceneGameFogPoint[][] = [];
    for (let startId = 0; startId < edges.length; startId += 1) {
      if (edges[startId].used) {
        continue;
      }
      const startEdge = edges[startId];
      const points: SceneGameFogPoint[] = [];
      let currentId = startId;
      let guard = edges.length + 1;
      while (guard > 0) {
        guard -= 1;
        const edge = edges[currentId];
        edge.used = true;
        points.push({ x: edge.sx - pad, y: edge.sy - pad });
        if (edge.ex === startEdge.sx && edge.ey === startEdge.sy && points.length > 1) {
          break;
        }

        const candidates = outgoing.get(vertexKey(edge.ex, edge.ey)) ?? [];
        let nextId = -1;
        for (const turn of [1, 0, 3, 2]) {
          const wanted = (edge.dir + turn) % 4;
          for (const candidateId of candidates) {
            if (!edges[candidateId].used && edges[candidateId].dir === wanted) {
              nextId = candidateId;
              break;
            }
          }
          if (nextId >= 0) {
            break;
          }
        }
        if (nextId < 0) {
          break;
        }
        currentId = nextId;
      }

      const simplified = this.simplifyLoop(points);
      if (simplified.length < 3) {
        continue;
      }
      const smoothed = this.smoothLoop(simplified, sigmaCells);
      if (smoothed.length < 3) {
        continue;
      }
      result.push(smoothed.map((point) => ({ x: point.x * cell, y: point.y * cell })));
    }

    return result;
  }

  /** Убирает промежуточные точки на прямых участках клеточной границы. */
  private simplifyLoop(points: readonly SceneGameFogPoint[]): SceneGameFogPoint[] {
    const result: SceneGameFogPoint[] = [];
    const count = points.length;
    for (let index = 0; index < count; index += 1) {
      const previous = points[(index - 1 + count) % count];
      const current = points[index];
      const next = points[(index + 1) % count];
      const dx = Math.sign(current.x - previous.x);
      const dy = Math.sign(current.y - previous.y);
      const nx = Math.sign(next.x - current.x);
      const ny = Math.sign(next.y - current.y);
      if (dx !== nx || dy !== ny) {
        result.push(current);
      }
    }

    return result;
  }

  /** Равномерно пересэмплирует и сглаживает замкнутый контур. */
  private smoothLoop(points: readonly SceneGameFogPoint[], sigmaCells: number): SceneGameFogPoint[] {
    const total = this.loopLength(points);
    if (total <= 0) {
      return [];
    }
    const step = Math.max(0.5, sigmaCells / 4);
    const count = Math.max(4, Math.round(total / step));
    const spacing = total / count;
    const resampled: SceneGameFogPoint[] = [];
    let target = 0;
    let accumulated = 0;
    const countPoints = points.length;
    for (let index = 0; index < countPoints; index += 1) {
      const from = points[index];
      const to = points[(index + 1) % countPoints];
      const dx = to.x - from.x;
      const dy = to.y - from.y;
      const length = Math.hypot(dx, dy);
      if (length <= 0) {
        continue;
      }
      while (target < accumulated + length && resampled.length < count) {
        const t = (target - accumulated) / length;
        resampled.push({ x: from.x + dx * t, y: from.y + dy * t });
        target += spacing;
      }
      accumulated += length;
    }
    if (resampled.length < 4) {
      return resampled;
    }

    const radius = Math.min(
      Math.max(1, Math.ceil((sigmaCells * 3) / spacing)),
      Math.max(1, Math.floor(resampled.length / 4)),
    );
    const smoothed: SceneGameFogPoint[] = [];
    for (let index = 0; index < resampled.length; index += 1) {
      let sumX = 0;
      let sumY = 0;
      let sumWeight = 0;
      for (let offset = -radius; offset <= radius; offset += 1) {
        const position = ((index + offset) % resampled.length + resampled.length) % resampled.length;
        const distance = offset * spacing;
        const weight = Math.exp(-0.5 * (distance / sigmaCells) ** 2);
        sumX += resampled[position].x * weight;
        sumY += resampled[position].y * weight;
        sumWeight += weight;
      }
      smoothed.push({ x: sumX / sumWeight, y: sumY / sumWeight });
    }

    return smoothed;
  }

  /** Длина замкнутого контура. */
  private loopLength(points: readonly SceneGameFogPoint[]): number {
    let total = 0;
    for (let index = 0; index < points.length; index += 1) {
      const from = points[index];
      const to = points[(index + 1) % points.length];
      total += Math.hypot(to.x - from.x, to.y - from.y);
    }

    return total;
  }

  /** Заливает набор контуров кривыми через середины отрезков. */
  private fillLoops(context: CanvasRenderingContext2D, loops: readonly SceneGameFogPoint[][]): void {
    context.beginPath();
    for (const loop of loops) {
      if (loop.length < 3) {
        continue;
      }
      const last = loop[loop.length - 1];
      const first = loop[0];
      context.moveTo((last.x + first.x) / 2, (last.y + first.y) / 2);
      for (let index = 0; index < loop.length; index += 1) {
        const point = loop[index];
        const next = loop[(index + 1) % loop.length];
        context.quadraticCurveTo(point.x, point.y, (point.x + next.x) / 2, (point.y + next.y) / 2);
      }
      context.closePath();
    }
    context.fill('evenodd');
  }

  /** Цвет с прозрачностью в CSS-строку. */
  private rgba(color: number, alpha: number): string {
    return `rgba(${(color >> 16) & 0xff}, ${(color >> 8) & 0xff}, ${color & 0xff}, ${alpha})`;
  }

  /** Бит клетки в little-endian маске. */
  private maskBit(bytes: Uint8Array, index: number): boolean {
    const byte = bytes[Math.floor(index / 8)];

    return byte !== undefined && (byte & (1 << (index % 8))) !== 0;
  }
}

export const sceneGameFogMaskService = new SceneGameFogMaskService();
