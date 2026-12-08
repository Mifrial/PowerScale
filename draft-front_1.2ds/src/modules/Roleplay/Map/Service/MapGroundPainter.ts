import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSeedPoint } from '@/modules/Roleplay/Map/Service/MapDecorService';
import type { MapAreaEdge, MapAreaEdgeSample } from '@/modules/Roleplay/Map/Service/MapAreaEdge';
import { MAP_TERRAIN_SEAM, type MapTerrainSeamProfile } from '@/modules/Roleplay/Map/Constant/Map/MAP_TERRAIN_SEAM';
import { MapGeometryService } from '@/modules/Roleplay/Map/Service/MapGeometryService';
import { mixHex, parseHex, withAlpha } from '@/modules/Roleplay/Map/Utils/color';
import { pathHash } from '@/modules/Roleplay/Map/Utils/pathHash';
import { seededRandom } from '@/modules/Roleplay/Map/Utils/seededRandom';

/** Геометрия, которая нужна подложке: площадь и попадание точки. */
export interface MapGroundGeometry {
  polygonArea(polygon: MapPoint[]): number;
  pointInPolygon(point: MapPoint, polygon: MapPoint[]): boolean;
}

/** Пятно подложки: место, размер и слой тона. */
export interface MapGroundBlob {
  x: number;
  y: number;
  /** Радиус по X, px мира. */
  radius: number;
  /** Сжатие по Y: пятна не идеальные круги. */
  squash: number;
  /** 0 — светлее заливки, 1 — темнее, 2 — лесная подстилка. */
  tone: number;
  /** Прозрачность пятна. */
  alpha: number;
}

/** Сэмпл настоящего контура: точка, нормаль и доля периметра. */
export interface MapSeamSample {
  point: MapPoint;
  /** Единичная нормаль сегмента: по ней пятно уходит от контура. */
  normal: MapPoint;
  /** Пройденная доля периметра 0..1: по ней гуляет ширина кромки. */
  progress: number;
}

/** Всё, что нужно подложке от области и холста. */
export interface MapGroundPaintOptions {
  areaId: number;
  /** Полигон области: по нему раскладываются пятна. */
  polygon: MapPoint[];
  /** Тот же полигон готовым путём: клип и юбка. */
  path: Path2D;
  /** Выеденный контур: клип грунта, очистка с запасом и кромка. */
  edge?: MapAreaEdge;
  /** Цвет заливки уже на подложке: тона считаются от него, а не от чистого цвета. */
  baseColor: string;
  /** Что лежит под заливкой: лес, луг или сухая земля полей. */
  profile: MapGroundProfile;
  /** Точки засева: из них собирается маска плотности крон. */
  points: MapSeedPoint[];
  /** Зерно засева; 0 — id области. */
  seed: number;
  /** Высота спрайта по коду, px мира при 100 %. */
  sizeOf: (code: string) => number;
  /** Экранных пикселей на единицу мира. */
  pixelScale: number;
  /** Счётчик правок: маска пересобирается вместе с картой. */
  revision: number;
  /** Видимая часть мира: пятна за кадром не тратят заливку. */
  visible?: { minX: number; minY: number; maxX: number; maxY: number };
}

/** Профиль подложки: что именно лежит под заливкой области. */
export type MapGroundProfile = MapTerrainSeamProfile;

/** Предел пятен на область: гигантский полигон не должен съедать кадр. */
const MAX_BLOBS = 1400;
/** Сколько разных форм клочка запекается на цвет. */
const FLAKE_VARIANTS = 5;
/** Во сколько раз маска плотности мельче мира. */
const MASK_SCALE = 4;
const MASK_TINT = '#101d10';

/** Настройки профиля: форма пятен, тона, заливка и фактура. */
interface GroundProfile {
  /** Пятен на 10 000 px² по слоям: крупные, средние, мелкие. */
  blobs: { large: number; medium: number; small: number };
  /** Радиусы пятен, px мира. */
  radius: { large: [number, number]; medium: [number, number]; small: [number, number] };
  /** Прозрачность пятен. */
  alpha: { large: [number, number]; medium: [number, number]; small: [number, number] };
  /** Куда уводятся тона от цвета заливки. */
  tones: { light: string; dark: string; litter: string };
  /** Ровная заливка под пятнами: цвет, доля подмеса и прозрачность. */
  wash: { target: string; mix: number; alpha: number };
  /** Фактура тайла; null — профиль без мелкого шума. */
  grain: { contrast: number; gain: number; max: number; litterCut: number } | null;
  /** Маска плотности крон и корни стволов за контуром. */
  canopy: boolean;
}

/**
 * Подложки по типу земли.
 *
 * Лес живёт пятнами мха и подстилки под кронами. Луг — крупными волнами
 * рельефа без подстилки: мелкие пятна на нём читаются как грязь. Поле —
 * тёплыми разводами сухой земли под жнивьём.
 */
