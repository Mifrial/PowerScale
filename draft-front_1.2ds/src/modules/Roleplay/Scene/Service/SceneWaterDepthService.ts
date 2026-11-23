import { Texture } from 'pixi.js';
import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';
import type { SceneBounds } from '@/modules/Roleplay/Scene/Dto/SceneBounds';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneWaterObstacle } from '@/modules/Roleplay/Scene/Dto/SceneWaterObstacle';
import type { SceneWaterObstacleField } from '@/modules/Roleplay/Scene/Dto/SceneWaterObstacleField';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import { signedDistanceField } from '@/modules/Roleplay/Scene/Service/SceneSurfaceDistance';
import { sceneCurveService } from '@/modules/Roleplay/Scene/Service/Instance/sceneCurveService';
import { sceneGeometryService } from '@/modules/Roleplay/Scene/Service/Instance/sceneGeometryService';
import { sceneRibbonService } from '@/modules/Roleplay/Scene/Service/Instance/sceneRibbonService';

/** Ширина мелководной полосы у берега в ипари. */
const SHALLOW_BAND_IPARI = 0.9;

/** Запас поля за урезом в ипари: место для наката и нормалей. */
const MARGIN_IPARI = 1.0;

/** Разрешение запекания по длинной стороне. */
const MAX_CELLS = 1024;

/** Минимальная сторона сетки. */
const MIN_CELLS = 2;

/** Потолок шкалы глубины в ипари: дальше цвет толщи всё равно не меняется. */
const MAX_DEPTH_IPARI = 3;

/** Продление поля за концы реки в ипари: глубина у торца остаётся полной. */
const FIELD_END_IPARI = 2;

/** Цвет мелководья у берега. */
const SHALLOW: [number, number, number] = [0x9a, 0xd0, 0xe0];

/** Цвет глубокой воды. */
const DEEP: [number, number, number] = [0x1f, 0x54, 0x70];

/** Прозрачность воды у самого уреза и на глубине. */
const EDGE_ALPHA = 0.3;
const DEEP_ALPHA = 0.88;

/** Амплитуда шума глубины в ипари: кромка мелководья гуляет вдоль берега. */
const NOISE_IPARI = 0.4;

/** Пустой список островов: общий экземпляр, чтобы не аллоцировать на каждый вызов. */
const NO_HOLES: readonly ScenePoint[][] = [];

/** Пустой набор оснований: общий экземпляр для воды без предметов. */
const NO_OBSTACLES: readonly SceneWaterObstacle[] = [];

/** Поле глубины водоёма: сетка расстояний, текстура данных и готовая рампа. */
export interface SceneWaterDepth {
  /** Границы поля: силуэт воды плюс запас под накат. */
  bounds: SceneBounds;
  /** Границы самого водоёма, без запаса. */
  water: SceneBounds;
  /** Размер клетки в единицах сцены. */
  cell: number;
  cols: number;
  rows: number;
  /** Расстояние до берега в единицах сцены, с шумом; вне воды — ноль. */
  depth: Float32Array;
  /** Масштаб знаковой дистанции в текстуре данных, единицы сцены. */
  scale: number;
  /**
   * Данные для шейдеров: R — знаковая дистанция до берега (плюс внутри),
   * G — силуэт водоёма с мягким краем.
   */
  data: Texture;
  /** Готовый градиент глубины с прозрачностью по силуэту. */
  texture: Texture;
}

/**
 * Поле глубины воды.
 *
 * Считается один раз на элемент и пересчитывается только при смене геометрии:
 * расстояние до берега даёт плавный градиент без полос, ширину мелководья,
 * кромку пены и глубину под объектом. Это единственный источник правды о том,
 * насколько глубоко в воде стоит дерево, камень или персонаж.
 *
 * Поле шире силуэта на запас: накату и нормалям нужны данные и за урезом,
 * иначе вода не сможет наехать на берег. Знаковая дистанция пишется в
 * текстуру данных — по ней шейдеры строят поглощение, кромку и преломление.
 */
/** Заглушка для воды без предметов: шейдер отсекает её флагом. */
const EMPTY_OBSTACLE_FIELD: SceneWaterObstacleField = {
  bounds: { x: 0, y: 0, width: 1, height: 1 },
  distanceScale: 1,
  data: Texture.WHITE,
};

export class SceneWaterDepthService {
  private readonly cache = new Map<number, { key: string; field: SceneWaterDepth }>();

  private readonly obstacleCache = new Map<number, { key: string; field: SceneWaterObstacleField }>();

  /** Ключ дырок по массиву контуров: контуры те же между вызовами, хэш — один раз. */
  private readonly holeKeys = new WeakMap<readonly ScenePoint[][], string>();

  /**
   * Поле элемента; повторный вызов возвращает закэшированное.
   *
   * @param holes Контуры суши внутри воды: острова. Из маски вырезаются, чтобы
   * мель, накат и мокрый песок считались и у берега острова, а не только у
   * внешнего уреза водоёма.
   */
  field(
    element: SceneElement,
    resolution: number,
    endPads: readonly [number, number] = [0, 0],
    holes: readonly ScenePoint[][] = NO_HOLES,
  ): SceneWaterDepth {
    const key = `${Math.max(1, resolution)}|${endPads[0]},${endPads[1]}|${JSON.stringify(element.shape)}|${this.holesKey(holes)}`;
    const cached = this.cache.get(element.id);
    if (cached !== undefined && cached.key === key) {
      return cached.field;
    }

    if (cached !== undefined) {
      if (cached.field.texture !== Texture.WHITE) {
        cached.field.texture.destroy(true);
      }
      if (cached.field.data !== Texture.WHITE) {
        cached.field.data.destroy(true);
      }
    }

    const field = this.bake(element, resolution, endPads, holes);
    this.cache.set(element.id, { key, field });

    return field;
  }

  /**
   * SDF оснований предметов на сетке поля глубины.
   *
   * Расстояние до реального полигона даёт пену по форме непроходимой
   * площадки. Текстура кэшируется вместе с водой: пока не изменилась
   * геометрия или основания, перепекать нечего.
   */
  obstacleField(
    element: SceneElement,
    resolution: number,
    endPads: readonly [number, number] = [0, 0],
    obstacles: readonly SceneWaterObstacle[] = NO_OBSTACLES,
  ): SceneWaterObstacleField {
    if (obstacles.length === 0) {
      return EMPTY_OBSTACLE_FIELD;
    }

    const field = this.field(element, resolution, endPads);
    const key = `${Math.max(1, resolution)}|${endPads[0]},${endPads[1]}|${JSON.stringify(obstacles)}`;
    const cached = this.obstacleCache.get(element.id);
    if (cached !== undefined && cached.key === key) {
      return cached.field;
    }

    if (cached !== undefined && cached.field.data !== Texture.WHITE) {
      cached.field.data.destroy(true);
    }

    const baked = this.bakeObstacles(field, resolution, obstacles);
    this.obstacleCache.set(element.id, { key, field: baked });

    return baked;
  }

  /** Глубина в точке в единицах сцены; вне водоёма — ноль. */
  depthAt(
    element: SceneElement,
    resolution: number,
    point: ScenePoint,
    endPads: readonly [number, number] = [0, 0],
    holes: readonly ScenePoint[][] = NO_HOLES,
  ): number {
    const field = this.field(element, resolution, endPads, holes);
    const column = Math.round((point[0] - field.bounds.x) / field.cell - 0.5);
    const row = Math.round((point[1] - field.bounds.y) / field.cell - 0.5);
    if (column < 0 || row < 0 || column >= field.cols || row >= field.rows) {
      return 0;
    }

    return field.depth[row * field.cols + column];
  }