const GROUND_PROFILES: Record<MapGroundProfile, GroundProfile> = {
  canopy: {
    blobs: { large: 7, medium: 8, small: 3 },
    radius: { large: [28, 68], medium: [10, 28], small: [5, 18] },
    alpha: { large: [0.22, 0.32], medium: [0.18, 0.26], small: [0.22, 0.34] },
    tones: { light: '#b7c68f', dark: '#0a120a', litter: '#7a6140' },
    wash: { target: '#0a120a', mix: 0.55, alpha: 0.26 },
    grain: { contrast: 2.6, gain: 0.85, max: 0.45, litterCut: 0.65 },
    canopy: true,
  },
  turf: {
    blobs: { large: 1.6, medium: 2.2, small: 0 },
    radius: { large: [90, 220], medium: [36, 90], small: [0, 0] },
    alpha: { large: [0.1, 0.16], medium: [0.08, 0.13], small: [0, 0] },
    tones: { light: '#cfd3a3', dark: '#22301a', litter: '#22301a' },
    wash: { target: '#22301a', mix: 0.34, alpha: 0.1 },
    grain: { contrast: 2, gain: 0.6, max: 0.2, litterCut: 2 },
    canopy: false,
  },
  dry: {
    blobs: { large: 2.4, medium: 3, small: 0 },
    radius: { large: [60, 150], medium: [22, 60], small: [0, 0] },
    alpha: { large: [0.1, 0.16], medium: [0.08, 0.14], small: [0, 0] },
    tones: { light: '#f2e4ae', dark: '#6f6031', litter: '#93793c' },
    wash: { target: '#6f6031', mix: 0.24, alpha: 0.12 },
    grain: { contrast: 1.9, gain: 0.75, max: 0.28, litterCut: 0.6 },
    canopy: false,
  },
};

/**
 * Подложка земли под заливкой области.
 *
 * Заливка области — один цвет, поэтому между объектами читается ровное поле.
 * Подложка разбивает его пятнами в палитре области. У леса это мох и
 * подстилка под кронами, и маска плотности засева даёт глубину: под сгустками
 * темнее, на прогалинах светлее. У луга и полей — крупные волны рельефа без
 * подстилки. Всё производное от уже сохранённых данных, новых полей нет.
 */
export class MapGroundPainter {
  private readonly layouts = new Map<string, MapGroundBlob[]>();

  /** Маски плотности крон: одна картинка на область и правку. */
  private readonly masks = new Map<string, MapGroundMask>();

  /** Мягкие диски по цвету: тона и тень подложки. */
  private readonly discs = new Map<string, HTMLCanvasElement>();

  /** Плотные клочья кромки: у них край резче диска подложки. */
  private readonly flakes = new Map<string, HTMLCanvasElement>();

  /** Тайл, выедающий середину клочка: пятно не должно быть наклейкой. */

  /** Тайлы крупы по цвету заливки. */
  private readonly grains = new Map<string, HTMLCanvasElement>();

  /** Кромка области: пятна родного тона по обе стороны контура. */
  private readonly seams = new Map<string, MapGroundBlob[]>();

  /** Сэмплы контура: точки с нормалями переиспользуются всеми слоями. */
  private readonly samples = new Map<string, { samples: MapSeamSample[]; perimeter: number }>();

  constructor(private readonly geometry: MapGroundGeometry = new MapGeometryService()) {}

  /** Рисует землю в мировых координатах: грунт в контуре и корни за ним. */
  paint(context: CanvasRenderingContext2D, options: MapGroundPaintOptions): void {
    if (options.polygon.length < 3) return;

    const profile = GROUND_PROFILES[options.profile];
    const blobs = this.layoutOf(options);
    if (blobs.length === 0) return;

    // Тона считаются от текущего цвета: смена цвета области не пересобирает
    // раскладку, но сразу перекрашивает пятна.
    const tones = this.tonesOf(options.baseColor, profile);

    // Земля под стволами, вышедшими за контур, рисуется до клипа: это корни
    // засева, а не ровная полоса по границе полигона.
    if (profile.canopy) this.paintOutliers(context, options, tones, profile);

    const path = options.edge?.path ?? options.path;

    // Поздняя область владеет своим контуром: без очистки земля раннего леса
    // просвечивает сквозь полупрозрачную подложку гари и красит её в зелёный.
    // Запас на бугры: язык наружу тоже должен очистить чужой грунт.
    this.wipe(context, options);

    context.save();
    context.clip(path);
    // Ровная подложка чуть отходит от заливки: пятна поверх должны иметь опору.
    context.fillStyle = withAlpha(mixHex(options.baseColor, profile.wash.target, profile.wash.mix), profile.wash.alpha);
    context.fill(path);
    for (const blob of blobs) {
      // На общем плане крупа мельче двух экранных пикселей не читается.
      if (blob.radius * options.pixelScale < 2) continue;
      if (!this.visible(blob, options.visible)) continue;
      const sprite = this.discOf(tones[blob.tone]);
      if (sprite === null) continue;
      const height = blob.radius * blob.squash;
      context.globalAlpha = blob.alpha;
      context.drawImage(sprite, blob.x - blob.radius, blob.y - height, blob.radius * 2, height * 2);
    }
    context.globalAlpha = 1;

    // Тайл: на 5–9× крупные пятна читаются как ровный тон, нужна фактура.
    const grain = profile.grain === null ? null : this.grainOf(options.baseColor, tones, profile);
    if (grain !== null) {
      const pattern = context.createPattern(grain, 'repeat');
      if (pattern !== null) {
        context.globalAlpha = 1;
        context.fillStyle = pattern;
        context.fill(path);
        context.globalAlpha = 1;
      }
    }

    const mask = profile.canopy ? this.maskOf(options) : null;
    if (mask !== null) {
      context.globalAlpha = 0.6;
      context.drawImage(mask.canvas, mask.minX, mask.minY, mask.width, mask.height);
      context.globalAlpha = 1;
    }
    context.restore();
  }