  /** Ключ дырок для кэша: контуры сравниваются по геометрии, а не по ссылке. */
  private holesKey(holes: readonly ScenePoint[][]): string {
    if (holes.length === 0) {
      return '';
    }

    const cached = this.holeKeys.get(holes);
    if (cached !== undefined) {
      return cached;
    }

    const key = holes
      .map(
        (contour) =>
          `${contour.length}:${contour.map((point) => `${Math.round(point[0])},${Math.round(point[1])}`).join(';')}`,
      )
      .join('|');
    this.holeKeys.set(holes, key);

    return key;
  }

  /** Освобождает текстуры и кэш. */
  destroy(): void {
    this.cache.forEach(({ field }) => {
      if (field.texture !== Texture.WHITE) {
        field.texture.destroy(true);
      }
      if (field.data !== Texture.WHITE) {
        field.data.destroy(true);
      }
    });
    this.cache.clear();
    this.obstacleCache.forEach(({ field }) => {
      if (field.data !== Texture.WHITE) {
        field.data.destroy(true);
      }
    });
    this.obstacleCache.clear();
  }

  private bake(
    element: SceneElement,
    resolution: number,
    endPads: readonly [number, number],
    holes: readonly ScenePoint[][],
  ): SceneWaterDepth {
    const water = sceneGeometryService.bounds(element.shape);
    // Конец реки — не берег: даже если вода обрывается внутри поля, глубина
    // не должна выклиниваться. Поле всегда продлевает оба конца, а геометрия
    // и обводка — только там, где торец надо спрятать под обрезку.
    const fieldPast = Math.max(2, resolution * FIELD_END_IPARI);
    const fieldPads: readonly [number, number] =
      element.shape.type === 'path' ? [Math.max(endPads[0], fieldPast), Math.max(endPads[1], fieldPast)] : [0, 0];
    const contour = this.contour(element.shape, fieldPads);
    const span = contour.length >= 3 ? boundsOfPoints(contour) : water;
    const margin = Math.max(2, resolution * MARGIN_IPARI);
    const originX = span.x - margin;
    const originY = span.y - margin;
    const width = Math.max(1, span.width) + margin * 2;
    const height = Math.max(1, span.height) + margin * 2;
    const cell = Math.max(1, Math.max(width, height) / MAX_CELLS);
    const cols = Math.max(MIN_CELLS, Math.ceil(width / cell));
    const rows = Math.max(MIN_CELLS, Math.ceil(height / cell));
    // Границы выровнены по сетке: текстура покрывает ровно cols×rows клеток,
    // иначе выборка по мировым координатам уезжала бы на краю поля.
    const bounds: SceneBounds = { x: originX, y: originY, width: cols * cell, height: rows * cell };

    const mask = this.rasterize(element.shape, contour, bounds, cell, cols, rows, holes);
    const signed = signedDistanceField(mask, cols, rows);
    // Поле печётся по клеткам: без сглаживания на границах клеток видны
    // прямые швы, а при приближении — квадратная сетка. Мягкий фильтр
    // оставляет урез на месте, но убирает ступеньки производной.
    const smooth = smoothGrid(signed, cols, rows);
    const noise = this.noiseOf(element.id);
    // Цвет уходит в глубину уже в пределах мелководной полосы: иначе узкая
    // река остаётся бледной, а глубина читается только в одной точке.
    const limit = Math.max(1, resolution * SHALLOW_BAND_IPARI);
    // Шкала кодирования должна покрывать всю глубину: иначе в текстуре
    // дальше мелководной полосы глубина насыщается, и поглощение в шейдере
    // не отличает середину реки от мели. Сверху шкалу режем: без потолка
    // широкий водоём отдаёт весь 8-битный диапазон на глубину, которая
    // всё равно утонула в цвете толщи, и градиент у берега идёт ступенями.
    let deepest = 0;
    for (let index = 0; index < smooth.length; index += 1) {
      if (smooth[index] > deepest) {
        deepest = smooth[index];
      }
    }
    const scale = Math.max(limit, Math.min(deepest * cell, MAX_DEPTH_IPARI * Math.max(1, resolution)));
    const amplitude = Math.max(1, resolution * NOISE_IPARI);
    const depth = new Float32Array(cols * rows);
    const canvas = document.createElement('canvas');
    canvas.width = cols;
    canvas.height = rows;
    const context = canvas.getContext('2d');
    const image = context?.createImageData(cols, rows);
    const data = image?.data;
    const dataCanvas = document.createElement('canvas');
    dataCanvas.width = cols;
    dataCanvas.height = rows;
    const dataContext = dataCanvas.getContext('2d');
    const dataImage = dataContext?.createImageData(cols, rows);
    const field = dataImage?.data;

    for (let row = 0; row < rows; row += 1) {
      for (let column = 0; column < cols; column += 1) {
        const index = row * cols + column;
        const edge = smooth[index] * cell;
        const worldX = bounds.x + (column + 0.5) * cell;
        const worldY = bounds.y + (row + 0.5) * cell;
        const value = edge > 0 ? Math.max(0, edge + noise(worldX, worldY) * amplitude) : 0;
        depth[index] = value;

        if (data !== undefined) {
          const t = Math.min(1, value / limit);
          const color = this.mix(t);
          const alpha = EDGE_ALPHA + (DEEP_ALPHA - EDGE_ALPHA) * this.smooth(t);
          data[index * 4] = color[0];
          data[index * 4 + 1] = color[1];
          data[index * 4 + 2] = color[2];
          data[index * 4 + 3] = Math.round(alpha * 255 * mask[index]);
        }

        if (field !== undefined) {
          // 0.5 — урез: знаковая дистанция хранится со знаком в R.
          field[index * 4] = Math.round(Math.min(1, Math.max(0, (edge / scale) * 0.5 + 0.5)) * 255);
          field[index * 4 + 1] = Math.round(Math.min(1, Math.max(0, mask[index])) * 255);
          field[index * 4 + 2] = 0;
          field[index * 4 + 3] = 255;
        }
      }
    }

    let texture: Texture;
    if (context !== null && image !== undefined) {
      context.putImageData(image, 0, 0);
      texture = Texture.from(canvas);
      texture.source.scaleMode = 'linear';
    } else {
      texture = Texture.WHITE;
    }

    let dataTexture: Texture;
    if (dataContext !== null && dataImage !== undefined) {
      dataContext.putImageData(dataImage, 0, 0);
      dataTexture = Texture.from(dataCanvas);
      dataTexture.source.scaleMode = 'linear';
    } else {
      dataTexture = Texture.WHITE;
    }

    return { bounds, water, cell, cols, rows, depth, scale, data: dataTexture, texture };
  }