  /**
   * Стирает прежний грунт внутри контура области.
   *
   * Вынесено отдельно: когда земля рисуется через маску кромки, грунт
   * собирается на своём слое, а чужой нужно стереть прямо на сцене.
   */
  private wipe(context: CanvasRenderingContext2D, options: MapGroundPaintOptions): void {
    const path = options.edge?.path ?? options.path;
    const pad = options.edge?.amplitude ?? 0;
    const bounds = boundsOf(options.polygon);
    context.save();
    context.clip(path);
    context.clearRect(
      bounds.minX - pad,
      bounds.minY - pad,
      bounds.maxX - bounds.minX + pad * 2,
      bounds.maxY - bounds.minY + pad * 2,
    );
    context.restore();
  }

  /**
   * Крошка по кромке: мелкие куски грунта по обе стороны выеденного контура.
   *
   * Линию среза уже выели бугры контура; крошка докрывает остатки шва и даёт
   * песчинки на чужой земле. Рисуется после всех заливок грунта, но до
   * деревьев: следующий грунт не затирает чужую кромку своим `clearRect`.
   */
  paintSeam(context: CanvasRenderingContext2D, options: MapGroundPaintOptions): void {
    const blobs = this.seamOf(options);
    if (blobs.length === 0) return;
    const profile = GROUND_PROFILES[options.profile];
    const tones = this.seamTonesOf(options.baseColor, options.profile);

    context.save();
    for (const blob of blobs) {
      if (blob.radius * options.pixelScale < 1.2) continue;
      if (!this.visible(blob, options.visible)) continue;
      // Вариант формы стабилен: он выводится из места пятна, а не из кадра.
      const variant = ((Math.round(blob.x) ^ Math.round(blob.y)) >>> 0) % FLAKE_VARIANTS;
      const sprite = this.plateOf(tones[blob.tone], options.baseColor, profile, variant);
      if (sprite === null) continue;
      const height = blob.radius * blob.squash;
      context.globalAlpha = blob.alpha;
      context.drawImage(sprite, blob.x - blob.radius, blob.y - height, blob.radius * 2, height * 2);
    }
    context.globalAlpha = 1;
    context.restore();
  }

  /**
   * Раскладка крошки: пятна вдоль выеденного контура, в обе стороны.
   *
   * Без кромки (например, у объектов) берётся сам полигон. Контур не меняется
   * и здесь — смещение есть только у пятен.
   */
  seamOf(options: Pick<MapGroundPaintOptions, 'areaId' | 'polygon' | 'profile' | 'seed' | 'edge'>): MapGroundBlob[] {
    const edge = options.edge;
    const contour = edge?.points ?? options.polygon;
    const key = `${options.profile}:${options.areaId}:${pathHash(contour)}:${options.seed}`;
    const cached = this.seams.get(key);
    if (cached !== undefined) {
      this.seams.delete(key);
      this.seams.set(key, cached);

      return cached;
    }

    const { samples, perimeter } = this.seamSamplesOf(contour, edge?.samples);
    if (samples.length === 0) return [];

    const seed = ((options.seed || options.areaId || 1) ^ pathHash(contour)) >>> 0;
    const random = seededRandom(seed);
    const blobs: MapGroundBlob[] = [];
    for (const layer of MAP_TERRAIN_SEAM.crumbs) {
      const planned = Math.round(perimeter / layer.spacing);
      const count = Math.max(6, Math.min(layer.max, planned));
      for (let index = 0; index < count; index += 1) {
        const sample = samples[Math.floor(random() * samples.length) % samples.length];
        // Сумма трёх бросков даёт горб у кромки: ближе к ней крошки больше.
        const shift = ((random() + random() + random()) / 1.5 - 1) * layer.spread;
        const radius = layer.radius[0] + (layer.radius[1] - layer.radius[0]) * random() ** 1.6;
        blobs.push({
          x: sample.point[0] + sample.normal[0] * shift,
          y: sample.point[1] + sample.normal[1] * shift,
          radius: Math.max(1, radius),
          squash: 0.55 + random() * 0.45,
          tone: random() < MAP_TERRAIN_SEAM.light ? 0 : 1,
          alpha: layer.alpha[0] + random() * (layer.alpha[1] - layer.alpha[0]),
        });
      }
    }

    this.seams.set(key, blobs);
    if (this.seams.size > 64) {
      const oldest = this.seams.keys().next().value;
      if (oldest !== undefined) this.seams.delete(oldest);
    }

    return blobs;
  }

  /** Сэмплы настоящего контура: точка, нормаль и доля периметра. */
  private seamSamplesOf(
    polygon: MapPoint[],
    prepared?: MapAreaEdgeSample[],
  ): { samples: MapSeamSample[]; perimeter: number } {
    const perimeter = perimeterOf(polygon);
    if (prepared !== undefined && prepared.length > 0) return { samples: prepared, perimeter };

    const key = String(pathHash(polygon));
    const cached = this.samples.get(key);
    if (cached !== undefined) return cached;

    const empty = { samples: [], perimeter };
    if (polygon.length < 3 || perimeter < MAP_TERRAIN_SEAM.minPerimeter) return empty;

    const step = Math.max(MAP_TERRAIN_SEAM.step, perimeter / MAP_TERRAIN_SEAM.maxSamples);
    const samples: MapSeamSample[] = [];
    let distance = 0;
    for (let index = 0; index < polygon.length; index += 1) {
      const from = polygon[index];
      const to = polygon[(index + 1) % polygon.length];
      const dx = to[0] - from[0];
      const dy = to[1] - from[1];
      const length = Math.hypot(dx, dy);
      if (length <= 1e-6) continue;
      // Нормаль контура: пятна уходят по ней в обе стороны, поэтому её
      // направление не важно — верх и низ кромки смешиваются одинаково.
      const normal: MapPoint = [-dy / length, dx / length];
      const steps = Math.max(1, Math.ceil(length / step));
      for (let shift = 0; shift < steps; shift += 1) {
        const t = shift / steps;
        samples.push({
          point: [from[0] + dx * t, from[1] + dy * t],
          normal,
          progress: (distance + length * t) / perimeter,
        });
      }
      distance += length;
    }

    const result = { samples: thin(samples, MAP_TERRAIN_SEAM.maxSamples), perimeter };
    this.samples.set(key, result);
    if (this.samples.size > 64) {
      const oldest = this.samples.keys().next().value;
      if (oldest !== undefined) this.samples.delete(oldest);
    }

    return result;
  }

  /** Раскладка пятен: детерминирована путём, зерном, профилем и id области. */
  layoutOf(options: Pick<MapGroundPaintOptions, 'areaId' | 'polygon' | 'seed' | 'profile'>): MapGroundBlob[] {
    const key = `${options.profile}:${options.areaId}:${pathHash(options.polygon)}:${options.seed}`;
    const cached = this.layouts.get(key);
    if (cached !== undefined) {
      this.layouts.delete(key);
      this.layouts.set(key, cached);

      return cached;
    }

    const area = Math.abs(this.geometry.polygonArea(options.polygon));
    if (area <= 0) return [];
    const profile = GROUND_PROFILES[options.profile];
    const density = (value: number) => Math.round((area / 10000) * value);
    const planned = density(profile.blobs.large) + density(profile.blobs.medium) + density(profile.blobs.small);
    // Гигантский полигон прореживаем целиком, сохраняя пропорции слоёв.
    const scale = planned > MAX_BLOBS ? MAX_BLOBS / planned : 1;
    const seed = (options.seed || options.areaId || 1) >>> 0;
    const layers: {
      radius: [number, number];
      alpha: [number, number];
      tone: number;
      flip: number;
      points: MapPoint[];
    }[] = [
      {
        radius: profile.radius.large,
        alpha: profile.alpha.large,
        tone: 0,
        flip: 0.35,
        points: this.scatter(
          options.polygon,
          area,
          Math.round(density(profile.blobs.large) * scale),
          80,
          seed ^ 0x1f123bb5,
        ),
      },
      {
        radius: profile.radius.medium,
        alpha: profile.alpha.medium,
        tone: 1,
        flip: 0.35,
        points: this.scatter(
          options.polygon,
          area,
          Math.round(density(profile.blobs.medium) * scale),
          85,
          seed ^ 0x7f4a7c15,
        ),
      },
      {
        radius: profile.radius.small,
        alpha: profile.alpha.small,
        tone: 2,
        flip: 0,
        points: this.scatter(
          options.polygon,
          area,
          Math.round(density(profile.blobs.small) * scale),
          90,
          seed ^ 0x51ed270b,
        ),
      },
    ];
    const blobs: MapGroundBlob[] = [];
    for (const layer of layers) {
      for (const point of layer.points) {
        blobs.push(this.blobOf(point, layer.radius, layer.alpha, layer.tone, layer.flip));
      }
    }

    this.layouts.set(key, blobs);
    if (this.layouts.size > 64) {
      const oldest = this.layouts.keys().next().value;
      if (oldest !== undefined) this.layouts.delete(oldest);
    }

    return blobs;
  }