  /** Запекает знаковую дистанцию до оснований и направление её градиента. */
  private bakeObstacles(
    field: SceneWaterDepth,
    resolution: number,
    obstacles: readonly SceneWaterObstacle[],
  ): SceneWaterObstacleField {
    const { cols, rows, cell, bounds } = field;
    const mask = new Float32Array(cols * rows);
    const polygons = obstacles.map((obstacle) => [...obstacle.points]);

    for (let row = 0; row < rows; row += 1) {
      for (let column = 0; column < cols; column += 1) {
        const point: ScenePoint = [bounds.x + (column + 0.5) * cell, bounds.y + (row + 0.5) * cell];
        mask[row * cols + column] = polygons.some((polygon) => sceneGeometryService.pointInPolygon(point, polygon))
          ? 1
          : 0;
      }
    }

    const signed = smoothGrid(signedDistanceField(mask, cols, rows), cols, rows);
    const distanceScale = Math.max(1, resolution * SCENE_WATER_OBSTACLES.distanceIpari);
    const canvas = document.createElement('canvas');
    canvas.width = cols;
    canvas.height = rows;
    const context = canvas.getContext('2d');
    const image = context?.createImageData(cols, rows);

    if (context !== null && image !== undefined) {
      const data = image.data;
      for (let row = 0; row < rows; row += 1) {
        for (let column = 0; column < cols; column += 1) {
          const index = row * cols + column;
          const distance = signed[index] * cell;
          const gradientX =
            signed[row * cols + Math.min(cols - 1, column + 1)] - signed[row * cols + Math.max(0, column - 1)];
          const gradientY =
            signed[Math.min(rows - 1, row + 1) * cols + column] - signed[Math.max(0, row - 1) * cols + column];
          const length = Math.hypot(gradientX, gradientY) || 1;
          const offset = index * 4;
          data[offset] = Math.round(Math.min(1, Math.max(0, (distance / distanceScale) * 0.5 + 0.5)) * 255);
          data[offset + 1] = Math.round(((gradientX / length) * 0.5 + 0.5) * 255);
          data[offset + 2] = Math.round(((gradientY / length) * 0.5 + 0.5) * 255);
          data[offset + 3] = 255;
        }
      }
      context.putImageData(image, 0, 0);
      const dataTexture = Texture.from(canvas);
      dataTexture.source.scaleMode = 'linear';

      return { bounds, distanceScale, data: dataTexture };
    }

    return { bounds, distanceScale, data: Texture.WHITE };
  }