  /** Тона подложки от цвета заливки: светлый, тёмный и подстилка. */
  private tonesOf(baseColor: string, profile: GroundProfile): string[] {
    return [
      mixHex(baseColor, profile.tones.light, 0.5),
      mixHex(baseColor, profile.tones.dark, 0.62),
      mixHex(profile.tones.litter, baseColor, 0.35),
    ];
  }

  /**
   * Тона кромки: та же земля, но без тени подложки и чуть светлее.
   *
   * Цвет берётся не от заливки, а от того, как земля выглядит на самом деле:
   * заливка полупрозрачная, и у леса под ней лежит тёмная подстилка. Иначе
   * клочья леса выходили светлыми клубами поверх собственного тёмного грунта.
   */
  private seamTonesOf(baseColor: string, profileKey: MapGroundProfile): string[] {
    const ground = GROUND_PROFILES[profileKey];
    // Клочок — не заливка, а сама земля: у леса она темнее цвета области,
    // потому что под кронами лежит подстилка.
    const base = mixHex(baseColor, ground.tones.dark, MAP_TERRAIN_SEAM.edges[profileKey].deepen);

    return [mixHex(base, ground.tones.light, 0.4), base];
  }

  /** Пятно пересекает кадр; без этого зум 9× заливает сотни больших кругов. */
  private visible(blob: MapGroundBlob, rect: MapGroundPaintOptions['visible']): boolean {
    if (!rect) return true;
    const height = blob.radius * blob.squash;

    return (
      blob.x + blob.radius >= rect.minX &&
      blob.x - blob.radius <= rect.maxX &&
      blob.y + height >= rect.minY &&
      blob.y - height <= rect.maxY
    );
  }

  /**
   * Корни, вышедшие за контур: мягкое пятно земли под каждым стволом.
   *
   * Широкая обводка контура на маленьких гарях и вырубках разливалась на
   * соседние области тёмным ореолом и читалась как тень от невидимого леса.
   * Пятно по точке засева повторяет реальную посадку и не выходит за неё.
   */
  /**
   * Земля под корнями, вышедшими за контур.
   *
   * Кусок тот же, что и на кромке, только крупнее: плотный огрызок грунта с
   * жёстким краем, а не мягкое пятно. Мягкий диск читался дымкой вокруг всего
   * леса и съедал рваный контур, ради которого всё и делается.
   */
  private paintOutliers(
    context: CanvasRenderingContext2D,
    options: MapGroundPaintOptions,
    tones: string[],
    profile: GroundProfile,
  ): void {
    context.save();
    for (const point of options.points) {
      if (!this.inRect(point.x, point.y, options.visible)) continue;
      if (this.geometry.pointInPolygon([point.x, point.y], options.polygon)) continue;
      const size = options.sizeOf(point.code) * point.size;
      if (size <= 0) continue;
      // Пятно по корню, а не по всей кроне: иначе край снова станет полосой.
      const radius = Math.max(7, size * 0.22);
      const variant = ((Math.round(point.x) ^ Math.round(point.y)) >>> 0) % FLAKE_VARIANTS;
      const sprite = this.plateOf(tones[1], options.baseColor, profile, variant);
      if (sprite === null) continue;
      context.drawImage(sprite, point.x - radius, point.y - radius * 0.75, radius * 2, radius * 1.5);
    }
    context.restore();
  }

  /** Точка в кадре: пятна за кадром не тратят заливку. */
  private inRect(x: number, y: number, rect: MapGroundPaintOptions['visible']): boolean {
    if (!rect) return true;

    return x >= rect.minX && x <= rect.maxX && y >= rect.minY && y <= rect.maxY;
  }

  /** Пятно с размером и прозрачностью из заданного коридора. */
  private blobOf(
    point: MapPoint,
    radius: [number, number],
    alpha: [number, number],
    tone: number,
    flip: number,
  ): MapGroundBlob {
    // Свой поток на точку: правка одного слоя не сдвигает остальные.
    const random = seededRandom(
      Math.round(point[0] * 73856093) ^ Math.round(point[1] * 19349663) ^ (tone * 0x9e3779b9),
    );

    return {
      x: point[0],
      y: point[1],
      radius: radius[0] + random() * (radius[1] - radius[0]),
      squash: 0.55 + random() * 0.35,
      // Часть пятен меняет тон: ровная масса одного цвета читается как грязь.
      tone: tone !== 2 && random() < flip ? (tone === 1 ? 0 : 1) : tone,
      alpha: alpha[0] + random() * (alpha[1] - alpha[0]),
    };
  }

  /** Сетка внутри полигона: ровная основа, без рядков и пустых полос. */
  private scatter(polygon: MapPoint[], area: number, count: number, jitter: number, seed: number): MapPoint[] {
    if (count <= 0) return [];
    const bounds = boundsOf(polygon);
    let cell = Math.sqrt(area / count);
    if (cell <= 0) return [];
    const spanX = Math.max(cell, bounds.maxX - bounds.minX);
    const spanY = Math.max(cell, bounds.maxY - bounds.minY);
    if ((spanX / cell) * (spanY / cell) > 20000) cell = Math.sqrt((spanX * spanY) / 20000);

    const columns = Math.max(1, Math.ceil((bounds.maxX - bounds.minX) / cell));
    const rows = Math.max(1, Math.ceil((bounds.maxY - bounds.minY) / cell));
    const spread = (jitter / 100) * cell * 0.5;
    const random = seededRandom(seed);
    const points: MapPoint[] = [];
    for (let row = 0; row < rows; row += 1) {
      for (let column = 0; column < columns; column += 1) {
        const x = bounds.minX + (column + 0.5) * cell + (random() - 0.5) * 2 * spread;
        const y = bounds.minY + (row + 0.5) * cell + (random() - 0.5) * 2 * spread;
        if (!this.geometry.pointInPolygon([x, y], polygon)) continue;
        points.push([x, y]);
      }
    }

    return points.length <= count ? points : thin(points, count);
  }

  /**
   * Тайл земли: мягкие волны тона в мировом масштабе.
   *
   * Раньше тайл собирался из тысяч точек — на 4–9× они читались как «перец».
   * Теперь это четыре октавы гладкого шума: крупные волны, средняя рябь и
   * мелкая крошка. Границы ячеек шума заворачиваются, поэтому тайл бесшовный, а
   * контраст держится в пределах лёгкой неровности почвы.
   */
  private grainOf(baseColor: string, tones: string[], profile: GroundProfile): HTMLCanvasElement | null {
    const key = `${baseColor}:${profile.tones.light}:${profile.tones.dark}`;
    const cached = this.grains.get(key);
    if (cached !== undefined) return cached;
    const grain = profile.grain;
    if (grain === null) return null;

    const size = 256;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) return null;

    const light = parseHex(tones[0]);
    const dark = parseHex(tones[1]);
    const litter = parseHex(tones[2]);
    if (!light || !dark || !litter) return null;

    const random = seededRandom(0x2f6e2b1);
    const octaves: { grid: NoiseGrid; weight: number }[] = [
      { grid: createNoiseGrid(random, 10), weight: 0.36 },
      { grid: createNoiseGrid(random, 26), weight: 0.26 },
      { grid: createNoiseGrid(random, 64), weight: 0.2 },
      { grid: createNoiseGrid(random, 160), weight: 0.18 },
    ];
    const image = context.createImageData(size, size);
    const data = image.data;
    const step = 1 / size;
    let cursor = 0;
    for (let y = 0; y < size; y += 1) {
      for (let x = 0; x < size; x += 1) {
        let noise = 0;
        for (const octave of octaves) {
          const cells = octave.grid.cells;
          noise += sampleNoise(octave.grid, x * step * cells, y * step * cells) * octave.weight;
        }
        // Мягкий шум даёт маленькую амплитуду: растягиваем её до читаемой,
        // но держим ниже порога «пятен». Луг — тише леса, поле — теплее.
        const delta = Math.max(-1, Math.min(1, (noise - 0.5) * grain.contrast));
        const strength = Math.min(grain.max, Math.abs(delta) * grain.gain);
        const color = delta < -grain.litterCut ? litter : delta < 0 ? dark : light;
        data[cursor] = color[0];
        data[cursor + 1] = color[1];
        data[cursor + 2] = color[2];
        data[cursor + 3] = Math.round(strength * 255);
        cursor += 4;
      }
    }
    context.putImageData(image, 0, 0);

    this.grains.set(key, canvas);
    if (this.grains.size > 12) {
      const oldest = this.grains.keys().next().value;
      if (oldest !== undefined) this.grains.delete(oldest);
    }