  /** Растровая маска силуэта: 1 внутри, 0 снаружи, с мягким краем. */
  private rasterize(
    shape: SceneShape,
    contour: ScenePoint[],
    bounds: SceneBounds,
    cell: number,
    cols: number,
    rows: number,
    holes: readonly ScenePoint[][],
  ): Float32Array {
    const canvas = document.createElement('canvas');
    canvas.width = cols;
    canvas.height = rows;
    const context = canvas.getContext('2d');
    const mask = new Float32Array(cols * rows);
    if (context === null) {
      return mask;
    }

    // Клетка квадратная: иначе дистанционное преобразование считало бы
    // расстояние по разным осям по-разному.
    const scale = 1 / cell;
    const toX = (value: number): number => (value - bounds.x) * scale;
    const toY = (value: number): number => (value - bounds.y) * scale;
    context.fillStyle = '#fff';
    context.beginPath();
    if (shape.type === 'rect') {
      context.rect(toX(shape.x), toY(shape.y), shape.w * scale, shape.h * scale);
    } else if (shape.type === 'circle') {
      context.ellipse(toX(shape.cx), toY(shape.cy), shape.r * scale, shape.r * scale, 0, 0, Math.PI * 2);
    } else {
      if (contour.length < 3) {
        return mask;
      }

      context.moveTo(toX(contour[0][0]), toY(contour[0][1]));
      for (let index = 1; index < contour.length; index += 1) {
        context.lineTo(toX(contour[index][0]), toY(contour[index][1]));
      }

      context.closePath();
    }

    context.fill();

    // Острова — дырки: вода должна знать, где кончается суша, иначе у берега
    // острова не будет ни мели, ни наката, ни мокрого песка.
    if (holes.length > 0) {
      context.globalCompositeOperation = 'destination-out';
      context.beginPath();
      for (const hole of holes) {
        if (hole.length < 3) {
          continue;
        }

        context.moveTo(toX(hole[0][0]), toY(hole[0][1]));
        for (let index = 1; index < hole.length; index += 1) {
          context.lineTo(toX(hole[index][0]), toY(hole[index][1]));
        }

        context.closePath();
      }

      context.fill();
      context.globalCompositeOperation = 'source-over';
    }

    const pixels = context.getImageData(0, 0, cols, rows).data;
    for (let index = 0; index < cols * rows; index += 1) {
      mask[index] = pixels[index * 4 + 3] / 255;
    }

    return mask;
  }