    return canvas;
  }

  /** Маска плотности крон: тёмные пятна под основаниями деревьев. */
  private maskOf(options: MapGroundPaintOptions): MapGroundMask | null {
    const pad = options.edge?.amplitude ?? 0;
    const key = `${options.areaId}:${options.revision}:${pathHash(options.polygon)}:${pad}`;
    const cached = this.masks.get(key);
    if (cached !== undefined) {
      this.masks.delete(key);
      this.masks.set(key, cached);

      return cached;
    }

    if (options.points.length === 0) return null;
    const tint = mixHex(options.baseColor, MASK_TINT, 0.7);
    const sprite = this.discOf(tint);
    if (sprite === null) return null;

    const bounds = boundsOf(options.polygon);
    // Бугры кромки выходят за габарит полигона: маска крон должна их накрыть.
    const minX = bounds.minX - pad;
    const minY = bounds.minY - pad;
    const width = Math.max(1, Math.ceil((bounds.maxX - bounds.minX + pad * 2) / MASK_SCALE));
    const height = Math.max(1, Math.ceil((bounds.maxY - bounds.minY + pad * 2) / MASK_SCALE));
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d');
    if (context === null) return null;

    // Мир → маска: точки засева ложатся в мелкую сетку один раз на правку.
    context.setTransform(1 / MASK_SCALE, 0, 0, 1 / MASK_SCALE, -minX / MASK_SCALE, -minY / MASK_SCALE);
    // Крон много и они перекрываются: большая альфа на точку быстро
    // насыщает маску и превращает подложку в ровное тёмное поле.
    context.globalAlpha = 0.075;
    for (const point of options.points) {
      const size = options.sizeOf(point.code) * point.size;
      if (size <= 0) continue;
      const radius = Math.max(5, size * 0.45);
      context.drawImage(sprite, point.x - radius, point.y - radius * 0.8, radius * 2, radius * 1.6);
    }

    const mask: MapGroundMask = {
      canvas,
      minX,
      minY,
      width: bounds.maxX - bounds.minX + pad * 2,
      height: bounds.maxY - bounds.minY + pad * 2,
    };
    this.masks.set(key, mask);
    if (this.masks.size > 24) {
      const oldest = this.masks.keys().next().value;
      if (oldest !== undefined) this.masks.delete(oldest);
    }

    return mask;
  }

  /** Мягкий диск нужного цвета: один спрайт на тон. */
  private discOf(color: string): HTMLCanvasElement | null {
    const cached = this.discs.get(color);
    if (cached !== undefined) return cached;

    const size = 64;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) return null;

    const center = size / 2;
    const gradient = context.createRadialGradient(center, center, 0, center, center, center);
    gradient.addColorStop(0, withAlpha(color, 1));
    gradient.addColorStop(0.45, withAlpha(color, 0.9));
    gradient.addColorStop(0.75, withAlpha(color, 0.45));
    gradient.addColorStop(1, withAlpha(color, 0));
    context.fillStyle = gradient;
    context.fillRect(0, 0, size, size);
    this.discs.set(color, canvas);
    if (this.discs.size > 24) {
      const oldest = this.discs.keys().next().value;
      if (oldest !== undefined) this.discs.delete(oldest);
    }

    return canvas;
  }

  /**
   * Кусок земли для кромки: форма, выедание и фактура грунта.
   *
   * Диск подложки на шве читался кругляшом и дымкой; нужен плотный огрызок
   * травы или пашни. Форма и фактура запекаются один раз на цвет и вариант,
   * в кадре остаётся один `drawImage`.
   */
  private plateOf(
    color: string,
    grainColor: string,
    profile: GroundProfile,
    variant: number,
  ): HTMLCanvasElement | null {
    const key = `${variant}:${color}`;
    const cached = this.flakes.get(key);
    if (cached !== undefined) return cached;

    const size = 64;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    if (context === null) return null;

    const center = size / 2;
    const random = seededRandom((0x51ed270b + variant * 7919) >>> 0);
    // Форма — замкнутая радиальная волна: силуэт куска земли амебовидный, без
    // пересечений кругов, а значит без острых внутренних углов. Три гармоники
    // дают округлые доли и заливы, а не звезду.
    const shape = document.createElement('canvas');
    shape.width = size;
    shape.height = size;
    const shapeContext = shape.getContext('2d');
    if (shapeContext === null) return null;
    const base = size * (0.3 + random() * 0.06);
    const phaseA = random() * Math.PI * 2;
    const phaseB = random() * Math.PI * 2;
    const phaseC = random() * Math.PI * 2;
    const lobes = 3;
    const wave = 2 + Math.floor(random() * 2);
    shapeContext.fillStyle = '#ffffff';
    shapeContext.beginPath();
    for (let index = 0; index <= 96; index += 1) {
      const angle = (index / 96) * Math.PI * 2;
      const radius =
        base *
        (1 +
          0.24 * Math.sin(lobes * angle + phaseA) +
          0.16 * Math.sin(wave * angle + phaseB) +
          0.09 * Math.sin((lobes + wave + 1) * angle + phaseC));
      const x = center + Math.cos(angle) * radius;
      const y = center + Math.sin(angle) * radius;
      if (index === 0) shapeContext.moveTo(x, y);
      else shapeContext.lineTo(x, y);
    }
    shapeContext.closePath();
    shapeContext.fill();
    context.drawImage(shape, 0, 0);

    // Цвет куска: та земля, из которой он вырезан.
    context.globalCompositeOperation = 'source-in';
    context.fillStyle = color;
    context.fillRect(0, 0, size, size);
    context.globalCompositeOperation = 'source-atop';

    // Пятна мха и подстилки внутри куска: без них край читается наклейкой.
    const tones = this.tonesOf(grainColor, profile);
    const speckles = 5 + Math.floor(random() * 5);
    for (let speckle = 0; speckle < speckles; speckle += 1) {
      const radius = 2 + random() * 5;
      const x = random() * size;
      const y = random() * size;
      context.globalAlpha = 0.18 + random() * 0.24;
      context.fillStyle = random() < 0.5 ? tones[0] : tones[1];
      context.beginPath();
      context.arc(x, y, radius, 0, Math.PI * 2);
      context.fill();
    }
    context.globalAlpha = 1;

    const grain = profile.grain === null ? null : this.grainOf(grainColor, tones, profile);
    if (grain !== null) {
      // Крупа ложится несколько раз: один проход тайла слишком бледный, и
      // кусок земли читался ровным пятном.
      for (let pass = 0; pass < 3; pass += 1) {
        const offsetX = Math.floor(random() * (grain.width - size));
        const offsetY = Math.floor(random() * (grain.height - size));
        context.drawImage(grain, offsetX, offsetY, size, size, 0, 0, size, size);
      }
    }
    context.globalCompositeOperation = 'source-over';

    // Мягкий ободок: край хлопья не обрывается ступенькой, а тает на доле
    // радиуса. Радиус пропорционален куску, поэтому на приближении ободок
    // растёт вместе с ним, а не сжимается в нитку.
    context.globalCompositeOperation = 'destination-in';
    context.filter = 'blur(5px)';
    context.drawImage(shape, 0, 0);
    context.filter = 'none';
    context.globalCompositeOperation = 'source-over';

    this.flakes.set(key, canvas);
    if (this.flakes.size > 96) {
      const oldest = this.flakes.keys().next().value;
      if (oldest !== undefined) this.flakes.delete(oldest);
    }

    return canvas;
  }
}

interface MapGroundMask {
  canvas: HTMLCanvasElement;
  minX: number;
  minY: number;
  width: number;
  height: number;
}

/** Решётка гладкого шума: значения в узлах и число ячеек. */
interface NoiseGrid {
  cells: number;
  values: Float32Array;
}

/** Случайные значения в узлах решётки; одинаковое зерно даёт тот же тайл. */
function createNoiseGrid(random: () => number, cells: number): NoiseGrid {
  const values = new Float32Array(cells * cells);
  for (let index = 0; index < values.length; index += 1) values[index] = random();

  return { cells, values };
}

/** Гладкая выборка шума с заворотом координат: тайл сходится по краям. */
function sampleNoise(grid: NoiseGrid, x: number, y: number): number {
  const cells = grid.cells;
  const x0 = Math.floor(x) % cells;
  const y0 = Math.floor(y) % cells;
  const fx = x - Math.floor(x);
  const fy = y - Math.floor(y);
  const sx = fx * fx * (3 - 2 * fx);
  const sy = fy * fy * (3 - 2 * fy);
  const x1 = (x0 + 1) % cells;
  const y1 = (y0 + 1) % cells;
  const values = grid.values;
  const top = values[y0 * cells + x0] + (values[y0 * cells + x1] - values[y0 * cells + x0]) * sx;
  const bottom = values[y1 * cells + x0] + (values[y1 * cells + x1] - values[y1 * cells + x0]) * sx;

  return top + (bottom - top) * sy;
}

/** Периметр замкнутого контура, px мира. */
function perimeterOf(polygon: MapPoint[]): number {
  let perimeter = 0;
  for (let index = 0; index < polygon.length; index += 1) {
    const from = polygon[index];
    const to = polygon[(index + 1) % polygon.length];
    perimeter += Math.hypot(to[0] - from[0], to[1] - from[1]);
  }

  return perimeter;
}

/** Границы полигона. */
function boundsOf(polygon: MapPoint[]): { minX: number; minY: number; maxX: number; maxY: number } {
  let minX = Number.POSITIVE_INFINITY;
  let minY = Number.POSITIVE_INFINITY;
  let maxX = Number.NEGATIVE_INFINITY;
  let maxY = Number.NEGATIVE_INFINITY;
  for (const [x, y] of polygon) {
    if (x < minX) minX = x;
    if (y < minY) minY = y;
    if (x > maxX) maxX = x;
    if (y > maxY) maxY = y;
  }

  return { minX, minY, maxX, maxY };
}

/** Равномерное прореживание: не срезает низ полигона. */
function thin<T>(points: T[], count: number): T[] {
  const thinned: T[] = [];
  const step = count / points.length;
  let carry = 0;
  for (const point of points) {
    carry += step;
    if (carry >= 1) {
      carry -= 1;
      thinned.push(point);
    }
  }

  return thinned;
}