  /** Контур фигуры в мировых координатах. */
  private contour(shape: SceneShape, endPads: readonly [number, number]): ScenePoint[] {
    const tolerance = sceneCurveService.toleranceFor(1);
    if (shape.type === 'path') {
      return sceneRibbonService.outline(
        shape.points,
        shape.handles ?? [],
        shape.widths,
        tolerance,
        0,
        endPads[0],
        endPads[1],
      );
    }

    if (shape.type === 'polygon') {
      return sceneCurveService.flattenContour(shape.points, shape.handles ?? [], tolerance);
    }

    return [];
  }

  /** Мягкий шум: несколько волн, чтобы кромка мелководья не была параллельной. */
  private noiseOf(seed: number): (x: number, y: number) => number {
    const random = (): number => {
      seed = (seed * 1664525 + 1013904223) % 4294967296;

      return seed / 4294967296;
    };
    // Длина волны — сотни единиц сцены: кромка мелководья должна гулять
    // вдоль берега длинными участками. Короткие волны давали «гребешок» из
    // полос у кромки, который читался как лёд.
    const waves = Array.from({ length: 3 }, () => {
      const frequency = 0.016 + random() * 0.022;

      return {
        fx: frequency * (random() > 0.5 ? 1 : -1) * (0.6 + random() * 0.8),
        fy: frequency * (random() > 0.5 ? 1 : -1) * (0.6 + random() * 0.8),
        phase: random() * Math.PI * 2,
      };
    });

    return (x: number, y: number): number => {
      let value = 0;
      for (const wave of waves) {
        value += Math.sin(wave.fx * x + wave.fy * y + wave.phase);
      }

      return value / waves.length;
    };
  }

  /** Цвет на глубине `t`: от мелководья к глубине. */
  private mix(t: number): [number, number, number] {
    const k = this.smooth(t);

    return [
      Math.round(SHALLOW[0] + (DEEP[0] - SHALLOW[0]) * k),
      Math.round(SHALLOW[1] + (DEEP[1] - SHALLOW[1]) * k),
      Math.round(SHALLOW[2] + (DEEP[2] - SHALLOW[2]) * k),
    ];
  }

  private smooth(t: number): number {
    const clamped = Math.min(1, Math.max(0, t));

    return clamped * clamped * (3 - 2 * clamped);
  }
}

/**
 * Мягкое сглаживание поля по 3×3: убирает ступеньки на границах клеток.
 *
 * Поле дистанции считается по клеткам, поэтому производная меняется скачком
 * на каждой границе. При приближении это читалось квадратной сеткой поверх
 * воды. Фильтр сдвигает урез меньше чем на клетку — на глаз незаметно.
 */
function smoothGrid(values: Float32Array, cols: number, rows: number): Float32Array {
  const result = new Float32Array(values.length);
  const weights = [1, 2, 1];
  for (let row = 0; row < rows; row += 1) {
    for (let column = 0; column < cols; column += 1) {
      let sum = 0;
      let total = 0;
      for (let offsetY = -1; offsetY <= 1; offsetY += 1) {
        const y = Math.min(rows - 1, Math.max(0, row + offsetY));
        for (let offsetX = -1; offsetX <= 1; offsetX += 1) {
          const x = Math.min(cols - 1, Math.max(0, column + offsetX));
          const weight = weights[offsetX + 1] * weights[offsetY + 1];
          sum += values[y * cols + x] * weight;
          total += weight;
        }
      }

      result[row * cols + column] = sum / total;
    }
  }

  return result;
}

/**
 * Границы набора точек в единицах сцены.
 */
function boundsOfPoints(points: ScenePoint[]): SceneBounds {
  let minX = Number.POSITIVE_INFINITY;
  let minY = Number.POSITIVE_INFINITY;
  let maxX = Number.NEGATIVE_INFINITY;
  let maxY = Number.NEGATIVE_INFINITY;
  for (const point of points) {
    minX = Math.min(minX, point[0]);
    minY = Math.min(minY, point[1]);
    maxX = Math.max(maxX, point[0]);
    maxY = Math.max(maxY, point[1]);
  }

  return { x: minX, y: minY, width: Math.max(0, maxX - minX), height: Math.max(0, maxY - minY) };
}
